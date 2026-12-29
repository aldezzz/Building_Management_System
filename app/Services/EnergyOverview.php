<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

/** Read-only BMS_ENERGY overview. No write operations on either database. */
final class EnergyOverview
{
    public const METERS = ['EM002' => 'LVMDP1', 'EM003' => 'LVMDP2', 'EM050' => 'PLTS'];
    public const WINDOW_MINUTES = 10;
    public const MAX_END_AGE_SECONDS = 600;
    private const USER = 'BMS_ENERGY_VIEW';
    private ?PDO $pdo = null;

    public function __construct(private readonly array $credentials)
    {
        if (($credentials['username'] ?? null) !== self::USER ||
            !is_string($credentials['password'] ?? null) || $credentials['password'] === '') {
            throw new RuntimeException('Dedicated energy viewer credentials not configured.');
        }
    }

    public static function fromFile(string $path): self
    {
        $raw = @file_get_contents($path);
        if ($raw === false) throw new RuntimeException('Energy credentials missing.');
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new RuntimeException('Invalid energy credentials.');
        return new self($data);
    }

    private function connect(): PDO
    {
        if ($this->pdo !== null) return $this->pdo;
        $pdo = new PDO(
            'pgsql:host=192.104.113.63;port=5432;dbname=BMS_ENERGY;connect_timeout=3;sslmode=prefer',
            $this->credentials['username'],
            $this->credentials['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $pdo->exec("SET default_transaction_read_only = on");
        $pdo->exec("SET statement_timeout = '4000ms'");
        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        $this->pdo = $pdo;
        try {
            $identity = $this->query("SELECT current_database() AS db, current_user AS username, current_setting('transaction_read_only') AS read_only, CASE WHEN rolsuper THEN 1 ELSE 0 END AS superuser FROM pg_roles WHERE rolname=current_user")[0] ?? [];
            if (($identity['db'] ?? null) !== 'BMS_ENERGY' ||
                ($identity['username'] ?? null) !== self::USER ||
                ($identity['read_only'] ?? null) !== 'on' ||
                (int) ($identity['superuser'] ?? 1) !== 0) {
                throw new RuntimeException('Energy source identity/read-only check failed.');
            }
        } catch (Throwable $error) {
            $this->pdo = null;
            throw $error;
        }
        return $pdo;
    }

    private function query(string $sql): array
    {
        $pdo = $this->connect();
        $pdo->beginTransaction();
        try {
            $pdo->exec('SET TRANSACTION READ ONLY');
            $q = $pdo->query($sql);
            $result = $q->fetchAll();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function probe(): array
    {
        $privileges = $this->query("SELECT c.relname AS name, CASE WHEN has_table_privilege(c.oid, 'SELECT') THEN 1 ELSE 0 END AS readable, CASE WHEN has_table_privilege(c.oid, 'INSERT,UPDATE,DELETE,TRUNCATE') THEN 1 ELSE 0 END AS writable FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='em62' AND c.relkind IN ('r','p','v','m','f')");
        $readable = [];
        foreach ($privileges as $p) {
            if ((int) $p['writable'] !== 0) throw new RuntimeException('Energy account has write privileges in em62.');
            if ((int) $p['readable'] === 1) $readable[] = $p['name'];
        }
        foreach (['master_meter', 'datalog_energy', 'master_tarif'] as $name) {
            if (!in_array($name, $readable, true)) throw new RuntimeException('Missing SELECT permission on required energy view.');
        }
        $master = $this->query("SELECT device_id, panel_name FROM em62.master_meter WHERE device_id IN ('EM002','EM003','EM050') ORDER BY device_id");
        $map = [];
        foreach ($master as $m) $map[$m['device_id']] = $m['panel_name'];
        if ($map !== self::METERS || count($master) !== 3) throw new RuntimeException('Energy master mapping changed.');
        // A partial or absent window is a data-quality state, not a connection error.
        return $this->readSnapshot();
    }

    /** Only historical datalog, with a narrow time bound on the original timestamptz. */
    public function readSnapshot(): array
    {
        $rows = $this->query(<<<'SQL'
WITH clock AS (
    SELECT statement_timestamp() AS ts
), recent AS (
    SELECT d.device_id, d.panel_name, d.energy_total, d.status_energy, d.sumber_energy,
           CASE WHEN date_trunc('minute', d.waktu) = d.waktu
                THEN EXTRACT(EPOCH FROM d.waktu)::bigint END AS slot_epoch
    FROM em62.datalog_energy d, clock c
    WHERE d.device_id IN ('EM002','EM003','EM050')
      AND d.waktu >= date_trunc('minute', c.ts) - interval '21 minutes'
      AND d.waktu <= date_trunc('minute', c.ts)
)
SELECT EXTRACT(EPOCH FROM c.ts)::bigint AS now_epoch, r.*
FROM clock c LEFT JOIN recent r ON true
ORDER BY r.slot_epoch DESC NULLS LAST, r.device_id
SQL
        );
        $now = (int) ($rows[0]['now_epoch'] ?? 0);
        if ($now <= 0) throw new RuntimeException('Energy server clock unavailable.');
        return self::assemble($now, $rows);
    }

    /**
     * Month-to-date active-energy estimate, using completed, non-overlapping 10-minute
     * datalog blocks and the effective master tariff. A missing block is not a zero.
     */
    public function readMonthCost(string $historyPath): array
    {
        $rows = $this->query(<<<'SQL'
WITH clock AS (
    SELECT date_trunc('month', statement_timestamp()) AS month_start,
           date_bin(interval '10 minutes', statement_timestamp(),
                    timestamptz '2000-01-01 00:00:00+07') AS cutoff
), meters(device_id) AS (VALUES ('EM002'), ('EM003'), ('EM050')),
samples AS (
    SELECT d.device_id, d.waktu,
           min(d.energy_total) AS stand,
           count(*) = 1 AND bool_and(COALESCE(
               d.energy_total >= 0 AND d.energy_total::text NOT IN ('NaN','Infinity','-Infinity')
               AND d.sumber_energy IN ('AKTUAL','SALINAN')
               AND d.panel_name = CASE d.device_id WHEN 'EM002' THEN 'LVMDP1' WHEN 'EM003' THEN 'LVMDP2' ELSE 'PLTS' END,
               false)) AS usable,
           count(*) = 1 AND bool_and(COALESCE(
               d.sumber_energy = 'AKTUAL' AND d.status_energy = 'CONNECT', false)) AS actual
    FROM em62.datalog_energy d CROSS JOIN clock c
    WHERE d.device_id IN ('EM002','EM003','EM050')
      AND d.waktu >= c.month_start AND d.waktu <= c.cutoff
      AND date_trunc('minute', d.waktu) = d.waktu
    GROUP BY d.device_id, d.waktu
), seq AS (
    SELECT s.*, lag(waktu) OVER w AS prev_time, lag(stand) OVER w AS prev_stand,
           lag(usable) OVER w AS prev_usable, lag(actual) OVER w AS prev_actual
    FROM samples s WINDOW w AS (PARTITION BY device_id ORDER BY waktu)
), steps AS (
    SELECT s.*, date_bin(interval '10 minutes', waktu - interval '1 minute',
                         timestamptz '2000-01-01 00:00:00+07') AS block_start
    FROM seq s
), blocks AS (
    SELECT s.device_id, s.block_start, sum(s.stand - s.prev_stand) AS kwh
    FROM steps s CROSS JOIN clock c
    WHERE s.block_start >= c.month_start AND s.block_start + interval '10 minutes' <= c.cutoff
    GROUP BY s.device_id, s.block_start
    HAVING count(*) = 10
       AND min(s.waktu) = s.block_start + interval '1 minute'
       AND max(s.waktu) = s.block_start + interval '10 minutes'
       AND bool_and(COALESCE(s.usable AND s.prev_usable
                   AND s.prev_time = s.waktu - interval '1 minute'
                   AND s.stand >= s.prev_stand, false))
       AND bool_and(CASE WHEN s.waktu = s.block_start + interval '1 minute' THEN COALESCE(s.prev_actual,false) ELSE true END)
       AND bool_and(CASE WHEN s.waktu = s.block_start + interval '10 minutes' THEN COALESCE(s.actual,false) ELSE true END)
), rated AS (
    SELECT b.device_id, b.block_start, b.kwh,
           b.kwh * CASE
               WHEN t.mulai < t.akhir AND b.block_start::time >= t.mulai AND b.block_start::time < t.akhir THEN t.wbp
               WHEN t.mulai > t.akhir AND (b.block_start::time >= t.mulai OR b.block_start::time < t.akhir) THEN t.wbp
               ELSE t.lwbp END AS rupiah
    FROM blocks b
    JOIN LATERAL (
        SELECT lwbp, wbp, mulai, akhir FROM em62.master_tarif
        WHERE berlaku <= b.block_start::date ORDER BY berlaku DESC LIMIT 1
    ) t ON true
    WHERE t.lwbp >= 0 AND t.wbp >= 0
      AND t.lwbp::text NOT IN ('NaN','Infinity','-Infinity')
      AND t.wbp::text NOT IN ('NaN','Infinity','-Infinity')
      AND t.mulai IS NOT NULL AND t.akhir IS NOT NULL AND t.mulai <> t.akhir
      AND mod(EXTRACT(EPOCH FROM t.mulai),600) = 0
      AND mod(EXTRACT(EPOCH FROM t.akhir),600) = 0
), totals AS (
    SELECT device_id, date_trunc('hour',block_start) AS hour_start, count(*) AS valid_blocks, sum(kwh) AS kwh,
           sum(rupiah) AS rupiah, max(block_start + interval '10 minutes') AS last_end
    FROM rated GROUP BY device_id,date_trunc('hour',block_start)
)
SELECT m.device_id, to_char(c.month_start, 'YYYY-MM-DD') AS month_start,
       to_char(c.cutoff, 'YYYY-MM-DD HH24:MI:SS') AS cutoff_wib,
       (EXTRACT(EPOCH FROM (c.cutoff - c.month_start))/600)::integer AS expected_blocks,
       to_char(t.hour_start, 'YYYY-MM-DD HH24:MI:SS') AS hour_start,
       COALESCE(t.valid_blocks,0) AS valid_blocks, t.kwh, t.rupiah,
       to_char(t.last_end, 'YYYY-MM-DD HH24:MI:SS') AS last_end_wib
FROM meters m CROSS JOIN clock c LEFT JOIN totals t USING (device_id)
ORDER BY m.device_id,t.hour_start
SQL
        );
        $tariffs=$this->query("SELECT berlaku,lwbp,wbp,mulai,akhir FROM em62.master_tarif ORDER BY berlaku");
        $history=self::loadHourlyHistory($historyPath,$rows[0]['month_start'] ?? '');
        return self::assembleHybridMonthCost($rows,$tariffs,$history);
    }

    /**
     * Only read candidate hourly intervals previously reconciled against the uploaded export.
     * File rows retain original :59:59 timestamps and endpoint stands; no invented minute data.
     */
    private static function loadHourlyHistory(string $path, string $month): array
    {
        $h = @fopen($path, 'rb');
        if ($h === false) throw new RuntimeException('Reconciled hourly history file missing.');
        $result = [];
        $header = ['device_id','panel_name','hour_start_wib','hour_end_wib','sample_start_wib','sample_end_wib','stand_start_kwh','stand_end_kwh','source_kind','source_file'];
        try {
            if (fgetcsv($h, 0, ',', '"', '') !== $header) throw new RuntimeException('Invalid hourly history header.');
            while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) {
                if (count($r) !== count($header)) throw new RuntimeException('Invalid hourly history row.');
                if (substr($r[2],0,7) !== substr($month,0,7)) continue;
                [$id,$panel,$hour,$end,$sampleA,$sampleB,$standA,$standB,$kind,$file] = $r;
                if (!isset(self::METERS[$id]) || self::METERS[$id] !== $panel || $file !== $panel.'.csv' ||
                    !in_array($kind,['CSV_HOUR_PRE_DB_CANDIDATE','CSV_HOUR_OVERLAP_CHECKED_CANDIDATE'],true)) {
                    throw new RuntimeException('Invalid hourly history mapping.');
                }
                $a = self::parseWib($hour);
                if ($a->format('i:s') !== '00:00' || $a->modify('+1 hour')->format('Y-m-d H:i:s') !== $end ||
                    $a->modify('-1 second')->format('Y-m-d H:i:s') !== $sampleA ||
                    $a->modify('+59 minutes +59 seconds')->format('Y-m-d H:i:s') !== $sampleB) {
                    throw new RuntimeException('Invalid hourly history time bounds.');
                }
                $x=self::number($standA); $y=self::number($standB);
                if ($x === null || $y === null || $y < $x || ($x == 0 && $y > 0) || isset($result[$id][$hour])) {
                    throw new RuntimeException('Invalid or duplicate hourly history stand.');
                }
                $result[$id][$hour]=['kwh'=>$y-$x,'kind'=>$kind];
            }
        } finally { fclose($h); }
        return $result;
    }

    private static function parseWib(string $s): DateTimeImmutable
    {
        $t = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $s, new DateTimeZone('Asia/Jakarta'));
        if (!$t || $t->format('Y-m-d H:i:s') !== $s) throw new RuntimeException('Invalid WIB timestamp.');
        return $t;
    }

    private static function historyRate(string $hour, array $tariffs): ?float
    {
        $day = substr($hour,0,10);
        $selected = null;
        $count = 0;
        foreach ($tariffs as $t) {
            $effective=$t['berlaku'] ?? '';
            if ($effective > $day) continue;
            if ($selected === null || $effective > $selected['berlaku']) { $selected=$t; $count=1; }
            elseif ($effective === $selected['berlaku']) { $count++; }
        }
        if (!$selected || $count !== 1) return null;
        // One-hour CSV cannot allocate energy across a tariff switch inside the hour.
        $from=$selected['mulai'] ?? ''; $to=$selected['akhir'] ?? '';
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):00:00$/', $from) ||
            !preg_match('/^(?:[01][0-9]|2[0-3]):00:00$/', $to) || $from === $to) return null;
        $l=self::number($selected['lwbp'] ?? null); $w=self::number($selected['wbp'] ?? null);
        if ($l === null || $w === null) return null;
        $at=substr($hour,11,8);
        $peak=$from < $to ? ($at >= $from && $at < $to) : ($at >= $from || $at < $to);
        return $peak ? $w : $l;
    }

