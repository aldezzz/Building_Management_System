<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

/** The remote source is never inserted into, updated, or deleted from. */
final class MonitoringBb1
{
    public const MAP = [
        'Assembly_Syringe_Phase_1' => ['SYRINGE P1', 3, 'syringe_p1'],
        'Injection_Phase_1' => ['INJECTION P1', 3, 'injection_p1'],
        'Assembly_Needle' => ['NEEDLE P1', 3, 'needle_p1'],
        'Assembly_Syringe_Phase_2' => ['SYRINGE P2', 3, 'syringe_p2'],
        'BCT_Phase_2' => ['BCT (ASSY WEGO)', 3, 'assy_wego'],
        'Injection_Phase_2' => ['INJECTION P2', 3, 'injection_p2'],
        'Dialyzer' => ['DIALYZER', 2, 'dialyzer'],
        'Blood_Bag' => ['BB1', 1, 'bb1'],
        'Blood_Bag_2' => ['BB2', 1, 'bb2'],
        'Blood_Bag_3' => ['BB3', 1, 'bb3'],
        'IV_Catheter' => ['UB', 1, 'ivd'],
    ];

    private ?PDO $pdo = null;
    private string $credentials;

    public function __construct(?string $credentials = null)
    {
        $this->credentials = $credentials ?? storage_path('app/private/monitoring-bb1.json');
    }