    /** Merge whole hourly candidates and actual-rated ten-minute blocks without overlap. */
    public static function assembleHybridMonthCost(array $rows, array $tariffs, array $history): array
    {
        if (!$rows) throw new RuntimeException('Invalid monthly datalog aggregate.');
        $month=$rows[0]['month_start']; $cutoff=$rows[0]['cutoff_wib'];
        $start=self::parseWib($month.' 00:00:00'); $end=self::parseWib($cutoff);
        $expected=(int)($rows[0]['expected_blocks'] ?? -1);
        if ($expected < 0 || $expected !== (int)(($end->getTimestamp()-$start->getTimestamp())/600) ||
            $end < $start || $end > $start->modify('+1 month')) throw new RuntimeException('Invalid monthly period.');
        $db=[]; $seen=[];
        foreach ($rows as $r) {
            $id=$r['device_id'] ?? '';
            if (!isset(self::METERS[$id]) || $r['month_start'] !== $month || $r['cutoff_wib'] !== $cutoff ||
                (int)$r['expected_blocks'] !== $expected) throw new RuntimeException('Invalid monthly mapping.');
            $seen[$id]=true;
            if (($r['hour_start'] ?? null) === null) continue; // meter with no rated blocks
            $a=self::parseWib($r['hour_start']);
            $n=(int)$r['valid_blocks'];
            $k=self::number($r['kwh'] ?? null); $rp=self::number($r['rupiah'] ?? null);
            $limit=min(6, (int)(($end->getTimestamp()-$a->getTimestamp())/600));
            if ($a < $start || $a >= $end || $a->format('i:s') !== '00:00' || $n < 1 || $n > $limit ||
                $k === null || $rp === null || isset($db[$id][$r['hour_start']])) throw new RuntimeException('Invalid hourly DB aggregate.');
            $db[$id][$r['hour_start']]=['n'=>$n,'kwh'=>$k,'rp'=>$rp,'last_end_wib'=>$r['last_end_wib'] ?? null];
        }
        if (count($seen)!==3) throw new RuntimeException('Invalid monthly meter coverage.');
        $meters=[]; $anyCsv=false;
        foreach (self::METERS as $id=>$panel) {
            $dbBlocks=0; $csvHours=0; $csvPre=0; $csvOverlap=0; $csvPlateau=0;
            $sumKwh=0.0; $sumRp=0.0; $last=null;
            for ($hour=$start;$hour<$end;$hour=$hour->modify('+1 hour')) {
                $key=$hour->format('Y-m-d H:i:s');
                $limit=min(6,(int)(($end->getTimestamp()-$hour->getTimestamp())/600));
                $real=$db[$id][$key] ?? null;
                $legacy=$history[$id][$key] ?? null;
                // Complete DB hour takes priority. A vetted CSV hour replaces incomplete DB
                // blocks only when the full hour has elapsed and one rate applies throughout.
                $rate=$legacy !== null && $limit === 6 ? self::historyRate($key,$tariffs) : null;
                if ($real !== null && $real['n'] === $limit) {
                    $dbBlocks+=$real['n']; $sumKwh+=$real['kwh']; $sumRp+=$real['rp']; $last=$real['last_end_wib'];
                } elseif ($legacy !== null && $rate !== null && $limit === 6) {
                    $v=self::number($legacy['kwh'] ?? null);
                    if ($v === null || !in_array($legacy['kind'] ?? '', ['CSV_HOUR_PRE_DB_CANDIDATE','CSV_HOUR_OVERLAP_CHECKED_CANDIDATE'],true)) {
                        throw new RuntimeException('Invalid historical cost candidate.');
                    }
                    $csvHours++; $anyCsv=true; $sumKwh+=$v; $sumRp+=$v*$rate;
                    if ($v == 0) $csvPlateau++;
                    if ($legacy['kind']==='CSV_HOUR_PRE_DB_CANDIDATE') $csvPre++; else $csvOverlap++;
                    $last=$hour->modify('+1 hour')->format('Y-m-d H:i:s');
                } elseif ($real !== null) {
                    $dbBlocks+=$real['n']; $sumKwh+=$real['kwh']; $sumRp+=$real['rp']; $last=$real['last_end_wib'];
                }
            }
            $covered=$dbBlocks*10+$csvHours*60; $expectedMin=$expected*10;
            $meters[$id]=['valid_blocks'=>$dbBlocks,'db_10min_blocks'=>$dbBlocks,
                'csv_hours'=>$csvHours,'csv_pre_db_hours'=>$csvPre,'csv_checked_overlap_hours'=>$csvOverlap,
                'csv_zero_hour_candidates'=>$csvPlateau,'covered_minutes'=>$covered,'expected_minutes'=>$expectedMin,
                'coverage_pct'=>$expectedMin>0 ? round(100*$covered/$expectedMin,2) : null,
                'kwh'=>$covered>0 ? $sumKwh : null,'rupiah'=>$covered>0 ? $sumRp : null,'last_end_wib'=>$last];
        }
        $p1=$meters['EM002']['rupiah'];$p2=$meters['EM003']['rupiah'];$saving=$meters['EM050']['rupiah'];
        $cost=$p1 !== null && $p2 !== null ? $p1+$p2 : null;
        // Both Overview cards use exactly the same selected intervals, coverage and cutoff.
        $lv1=$meters['EM002']['kwh']; $lv2=$meters['EM003']['kwh']; $solar=$meters['EM050']['kwh'];
        $pln2=$lv2 !== null && $solar !== null ? $lv2+$solar : null;
        $grand=$lv1 !== null && $pln2 !== null ? $lv1+$pln2 : null;
        $solarPct=$grand !== null && $grand>0 ? 100*$solar/$grand : null;
        $full=$expected>0 && $cost!==null && $saving!==null &&
            count(array_filter($meters,fn($m)=>$m['covered_minutes']===$expected*10))===3;
        return ['source'=>'BMS_ENERGY / em62.datalog_energy + reconciled hourly CSV + em62.master_tarif',
            'period'=>'MONTH_TO_DATE','block_minutes'=>10,'csv_interval_minutes'=>60,
            'month_start'=>$month,'cutoff_wib'=>$cutoff,'status'=>$full ? ($anyCsv ? 'ESTIMATE' : 'OK') : ($cost!==null || $saving!==null ? 'PARTIAL' : 'NO_DATA'),
            'expected_blocks'=>$expected,'uses_hourly_csv'=>$anyCsv,'history_export_wib'=>'2026-12-24 15:23:34',
            'meters'=>$meters,
            'energy_summary'=>['pln1_kwh'=>$lv1,'lvmdp2_kwh'=>$lv2,'plts_kwh'=>$solar,
                'pln2_kwh'=>$pln2,'grand_total_kwh'=>$grand,'solar_pct'=>$solarPct],
            'estimated_pln_rp'=>$cost,'estimated_plts_saving_rp'=>$saving];
    }

    private static function number(mixed $v): ?float
    {
        if ($v === null || !is_numeric($v)) return null;
        $n = (float) $v;
        return is_finite($n) && $n >= 0 ? $n : null;
    }

    private static function wib(?int $epoch): ?string
    {
        if ($epoch === null || $epoch <= 0) return null;
        return (new DateTimeImmutable('@' . $epoch))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('Y-m-d H:i:s');
    }

    private static function meterWindow(string $id, array $slots, int $end): array
    {
        $n = self::WINDOW_MINUTES;
        $start = $end - $n * 60;
        $prev = null;
        $first = null;
        $last = null;
        $copies = 0;
        $reason = 'OK';
        for ($t = $start; $t <= $end; $t += 60) {
            $at = $slots[$id][$t] ?? [];
            if (count($at) !== 1) {
                $reason = count($at) > 1 ? 'DUPLIKAT' : 'MENIT KOSONG';
                break;
            }
            $r = $at[0];
            $v = self::number($r['energy_total'] ?? null);
            $source = $r['sumber_energy'] ?? null;
            if (($r['panel_name'] ?? null) !== self::METERS[$id]) { $reason = 'MAPPING BERBEDA'; break; }
            if ($v === null || !in_array($source, ['AKTUAL','SALINAN'], true)) { $reason = 'DATA KOSONG'; break; }
            if (($t === $start || $t === $end) && ($source !== 'AKTUAL' || ($r['status_energy'] ?? null) !== 'CONNECT')) {
                $reason = 'BATAS BUKAN AKTUAL'; break;
            }
            // No interpolation, no replacement, and reject any observed counter decrease/reset.
            if ($prev !== null && $v < $prev) { $reason = 'COUNTER TURUN / RESET'; break; }
            if ($t === $start) $first = $v;
            if ($t === $end) $last = $v;
            if ($source === 'SALINAN') $copies++;
            $prev = $v;
        }
        $kwh = $reason === 'OK' && $first !== null && $last !== null ? $last - $first : null;
        $kw = $kwh !== null ? $kwh * (60.0 / $n) : null;
        if ($kw !== null && !is_finite($kw)) { $reason = 'DATA INVALID'; $kw = null; $kwh = null; }
        return ['panel' => self::METERS[$id], 'valid' => $kw !== null,
            'reason' => $reason, 'intermediate_copy_count' => $copies,
            'window_kwh' => $kwh, 'kw' => $kw];
    }