    private function connection(): PDO
    {
        if ($this->pdo !== null) return $this->pdo;
        $cfg = json_decode((string) @file_get_contents($this->credentials), true);
        if (!is_array($cfg) || empty($cfg['username']) || !isset($cfg['password'])) {
            throw new RuntimeException('MONITORING_BB1 credentials not configured.');
        }
        $this->pdo = new PDO(
            'pgsql:host=192.104.113.63;port=5432;dbname=MONITORING_BB1;connect_timeout=5;sslmode=prefer',
            (string) $cfg['username'], (string) $cfg['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        // Session defense in depth; each data transaction is expressly read only.
        $this->pdo->exec("SET default_transaction_read_only = on");
        $this->pdo->exec("SET statement_timeout = '8s'");
        $this->pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        return $this->pdo;
    }

    private function query(string $sql, array $params = []): array
    {
        $pdo = $this->connection();
        $pdo->beginTransaction();
        try {
            $pdo->exec('SET TRANSACTION READ ONLY');
            $q = $pdo->prepare($sql);
            $q->execute($params);
            $result = $q->fetchAll();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function number($v): ?float
    {
        if ($v === null || !is_numeric($v)) return null;
        $n = (float) $v;
        return is_finite($n) ? $n : null;
    }

    /** Check all tables and refuse an owner/write-capable login. Does not grant privileges. */
    public function probe(): array
    {
        $identity = $this->query("SELECT current_database() AS db, current_user AS username, current_setting('transaction_read_only') AS read_only, CASE WHEN rolsuper THEN 1 ELSE 0 END AS superuser FROM pg_roles WHERE rolname=current_user")[0];
        if ($identity['db'] !== 'MONITORING_BB1' || $identity['read_only'] !== 'on' || (int) $identity['superuser'] !== 0) {
            throw new RuntimeException('Database identity or read-only account check failed.');
        }
        $out = [];
        foreach (self::MAP as [$name, $floor, $suffix]) {
            foreach (['live_', 'datalog_'] as $prefix) {
                $table = 'public.' . $prefix . $suffix;
                $priv = $this->query("SELECT CASE WHEN has_table_privilege(current_user, ?, 'SELECT') THEN 1 ELSE 0 END AS can_read, CASE WHEN has_table_privilege(current_user, ?, 'INSERT,UPDATE,DELETE,TRUNCATE,TRIGGER,REFERENCES') THEN 1 ELSE 0 END AS can_write", [$table, $table])[0];
                if ((int) $priv['can_read'] !== 1 || (int) $priv['can_write'] !== 0) {
                    throw new RuntimeException("Akun viewer harus memiliki SELECT tanpa hak tulis pada {$table}.");
                }
                $columns = $prefix === 'live_' ? 'timestamp, suhu_pv, humidity_pv, motorized, inverter, scr, humidity_sv, suhu_sv' : 'timestamp, suhu_pv, humidity_pv';
                $this->query("SELECT {$columns} FROM {$table} LIMIT 1");
                $out[] = $table;
            }
        }
        return ['database' => $identity['db'], 'role' => $identity['username'], 'read_only' => true, 'tables' => $out];
    }

    /** Display-only mapping; preserve original primary DB room IDs and limits. */
    public function roomMeta(): array
    {
        $raw = DB::table('bms_rooms')->get()->keyBy('id');
        $result = [];
        foreach (self::MAP as $id => [$name, $floor]) {
            $r = $raw->get($id);
            if (!$r) throw new RuntimeException('Missing local room metadata: ' . $id);
            $r = clone $r;
            $r->name = $name;
            $r->floor = $floor;
            $result[$id] = $r;
        }
        return $result;
    }

    private function requestedIds(string $filter): array
    {
        if ($filter === '' || $filter === 'all') return array_keys(self::MAP);
        return array_values(array_intersect(array_keys(self::MAP), array_map('trim', explode(',', $filter))));
    }

    public function latest(): array
    {
        $parts = [];
        foreach (self::MAP as $id => [$name, $floor, $suffix]) {
            $parts[] = "(SELECT '{$id}' AS room, floor(extract(epoch from timestamp)*1000)::bigint AS ts, suhu_pv AS temp, humidity_pv AS rh, motorized, inverter, scr, humidity_sv, suhu_sv FROM public.live_{$suffix} ORDER BY timestamp DESC NULLS LAST LIMIT 1)";
        }
        $result = [];
        foreach ($this->query(implode(' UNION ALL ', $parts)) as $r) {
            $result[$r['room']] = $r;
        }
        return $result;
    }

    /** Aggregations use exact source timestamps and existing local engineering limits. */
    public function buckets(array $meta, array $ids, int $from, int $to, int $bucketMs): array
    {
        if (!$ids) return [];
        $parts = []; $params = [];
        foreach ($ids as $id) {
            $suffix = self::MAP[$id][2];
            $r = $meta[$id];
            $parts[] = "SELECT '{$id}' AS room, (floor(extract(epoch from timestamp)*1000/{$bucketMs})*{$bucketMs})::bigint AS t,
                avg(suhu_pv) AS temp, avg(humidity_pv) AS rh,
                min(suhu_pv) AS tmin, max(suhu_pv) AS tmax, min(humidity_pv) AS hmin, max(humidity_pv) AS hmax,
                count(*) AS n, count(suhu_pv) AS nt, count(humidity_pv) AS nh,
                count(*) FILTER (WHERE suhu_pv IS NOT NULL AND humidity_pv IS NOT NULL) AS valid,
                count(*) FILTER (WHERE suhu_pv BETWEEN ? AND ? AND humidity_pv BETWEEN ? AND ?) AS good
                FROM public.datalog_{$suffix} WHERE timestamp >= to_timestamp(? / 1000.0) AND timestamp <= to_timestamp(? / 1000.0)
                GROUP BY 2";
            array_push($params, $r->temp_sp - $r->temp_tol, $r->temp_sp + $r->temp_tol, $r->rh_min, $r->rh_max, $from, $to);
        }
        return $this->query(implode(' UNION ALL ', $parts) . ' ORDER BY t, room', $params);
    }

    private function stats(array $rows): array
    {
        $s = [];
        foreach ($rows as $r) {
            $id = $r['room'];
            $a = $s[$id] ?? ['room'=>$id,'tmin'=>null,'tmax'=>null,'hmin'=>null,'hmax'=>null,'tsum'=>0,'hsum'=>0,'nt'=>0,'nh'=>0,'n'=>0,'good'=>0,'valid'=>0];
            foreach (['tmin','tmax','hmin','hmax'] as $k) {
                $v=self::number($r[$k]);
                if ($v !== null) $a[$k] = $a[$k] === null ? $v : (str_ends_with($k,'min') ? min($a[$k],$v) : max($a[$k],$v));
            }
            $a['tsum'] += (self::number($r['temp']) ?? 0) * (int)$r['nt'];
            $a['hsum'] += (self::number($r['rh']) ?? 0) * (int)$r['nh'];
            foreach (['nt','nh','n','good','valid'] as $k) $a[$k]+=(int)$r[$k];
            $s[$id]=$a;
        }
        foreach ($s as &$a) {
            $a['tavg']=$a['nt']?round($a['tsum']/$a['nt'],2):null;
            $a['havg']=$a['nh']?round($a['hsum']/$a['nh'],2):null;
            $a['inspec']=$a['valid']?round(100*$a['good']/$a['valid'],1):null;
        }
        unset($a);
        return $s;
    }

    private function dp(?float $t, ?float $rh): ?float
    {
        if ($t===null || $rh===null || $rh<=0 || $rh>100 || $t<=-100) return null;
        $g=log($rh/100)+17.625*$t/(243.04+$t);
        return round(243.04*$g/(17.625-$g),1);
    }

    private function alarmLogSince(int $now): int
    {
        $v = DB::table('bms_settings')->where('key', 'real_alarm_log_since_ts')->value('value');
        if ($v !== null && is_numeric($v)) return (int) $v;
        $since = $now - 60000;
        DB::table('bms_settings')->updateOrInsert(
            ['key' => 'real_alarm_log_since_ts'],
            ['value' => (string) $since]
        );
        return $since;
    }

    /**
     * ISA-18.2 / GMP Pharma Alarm Engine (Anti-Chatter):
     * - On-delay debounce: 180s (3 min) in file cache before writing to PostgreSQL (zero DB spam on fleeting spikes).
     * - Deadband / Hysteresis: 0.5 C (Temp), 2.0 %RH (Humidity) before marking CLEARED.
     * - Episode coalescing: re-triggers within 15 min reopen the same episode row.
     * - Peak value tracking: keeps worst excursion value during the episode + exact duration.
     */
    private function persistObservedAlarms(array $active, array $roomsById, int $now): array
    {
        $since = $this->alarmLogSince($now);
        $validIds = array_keys(self::MAP);
        $onDelayMs = 180 * 1000;     // 3 minutes continuous excursion before DB insert
        $coalesceMs = 15 * 60 * 1000; // 15 minutes episode merge window

        $cache = Cache::store('file');
        $pending = $cache->get('bms_alarm_pending_v1', []);
        if (!is_array($pending)) $pending = [];

        $openRows = DB::table('bms_alarms')
            ->where('status', 'ACTIVE')
            ->where('start_ts', '>=', $since)
            ->whereIn('room_id', $validIds)
            ->get();

        $openByKey = [];
        foreach ($openRows as $row) {
            $openByKey[$row->room_id . '|' . $row->type] = $row;
        }

        $activeByKey = [];
        foreach ($active as $a) {
            $activeByKey[$a['room_id'] . '|' . $a['type']] = $a;
        }

        $extractNum = static function (?string $s): ?float {
            if ($s === null) return null;
            return preg_match('/-?\d+(?:\.\d+)?/', $s, $m) ? (float) $m[0] : null;
        };

        $isMoreExtreme = static function (string $type, ?float $newV, ?float $oldV): bool {
            if ($newV === null) return false;
            if ($oldV === null) return true;
            return str_ends_with($type, '_LOW') ? ($newV < $oldV) : ($newV > $oldV);
        };

        // 1. Handle currently breaching rooms (On-Delay + Peak update + Coalesce)
        foreach ($activeByKey as $key => $a) {
            if (isset($openByKey[$key])) {
                $row = $openByKey[$key];
                $newNum = $extractNum($a['value']);
                $oldNum = $extractNum($row->value);
                if ($isMoreExtreme($a['type'], $newNum, $oldNum)) {
                    DB::table('bms_alarms')->where('id', $row->id)->update([
                        'value' => $a['value'],
                        'lim' => $a['lim'],
                        'severity' => $a['severity'],
                    ]);
                }
                unset($pending[$key]);
                continue;
            }

            // Track continuous breach duration in file cache before committing to DB
            if (!isset($pending[$key])) {
                $pending[$key] = $a['start_ts'] ?: $now;
            }
            $firstSeen = (int) $pending[$key];
            if (($now - $firstSeen) < $onDelayMs) {
                continue; // Fleeting spike (< 3 min) — do NOT pollute PostgreSQL!
            }

            // Reopen recent cleared episode if within 15-minute coalesce window
            $recentCleared = DB::table('bms_alarms')
                ->where('room_id', $a['room_id'])
                ->where('type', $a['type'])
                ->where('status', 'CLEARED')
                ->where('end_ts', '>=', $now - $coalesceMs)
                ->orderByDesc('end_ts')
                ->first();

            if ($recentCleared) {
                $newNum = $extractNum($a['value']);
                $oldNum = $extractNum($recentCleared->value);
                DB::table('bms_alarms')->where('id', $recentCleared->id)->update([
                    'status' => 'ACTIVE',
                    'end_ts' => null,
                    'value' => $isMoreExtreme($a['type'], $newNum, $oldNum) ? $a['value'] : $recentCleared->value,
                    'severity' => $a['severity'],
                ]);
            } else {
                DB::table('bms_alarms')->insert([
                    'room_id' => $a['room_id'],
                    'type' => $a['type'],
                    'severity' => $a['severity'],
                    'value' => $a['value'],
                    'lim' => $a['lim'],
                    'status' => 'ACTIVE',
                    'start_ts' => $firstSeen,
                    'end_ts' => null,
                    'ack_ts' => null,
                    'ack_by' => null,
                    'ack_note' => null,
                ]);
            }
            unset($pending[$key]);
        }

        // Clear fleeting pending entries that recovered before 3 min
        foreach (array_keys($pending) as $pKey) {
            if (!isset($activeByKey[$pKey])) {
                unset($pending[$pKey]);
            }
        }
        $cache->put('bms_alarm_pending_v1', $pending, 3600);

        // 2. Clear open alarms ONLY when recovered past Hysteresis Deadband
        foreach ($openByKey as $key => $row) {
            if (isset($activeByKey[$key])) continue;
            $rm = $roomsById[$row->room_id] ?? null;
            $canClear = true;
            if ($rm && !empty($rm['fresh'])) {
                $t = $rm['temp'];
                $rh = $rm['rh'];
                if ($row->type === 'TEMP_HIGH' && $t !== null && $t > ($rm['temp_high'] + 2.0 - 0.5)) $canClear = false;
                if ($row->type === 'TEMP_LOW' && $t !== null && $t < ($rm['temp_low'] - 2.0 + 0.5)) $canClear = false;
                if ($row->type === 'RH_HIGH' && $rh !== null && $rh > ($rm['rh_max'] - 2.0)) $canClear = false;
                if ($row->type === 'RH_LOW' && $rh !== null && $rh < ($rm['rh_min'] + 2.0)) $canClear = false;
            }
            if ($canClear) {
                DB::table('bms_alarms')->where('id', $row->id)->update([
                    'status' => 'CLEARED',
                    'end_ts' => $now,
                ]);
            }
        }

        $fmtDur = static function (int $sec, bool $isAct): string {
            $sec = max(0, $sec);
            $h = intdiv($sec, 3600);
            $m = intdiv($sec % 3600, 60);
            $s = $sec % 60;
            $txt = $h > 0 ? "{$h}h {$m}m" : ($m > 0 ? "{$m}m {$s}s" : "{$s}s");
            return $isAct ? "Ongoing ({$txt})" : $txt;
        };

        $meta = self::MAP;
        return DB::table('bms_alarms')
            ->where('start_ts', '>=', $since)
            ->whereIn('room_id', $validIds)
            ->orderByDesc('start_ts')
            ->limit(250)
            ->get()
            ->map(function ($row) use ($meta, $now, $fmtDur) {
                $name = $meta[$row->room_id][0] ?? $row->room_id;
                $isAct = $row->status === 'ACTIVE';
                $endTs = $row->end_ts ? (int) $row->end_ts : null;
                $durSec = (int) floor((($endTs ?? $now) - (int) $row->start_ts) / 1000);
                return [
                    'id' => (int) $row->id,
                    'name' => $name,
                    'room_name' => $name,
                    'room' => $row->room_id,
                    'room_id' => $row->room_id,
                    'type' => $row->type,
                    'severity' => $row->severity,
                    'value' => $row->value,
                    'lim' => $row->lim,
                    'status' => $row->status,
                    'start_ts' => (int) $row->start_ts,
                    'end_ts' => $endTs,
                    'duration_s' => max(0, $durSec),
                    'duration_text' => $fmtDur($durSec, $isAct),
                    'ack_ts' => $row->ack_ts ? (int) $row->ack_ts : null,
                    'ack_by' => $row->ack_by,
                    'ack_note' => $row->ack_note,
                ];
            })
            ->all();
    }

    public function overview(): array
    {
        $now=(int)floor(microtime(true)*1000);
        $meta=$this->roomMeta();
        $settings=DB::table('bms_settings')->pluck('value','key')->toArray();
        $offlineMs=max(60,(int)($settings['offline_s']??600))*1000;
        $latest=[]; $buckets=[]; $liveConnected=false; $historyConnected=false;
        try { $latest=$this->latest(); $liveConnected=true; } catch (Throwable $e) { /* No simulated fallback. */ }
        $now=(int)floor(microtime(true)*1000);
        try {
            // Cache only actual historical aggregates; never cache a failed connection.
            $limitKey=hash('sha256',json_encode(array_map(fn($r)=>[$r->temp_sp,$r->temp_tol,$r->rh_min,$r->rh_max],$meta)));
            $buckets=Cache::remember('monitoring_bb1_history_v1_'.$limitKey,60,fn()=>$this->buckets($meta,array_keys($meta),$now-86400000,$now,3600000));
            $historyConnected=true;
        } catch (Throwable $e) { /* Show unavailable rather than fake values. */ }
        $stats=$this->stats($buckets);
        $hour=(int)(floor($now/3600000)*3600000);
        $sparks=[];
        foreach($buckets as $b) $sparks[$b['room']][(int)$b['t']]=$b;
        $rooms=[]; $active=[]; $cal=[]; $tight=null; $minDp=null; $online=0; $running=0; $normal=0;
        foreach($meta as $id=>$r) {
            $l=$latest[$id]??[]; $s=$stats[$id]??[];
            $ts=isset($l['ts'])?(int)$l['ts']:null;
            $age=$ts!==null?(int)floor(($now-$ts)/1000):null;
            $temp=self::number($l['temp']??null); $rh=self::number($l['rh']??null);
            $fresh=$age!==null && $age>=-60 && $age*1000<=$offlineMs && $temp!==null && $rh!==null;
            $lo=(float)$r->temp_sp-(float)$r->temp_tol; $hi=(float)$r->temp_sp+(float)$r->temp_tol;
            $flags=[];
            if(!$fresh) $flags['OFFLINE']=[$ts===null?'No source data':"Last update {$age}s ago",'Fresh telemetry','HIGH'];
            else {
                $online++;
                if($temp>$hi+2) $flags['TEMP_HIGH']=[$temp.' °C','≤ '.($hi+2).' °C','HIGH'];
                if($temp<$lo-2) $flags['TEMP_LOW']=[$temp.' °C','≥ '.($lo-2).' °C','HIGH'];
                if($rh>$r->rh_max) $flags['RH_HIGH']=[$rh.' %','≤ '.$r->rh_max.' %','MEDIUM'];
                if($rh<$r->rh_min) $flags['RH_LOW']=[$rh.' %','≥ '.$r->rh_min.' %','MEDIUM'];
            }
            $margin=$fresh?round(min($hi-$temp,$temp-$lo),2):null;
            $status=!$fresh?'OFFLINE':($flags?'ALARM':(($margin<0 || $margin<=0.45)?'WARNING':'NORMAL'));
            if($status==='NORMAL') $normal++;
            $inv=self::number($l['inverter']??null);
            if($fresh && $inv!==null && $inv>0) $running++;
            $dp=self::dp($temp,$rh);
            $heat=self::number($l['scr']??null);
            $st=[]; $sh=[];
            for($i=23;$i>=0;$i--) {
                $b=$sparks[$id][$hour-$i*3600000]??[];
                $st[]=self::number($b['temp']??null); $sh[]=self::number($b['rh']??null);
            }
            $calDays=$r->calibrated_until?(int)ceil((strtotime($r->calibrated_until)-time())/86400):null;
            if($calDays!==null && $calDays<=30) $cal[]=['id'=>$id,'name'=>$r->name,'until'=>$r->calibrated_until,'daysLeft'=>$calDays];
            foreach($flags as $type=>[$v,$lim,$sev]) {
                $active[]=['id'=>null,'observed'=>true,'name'=>$r->name,'room_name'=>$r->name,'room'=>$id,'room_id'=>$id,'type'=>$type,'severity'=>$sev,'value'=>$v,'lim'=>$lim,'status'=>'ACTIVE','start_ts'=>$ts??$now,'ack_ts'=>null,'ack_by'=>null,'ack_note'=>null];
            }
            if($margin!==null && ($tight===null || $margin<$tight['margin'])) $tight=['id'=>$id,'name'=>$r->name,'margin'=>$margin,'temp'=>$temp,'limit'=>"{$lo}–{$hi} °C"];
            if($fresh&&$dp!==null && ($minDp===null||$temp-$dp<$minDp['gap'])) $minDp=['name'=>$r->name,'gap'=>round($temp-$dp,1)];
            $rooms[]=[
                'id'=>$id,'name'=>$r->name,'area'=>$r->area,'floor'=>(int)$r->floor,'ahu'=>$r->ahu_unit,'source'=>'MONITORING_BB1','source_table'=>'live_'.self::MAP[$id][2],'fresh'=>$fresh,
                'temp_sp'=>(float)$r->temp_sp,'temp_tol'=>(float)$r->temp_tol,'temp_low'=>$lo,'temp_high'=>$hi,'rh_min'=>(float)$r->rh_min,'rh_max'=>(float)$r->rh_max,
                'calibrated_until'=>$r->calibrated_until,'calDaysLeft'=>$calDays,
                'temp'=>$temp,'rh'=>$rh,'ts'=>$ts,'age_s'=>$age,'battery'=>null,'lq'=>null,'dewPoint'=>$dp,
                'mkt24'=>null,'marginToLimit'=>$margin,'ratePerMin'=>null,'trendDir'=>null,'needsWatch'=>$status==='WARNING',
                'recommendedAction'=>$fresh?($status==='NORMAL'?'Within configured engineering limits':'Review actual measured values against approved limits'):'Check timestamp / source connection',
                'tmin24'=>$s['tmin']??null,'tmax24'=>$s['tmax']??null,'hmin24'=>$s['hmin']??null,'hmax24'=>$s['hmax']??null,'inspec24'=>$s['inspec']??null,'samples24'=>$s['n']??0,
                'spark24'=>$st,'sparkRh'=>$sh,'status'=>$status,'alarms'=>array_keys($flags),
                'ahuLive'=>['power'=>$fresh&&$inv!==null?$inv>0:null,'fanHz'=>null,'inverterRaw'=>$inv,'scrPct'=>$heat,'damperPct'=>self::number($l['motorized']??null),'suhuSv'=>self::number($l['suhu_sv']??null),'rhSv'=>self::number($l['humidity_sv']??null),'filterDpPa'=>null,'ou'=>[]],
            ];
        }
        usort($cal,fn($a,$b)=>$a['daysLeft']<=>$b['daysLeft']);
        $roomsById = [];
        foreach ($rooms as $rm) $roomsById[$rm['id']] = $rm;
        $persisted = $liveConnected ? $this->persistObservedAlarms($active, $roomsById, $now) : [];
        $activePersisted = array_values(array_filter($persisted, fn($x) => $x['status'] === 'ACTIVE'));
        $recentCleared = array_slice(array_values(array_filter($persisted, fn($x) => $x['status'] === 'CLEARED')), 0, 10);
        $good=array_sum(array_column($stats,'good'));$valid=array_sum(array_column($stats,'valid'));
        return ['source'=>'MONITORING_BB1','now'=>$now,'sourceConnected'=>$liveConnected,'historyConnected'=>$historyConnected,'onlineCount'=>$online,'inverterPositiveCount'=>$running,'offlineThresholdSeconds'=>$offlineMs/1000,'rooms'=>$rooms,'active'=>$activePersisted,'recentAlarms'=>$recentCleared,'allAlarms'=>$persisted,'calAlerts'=>$cal,'tightestRoom'=>$tight,'lowestBattRoom'=>null,'minDpGap'=>$minDp,'compliance24h'=>$valid?round(100*$good/$valid,1):null,'sampleCount24'=>$valid,'cleanroomSummary'=>['total'=>count($rooms),'normal'=>$normal],'officeSummary'=>['total'=>0,'normal'=>0],'mqtt'=>null,'alarmMode'=>'isa18_persisted'];
    }

    public function trend(int $hours,int $from,int $to,string $filter): array
    {
        $meta=$this->roomMeta();$ids=$this->requestedIds($filter);
        $bucket=$hours<=6?60000:($hours<=26?300000:1800000);
        $raw=$this->buckets($meta,$ids,$from,$to,$bucket);
        $rows=[];$series=[];
        foreach($raw as $r) {
            $v=['t'=>(int)$r['t'],'room'=>$r['room'],'temp'=>self::number($r['temp']),'rh'=>self::number($r['rh'])];
            $rows[]=$v;$series[$r['room']][]=['ts'=>$v['t'],'temp'=>$v['temp'],'rh'=>$v['rh']];
        }
        return ['source'=>'MONITORING_BB1','from'=>$from,'to'=>$to,'rows'=>$rows,'series'=>$series,'stats'=>array_values($this->stats($raw)),'bucketMs'=>$bucket];
    }

    /** Raw report capped at 2,000 most recent actual rows; hourly capped at 1,000. */
    public function report(string $type,int $from,int $to,string $filter): array
    {
        $meta=$this->roomMeta();$ids=$this->requestedIds($filter);
        if($type==='alarm') return [['id','zone','time_wib','event_type','severity','measured','spec_limit','status'],[]];
        if($type==='env') {
            $cols=['zone','hour_wib','temp_avg','temp_min','temp_max','rh_avg','status'];
            $raw=$this->buckets($meta,$ids,$from,$to,3600000);$rows=[];
            foreach(array_slice(array_reverse($raw),0,1000) as $x)
                $rows[]=['zone'=>$meta[$x['room']]->name,'hour_wib'=>gmdate('Y-m-d H:i',(int)($x['t']/1000)+25200),'temp_avg'=>self::number($x['temp']),'temp_min'=>self::number($x['tmin']),'temp_max'=>self::number($x['tmax']),'rh_avg'=>self::number($x['rh']),'status'=>(int)$x['valid']===0?'NO DATA':((int)$x['valid']<(int)$x['n']?'INCOMPLETE':((int)$x['good']<(int)$x['valid']?'DEVIATION':'IN-SPEC'))];
            return [$cols,$rows];
        }
        $cols=['zone','time_wib','temp_pv_c','rh_pv_pct','min_spec','max_spec','status'];
        $parts=[];$params=[];
        foreach($ids as $id) {
            $suffix=self::MAP[$id][2];
            $parts[]="(SELECT '{$id}' AS room, timestamp, suhu_pv AS temp, humidity_pv AS rh FROM public.datalog_{$suffix} WHERE timestamp BETWEEN to_timestamp(? / 1000.0) AND to_timestamp(? / 1000.0) ORDER BY timestamp DESC LIMIT 2000)";
            array_push($params,$from,$to);
        }
        $rows=[];
        if(!$parts) return [$cols,$rows];
        foreach($this->query(implode(' UNION ALL ',$parts).' ORDER BY timestamp DESC LIMIT 2000',$params) as $x) {
            $r=$meta[$x['room']];$lo=$r->temp_sp-$r->temp_tol;$hi=$r->temp_sp+$r->temp_tol;$t=self::number($x['temp']);$h=self::number($x['rh']);
            $rows[]=['zone'=>$r->name,'time_wib'=>(new \DateTimeImmutable($x['timestamp']))->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('Y-m-d H:i:s'),'temp_pv_c'=>$t,'rh_pv_pct'=>$h,'min_spec'=>$lo,'max_spec'=>$hi,'status'=>$t===null||$h===null?'NO DATA':($t<$lo||$t>$hi||$h<$r->rh_min||$h>$r->rh_max?'DEVIATION':'IN-SPEC')];
        }
        return [$cols,$rows];
    }
}