    /** Latest shared usable ten-minute window ending at most ten minutes ago. */
    public static function assemble(int $now, array $rows): array
    {
        $slots = [];
        $top = null;
        foreach ($rows as $row) {
            $id = $row['device_id'] ?? '';
            if (!isset(self::METERS[$id]) || !isset($row['slot_epoch'])) continue;
            $t = (int) $row['slot_epoch'];
            if ($t <= 0 || $t % 60 !== 0 || $t > $now) continue;
            $slots[$id][$t][] = $row;
            if ($top === null || $t > $top) $top = $t;
        }
        $chosen = null;
        $selected = null;
        $failed = [];
        $partialEnd = null;
        $bestCount = 0;
        $status = 'STALE';
        if ($top !== null && $now - $top <= self::MAX_END_AGE_SECONDS) {
            for ($end = $top; $now - $end <= self::MAX_END_AGE_SECONDS; $end -= 60) {
                $meters = [];
                foreach (self::METERS as $id => $panel) $meters[$id] = self::meterWindow($id, $slots, $end);
                $validCount = count(array_filter($meters, fn($m) => $m['valid']));
                if ($end === $top) $failed = $meters;
                if ($validCount > $bestCount) {
                    $failed = $meters; $partialEnd = $end; $bestCount = $validCount;
                }
                if ($validCount === count(self::METERS)) {
                    $chosen = $end; $selected = $meters; $status = 'OK'; break;
                }
            }
            if ($chosen === null) $status = 'PARTIAL';
        }
        // An unvalidated shared window must not publish a combined value.
        $meters = $selected ?? $failed;
        if (!$meters) {
            foreach (self::METERS as $id=>$panel) $meters[$id]=['panel'=>$panel,'valid'=>false,'reason'=>'DATA LOG STALE / KOSONG','intermediate_copy_count'=>0,'window_kwh'=>null,'kw'=>null];
        }
        $usableWindow = $chosen !== null || $partialEnd !== null;
        $pln1 = $usableWindow ? $meters['EM002']['kw'] : null;
        $lv2 = $usableWindow ? $meters['EM003']['kw'] : null;
        $solar = $usableWindow ? $meters['EM050']['kw'] : null;
        $pln2 = $lv2 !== null && $solar !== null ? $lv2 + $solar : null;
        $grand = $chosen !== null && $pln1 !== null && $pln2 !== null ? $pln1 + $pln2 : null;
        $pct = $grand !== null && $grand > 0 ? $solar / $grand * 100.0 : null;
        $copyCount = $chosen === null ? null : array_sum(array_column($meters,'intermediate_copy_count'));
        return [
            'source' => 'BMS_ENERGY / em62.datalog_energy', 'source_connected' => true,
            'window_minutes' => self::WINDOW_MINUTES, 'status' => $status,
            'server_wib' => self::wib($now),
            'interval_start_wib' => $chosen !== null ? self::wib($chosen - self::WINDOW_MINUTES * 60) : null,
            'interval_end_wib' => self::wib($chosen),
            'latest_log_wib' => self::wib($top),
            'interval_age_seconds' => $chosen !== null ? $now - $chosen : null,
            // A shared partial window is only for individual meter figures, never the total or solar share.
            'partial_start_wib' => $chosen === null && $partialEnd !== null ? self::wib($partialEnd - self::WINDOW_MINUTES * 60) : null,
            'partial_end_wib' => $chosen === null ? self::wib($partialEnd) : null,
            'partial_valid_meters' => $chosen === null ? $bestCount : 0,
            'window_quality' => $chosen === null ? ($partialEnd !== null ? 'PARTIAL COMMON WINDOW' : 'NO VALID COMMON WINDOW') : ($copyCount > 0 ? 'AKTUAL ENDPOINT / SALINAN DI TENGAH' : 'AKTUAL'),
            'intermediate_copy_count' => $copyCount,
            'meters' => $meters,
            'summary' => ['pln1_kw'=>$pln1, 'lvmdp2_kw'=>$lv2, 'plts_kw'=>$solar, 'pln2_kw'=>$pln2, 'grand_total_kw'=>$grand, 'solar_pct'=>$pct],
        ];
    }
}
