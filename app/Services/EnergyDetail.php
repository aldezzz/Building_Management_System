<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use ZipArchive;

/** Energy menu only. Remote database is strictly read-only; never read local demo energy logs. */
final class EnergyDetail
{
    private PDO $pdo;
    private array $meta;
    private string $archive;
    private float $deadline = 0.0;
    private const TZ='Asia/Jakarta';

    public function __construct(string $privatePath,?string $credentialPath=null)
    {
        $auth=json_decode((string)@file_get_contents($credentialPath??($privatePath.'/energy-overview.json')),true,512,JSON_THROW_ON_ERROR);
        if (($auth['username']??null)!=='BMS_ENERGY_VIEW' || empty($auth['password'])) throw new RuntimeException('Missing dedicated viewer credentials.');
        $this->meta=json_decode((string)@file_get_contents($privatePath.'/energy-master-v5.json'),true,512,JSON_THROW_ON_ERROR);
        if (count($this->meta)!==62) throw new RuntimeException('Invalid reviewed master inventory.');
        $this->archive=$privatePath.'/energy-history-v5.zip';
        $this->pdo=new PDO('pgsql:host=192.104.113.63;port=5432;dbname=BMS_ENERGY;connect_timeout=3;sslmode=prefer',$auth['username'],$auth['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $this->pdo->exec("SET default_transaction_read_only = on");
        $this->pdo->exec("SET statement_timeout = '12000ms'");
        $this->pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        $id=$this->q("SELECT current_database() db,current_user AS username,current_setting('transaction_read_only') ro, CASE WHEN rolsuper THEN 1 ELSE 0 END AS superuser FROM pg_roles WHERE rolname=current_user")[0]??[];
        if (($id['db']??'')!=='BMS_ENERGY'||($id['username']??'')!=='BMS_ENERGY_VIEW'||($id['ro']??'')!=='on'||(int)($id['superuser']??1)!==0) throw new RuntimeException('Source identity or read-only failed.');
        $perms=$this->q("SELECT relname FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='em62' AND c.relkind IN ('r','p','v','m','f') AND has_table_privilege(c.oid,'INSERT,UPDATE,DELETE,TRUNCATE')");
        if ($perms) throw new RuntimeException('Viewer has write privileges.');
    }

    private function q(string $sql,array $params=[]):array
    {
        if ($this->deadline>0 && microtime(true)>$this->deadline) throw new RuntimeException('Detail query time budget exceeded; retry later.');
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec('SET TRANSACTION READ ONLY');
            $s=$this->pdo->prepare($sql);$s->execute($params);$r=$s->fetchAll();$this->pdo->commit();return $r;
        } catch(Throwable $e) {if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    private static function num(mixed $v):?float
    { if ($v===null||!is_numeric($v))return null; $n=(float)$v;return is_finite($n)&&$n>=0?$n:null; }
    private static function time(string $v):DateTimeImmutable
    { $t=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new DateTimeZone(self::TZ));if (!$t||$t->format('Y-m-d H:i:s')!==$v)throw new RuntimeException('Invalid WIB timestamp.');return $t; }
    private static function sumKnown(array $v):?float
    { return in_array(null,$v,true)?null:array_sum($v); }

    private function history(string $month):array
    {
        $z=new ZipArchive();
        if ($z->open($this->archive,ZipArchive::RDONLY)!==true)throw new RuntimeException('History archive unavailable.');
        $h=$z->getStream($month.'.csv');
        if ($h===false){$z->close();return [];}
        $result=[];
        try {
            if(fgetcsv($h,0,',','"','')!==['device_id','panel_name','hour_start_wib','hour_end_wib','sample_start_wib','sample_end_wib','stand_start_kwh','stand_end_kwh','source_kind','source_file'])throw new RuntimeException('Invalid history header.');
            while(($r=fgetcsv($h,0,',','"',''))!==false){
                if(count($r)!==10)throw new RuntimeException('Invalid history row.');
                [$id,$panel,$a,$b,$x,$y,$sa,$sb,$kind,$file]=$r;
                $t=self::time($a);$v=self::num($sa);$w=self::num($sb);
                if(!isset($this->meta[$id])||$this->meta[$id]['panel']!==$panel||$id==='EM019'||substr($a,0,7)!==$month||$t->format('i:s')!=='00:00'||
                    $t->modify('+1 hour')->format('Y-m-d H:i:s')!==$b||$t->modify('-1 second')->format('Y-m-d H:i:s')!==$x||$t->modify('+59 minutes +59 seconds')->format('Y-m-d H:i:s')!==$y||
                    $v===null||$w===null||$w<$v||($v==0&&$w>0)||isset($result[$id][$a])||!in_array($kind,['CSV_HOUR_PRE_DB_CANDIDATE','CSV_HOUR_OVERLAP_CHECKED_CANDIDATE','CSV_HOUR_NO_DB_CANDIDATE'],true))throw new RuntimeException('Invalid history candidate.');
                $result[$id][$a]=['kwh'=>$w-$v,'kind'=>$kind];
            }
        }finally{fclose($h);$z->close();}
        return $result;
    }
    /** Returns rate and whether a single valid rate covers the complete hour. No tariff is not zero tariff. */
    private static function rate(string $hour,array $tariffs):array
    {
        $selected=null;$count=0;$date=substr($hour,0,10);
        foreach($tariffs as $t){if($t['berlaku']>$date)continue;if($selected===null||$t['berlaku']>$selected['berlaku']){$selected=$t;$count=1;}elseif($t['berlaku']===$selected['berlaku'])$count++;}
        if(!$selected)return ['rate'=>null,'csv_allowed'=>true];
        $l=self::num($selected['lwbp']);$w=self::num($selected['wbp']);$a=$selected['mulai'];$b=$selected['akhir'];$at=substr($hour,11,8);
        if($count!==1||$l===null||$w===null||!preg_match('/^(?:[01][0-9]|2[0-3]):00:00$/',(string)$a)||!preg_match('/^(?:[01][0-9]|2[0-3]):00:00$/',(string)$b)||$a===$b)return ['rate'=>null,'csv_allowed'=>false];
        return ['rate'=>($a<$b?($at>=$a&&$at<$b):($at>=$a||$at<$b))?$w:$l,'csv_allowed'=>true];
    }

    /** Read a bounded slice, avoiding a single all-panel month query. */
    private function queryHours(DateTimeImmutable $a,DateTimeImmutable $b):array
    {
        return $this->q(<<<'SQL'
WITH clock AS NOT MATERIALIZED (SELECT CAST(:start AS timestamptz) AS a,CAST(:finish AS timestamptz) AS b),
samples AS (
 SELECT d.device_id,d.waktu,min(d.energy_total) AS stand,
 count(*)=1 AND bool_and(COALESCE(d.energy_total>=0 AND d.energy_total::text NOT IN ('NaN','Infinity','-Infinity') AND d.sumber_energy IN ('AKTUAL','SALINAN'),false)) AS usable,
 count(*)=1 AND bool_and(COALESCE(d.sumber_energy='AKTUAL' AND d.status_energy='CONNECT',false)) AS actual
 FROM em62.datalog_energy d CROSS JOIN clock c
 WHERE d.profil<>'cub' AND d.device_id<>'EM019' AND d.waktu>=c.a AND d.waktu<=c.b AND date_trunc('minute',d.waktu)=d.waktu GROUP BY d.device_id,d.waktu
), seq AS (
 SELECT s.*,lag(waktu) OVER w AS pt,lag(stand) OVER w AS ps,lag(usable) OVER w AS pu,lag(actual) OVER w AS pa
 FROM samples s WINDOW w AS(PARTITION BY device_id ORDER BY waktu)
), steps AS (
 SELECT s.*,date_bin(interval '10 minutes',waktu-interval '1 minute',timestamptz '2000-01-01 00:00:00+07') AS block_start FROM seq s
), blocks AS (
 SELECT s.device_id,s.block_start,sum(s.stand-s.ps) AS kwh FROM steps s CROSS JOIN clock c
 WHERE s.block_start>=c.a AND s.block_start+interval '10 minutes'<=c.b
 GROUP BY s.device_id,s.block_start
 HAVING count(*)=10 AND min(s.waktu)=s.block_start+interval '1 minute' AND max(s.waktu)=s.block_start+interval '10 minutes'
 AND bool_and(COALESCE(s.usable AND s.pu AND s.pt=s.waktu-interval '1 minute' AND s.stand>=s.ps,false))
 AND bool_and(CASE WHEN s.waktu=s.block_start+interval '1 minute' THEN COALESCE(s.pa,false) ELSE true END)
 AND bool_and(CASE WHEN s.waktu=s.block_start+interval '10 minutes' THEN COALESCE(s.actual,false) ELSE true END)
), rated AS (
 SELECT b.*, t.berlaku IS NOT NULL AS has_tariff,
 CASE WHEN t.lwbp>=0 AND t.wbp>=0 AND t.lwbp::text NOT IN ('NaN','Infinity','-Infinity') AND t.wbp::text NOT IN ('NaN','Infinity','-Infinity') AND t.mulai IS NOT NULL AND t.akhir IS NOT NULL AND t.mulai<>t.akhir AND mod(EXTRACT(EPOCH FROM t.mulai),600)=0 AND mod(EXTRACT(EPOCH FROM t.akhir),600)=0
 THEN b.kwh*CASE WHEN t.mulai<t.akhir AND b.block_start::time>=t.mulai AND b.block_start::time<t.akhir THEN t.wbp WHEN t.mulai>t.akhir AND (b.block_start::time>=t.mulai OR b.block_start::time<t.akhir) THEN t.wbp ELSE t.lwbp END END AS rupiah
 FROM blocks b LEFT JOIN LATERAL (SELECT berlaku,lwbp,wbp,mulai,akhir FROM em62.master_tarif WHERE berlaku<=b.block_start::date ORDER BY berlaku DESC LIMIT 1) t ON true
), accepted AS (
 SELECT * FROM rated WHERE rupiah IS NOT NULL OR NOT has_tariff
), peaks AS (
 SELECT max(g.kwh*6) AS grid_peak FROM (
   SELECT block_start,sum(kwh) AS kwh FROM accepted
   WHERE device_id IN ('EM002','EM003') GROUP BY block_start HAVING count(*)=2
 ) g
)
SELECT r.device_id,to_char(date_trunc('hour',r.block_start),'YYYY-MM-DD HH24:MI:SS') AS hour_start,count(*) AS n,sum(r.kwh) AS kwh,
 CASE WHEN count(r.rupiah)=count(*) THEN sum(r.rupiah) END AS rp,
 max(r.kwh*6) FILTER(WHERE r.block_start+interval '10 minutes'=c.b) AS latest_kw,
 max(p.grid_peak) AS grid_peak
FROM accepted r CROSS JOIN clock c CROSS JOIN peaks p GROUP BY r.device_id,date_trunc('hour',r.block_start) ORDER BY r.device_id,date_trunc('hour',r.block_start)
SQL,['start'=>$a->format('Y-m-d H:i:s P'),'finish'=>$b->format('Y-m-d H:i:s P')]);
    }

    public static function splitPoint(DateTimeImmutable $a,DateTimeImmutable $b):?DateTimeImmutable
    {
        $mid=$a->setTimestamp(intdiv(intdiv($a->getTimestamp()+$b->getTimestamp(),2),3600)*3600);
        return $mid>$a&&$mid<$b?$mid:null;
    }

    private function boundedHours(DateTimeImmutable $a,DateTimeImmutable $b,?callable $progress):array
    {
        try { return $this->queryHours($a,$b); }
        catch(PDOException $e) {
            // Retry only server statement-timeout cancellations, never manual cancellation.
            if((string)$e->getCode()!=='57014'||stripos($e->getMessage(),'statement timeout')===false)throw $e;
            $mid=self::splitPoint($a,$b);
            if(!$mid)throw $e;
            if($progress)$progress('TIMEOUT: split at '.$mid->format('Y-m-d H:i').' WIB');
            $left=$this->boundedHours($a,$mid,$progress);
            foreach($left as &$h)$h['latest_kw']=null;
            unset($h);
            return array_merge($left,$this->boundedHours($mid,$b,$progress));
        }
    }

    public static function mergeHours(array &$db,?float &$peak,array &$latest,array $rows,bool $final):void
    {
        foreach($rows as $h){
            $id=$h['device_id'];$key=$h['hour_start'];
            if(isset($db[$id][$key]))throw new RuntimeException('Unexpected overlapping meter-hour.');
            $db[$id][$key]=$h;
            $p=self::num($h['grid_peak']);
            if($p!==null)$peak=$peak===null?$p:max($peak,$p);
            if($final&&$h['latest_kw']!==null)$latest[$id]=self::num($h['latest_kw']);
        }
    }

    /** Table-only fallback: never changes communication status or live SCADA values. */
    private function tableFallback(array $meters,string $cutoff):array
    {
        $fields=['last_reading_kwh'=>['energy_total','energy'],'current_r'=>['current_r','current'],'current_s'=>['current_s','current'],'current_t'=>['current_t','current']];
        foreach($fields as $key=>[$column,$kind]) {
            $ids=array_keys(array_filter($meters,fn($m)=>$m['em_code']!=='EM019'&&$m[$key]===null));
            if(!$ids)continue;
            try {
                $sql="SELECT m.device_id, v.val,v.stamp FROM em62.master_meter m CROSS JOIN LATERAL (SELECT d.$column AS val,to_char(d.waktu,'YYYY-MM-DD HH24:MI:SS') AS stamp FROM em62.datalog_energy d WHERE d.device_id=m.device_id AND d.panel_name=m.panel_name AND d.profil<>'cub' AND d.waktu<=CAST(:finish AS timestamptz) AND d.status_$kind='CONNECT' AND d.sumber_$kind='AKTUAL' AND d.$column>=0 AND d.$column::text NOT IN ('NaN','Infinity','-Infinity') AND NOT EXISTS (SELECT 1 FROM em62.datalog_energy x WHERE x.device_id=d.device_id AND x.waktu=d.waktu GROUP BY x.device_id,x.waktu HAVING count(*)>1) ORDER BY d.waktu DESC LIMIT 1) v WHERE m.device_id IN (".implode(',',array_fill(0,count($ids),'?')).")";
                // PDO does not support mixed positional and named placeholders.
                $sql=str_replace(':finish','?',$sql);
                foreach($this->q($sql,array_merge([$cutoff],$ids)) as $r){$v=self::num($r['val']);if($v!==null)$meters[$r['device_id']]['table_last_valid'][$key]=['value'=>$v,'stamp'=>$r['stamp'].' WIB'];}
            }catch(PDOException|RuntimeException $e){ /* retain unavailable value; never invent a reading */ }
        }
        $ids=array_keys(array_filter($meters,fn($m)=>$m['em_code']!=='EM019'&&$m['last_hourly_kw']===null));
        if($ids)try {
            $sql=<<<'SQL'
SELECT m.device_id,v.kw,to_char(v.waktu,'YYYY-MM-DD HH24:MI:SS') AS stamp
FROM em62.master_meter m CROSS JOIN LATERAL (
 SELECT e.waktu,b.kw FROM em62.datalog_energy e
 CROSS JOIN LATERAL (
  SELECT (max(stand)-min(stand))*6 AS kw FROM (
   SELECT d.waktu,d.energy_total AS stand,d.sumber_energy,d.status_energy,lag(d.energy_total) OVER(ORDER BY d.waktu) AS prev
   FROM em62.datalog_energy d WHERE d.device_id=m.device_id AND d.panel_name=m.panel_name AND d.profil<>'cub'
   AND d.waktu BETWEEN e.waktu-interval '10 minutes' AND e.waktu AND date_trunc('minute',d.waktu)=d.waktu
  ) x HAVING count(*)=11 AND count(DISTINCT waktu)=11 AND bool_and(COALESCE(stand>=0 AND stand::text NOT IN ('NaN','Infinity','-Infinity') AND sumber_energy IN ('AKTUAL','SALINAN') AND (prev IS NULL OR stand>=prev),false))
  AND bool_and(CASE WHEN waktu IN(e.waktu,e.waktu-interval '10 minutes') THEN COALESCE(sumber_energy='AKTUAL' AND status_energy='CONNECT',false) ELSE true END)
 ) b WHERE e.device_id=m.device_id AND e.panel_name=m.panel_name AND e.profil<>'cub' AND e.waktu<=CAST(? AS timestamptz) AND e.status_energy='CONNECT' AND e.sumber_energy='AKTUAL' AND date_bin(interval '10 minutes',e.waktu,timestamptz '2000-01-01 00:00:00+07')=e.waktu
 ORDER BY e.waktu DESC LIMIT 1
) v WHERE m.device_id IN (
SQL;
            $sql.=implode(',',array_fill(0,count($ids),'?')).')';
            foreach($this->q($sql,array_merge([$cutoff],$ids)) as $r){$v=self::num($r['kw']);if($v!==null)$meters[$r['device_id']]['table_last_valid']['last_hourly_kw']=['value'=>$v,'stamp'=>$r['stamp'].' WIB'];}
        }catch(PDOException|RuntimeException $e){ /* keep unavailable */ }
        return $meters;
    }

    public function read(string $month,?callable $cacheDay=null,?callable $progress=null,?string $asOf=null,int $budgetSeconds=110):array
    {
        $this->deadline=microtime(true)+$budgetSeconds;
        if($progress)$progress('CLOCK');
        if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/',$month))throw new RuntimeException('Invalid month.');
        $now=self::time($this->q("SELECT to_char(date_bin(interval '10 minutes',statement_timestamp(),timestamptz '2000-01-01 00:00:00+07'),'YYYY-MM-DD HH24:MI:SS') as cutoff")[0]['cutoff']);
        $until=$asOf===null?$now:self::time($asOf);
        if($until>$now||((int)$until->format('i'))%10!==0||$until->format('s')!=='00')throw new RuntimeException('Invalid comparison cutoff.');
        $start=self::time($month.'-01 00:00:00');$end=min($until,$start->modify('+1 month'));
        if ($end<$start)$end=$start;
        $cutoff=$end->format('Y-m-d H:i:s');$begin=$start->format('Y-m-d H:i:s');
        $expected=(int)(($end->getTimestamp()-$start->getTimestamp())/60);
        if($progress)$progress('MASTER 62 / maintenance metadata');
        $master=$this->q("SELECT m.device_id,m.panel_name,m.kelompok,m.profil,m.modbus_id, CASE WHEN s.maintenance IS TRUE THEN 'M' WHEN s.maintenance IS FALSE THEN 'O' ELSE 'U' END AS op_status FROM em62.master_meter m LEFT JOIN em62.status_operasi s USING(device_id) ORDER BY m.device_id");
        $masters=[];
        foreach($master as $m){$id=$m['device_id'];$v=$this->meta[$id]??null;if(!$v||isset($masters[$id])||$m['panel_name']!==$v['panel']||$m['kelompok']!==$v['group_name']||$m['profil']!==$v['profile'])throw new RuntimeException('Master mapping changed.');$masters[$id]=$m;}
        if(count($masters)!==62)throw new RuntimeException('Master meter count differs from reviewed 62.');
        if($progress)$progress('TARIFF');
        $tariffs=$this->q("SELECT berlaku,lwbp,wbp,mulai,akhir FROM em62.master_tarif ORDER BY berlaku");
        if(count(array_unique(array_column($tariffs,'berlaku')))!==count($tariffs))throw new RuntimeException('Duplicate effective tariff dates.');
        // Shared endpoints are included on both sides, but each complete 10-minute
        // interval belongs to exactly one range. Day and fallback boundaries use whole hours.
        $db=[];$peak=null;$latest=[];
        // Find the first actual source day without assuming the old export's date range.
        // Empty days are still included in CSV coverage. If discovery times out, scan
        // every date normally rather than treating an inconclusive query as no data.
        $first=$start;
        if($expected>0){
            if($progress)$progress('FIRST DATALOG DAY');
            try {
                $firstRows=$this->q(<<<'SQL'
SELECT to_char(min(d.waktu),'YYYY-MM-DD') AS first_day
FROM em62.datalog_energy d
WHERE d.waktu>=CAST(:start AS timestamptz) AND d.waktu<=CAST(:finish AS timestamptz)
AND d.profil<>'cub' AND d.device_id<>'EM019'
SQL,['start'=>$begin,'finish'=>$cutoff]);
                if(count($firstRows)!==1||!array_key_exists('first_day',$firstRows[0]))throw new RuntimeException('First datalog day response invalid.');
                $found=$firstRows[0]['first_day'];
                $first=$found===null?$end:max($start,self::time($found.' 00:00:00'));
                if($progress)$progress('FIRST DATALOG DAY: '.($found??'none'));
            }catch(PDOException $e){
                if((string)$e->getCode()!=='57014'||stripos($e->getMessage(),'statement timeout')===false)throw $e;
                if($progress)$progress('FIRST DATALOG DAY timeout; checking every date');
            }
        }
        $tariffKey=hash('sha256',json_encode($tariffs,JSON_THROW_ON_ERROR));
        for($a=$first;$a<$end;$a=$b){
            $b=min($a->modify('+1 day'),$end);
            $label=$a->format('Y-m-d H:i').' to '.$b->format('Y-m-d H:i').' WIB';
            $work=fn()=> $this->boundedHours($a,$b,$progress);
            $key='bms_energy_detail_v51_day_'.hash('sha256',$label.'|'.$tariffKey);
            // Only closed days are cached. Refresh within 30 minutes, including backfilled data.
            $closedDay=$b==$a->modify('+1 day') && $b<=$now->setTime(0,0);
            if($progress)$progress('HISTORY '.$label);
            $rows=$cacheDay!==null&&$closedDay?$cacheDay($key,$work):$work();
            self::mergeHours($db,$peak,$latest,$rows,$b==$end);
            if($progress)$progress('PASS history range: '.count($rows).' meter-hours');
        }
        if($progress)$progress('DATALOG ENDPOINT');
        // Historical end-of-window readings only. Never read live_energy/live_raw.
        $last=$expected>0?$this->q(<<<'SQL'
SELECT d.device_id,d.panel_name,d.status_energy,d.sumber_energy,d.status_current,d.sumber_current,
 d.energy_total,d.cubical_raw,d.current_r,d.current_s,d.current_t,to_char(d.waktu,'YYYY-MM-DD HH24:MI:SS') AS stamp
 FROM em62.datalog_energy d WHERE d.waktu=CAST(:finish AS timestamptz)
SQL,['finish'=>$cutoff]):[];
        if($progress)$progress('CSV history and monthly summary');
        $history=$this->history($month);
        $readings=[];$duplicates=[];
        foreach($last as $r){$id=$r['device_id'];if(isset($readings[$id]))$duplicates[$id]=true;$readings[$id]=$r;}
        $meters=[];$dailyByMeter=[];$groups=[];$main=['EM002','EM003','EM050'];
        foreach($this->meta as $id=>$v){
            $m=$masters[$id];$dbn=0;$csvh=0;$unverified=0;$kwh=0.0;$rp=0.0;$ratedMinutes=0;$selectedMinutes=0;$days=[];
            if($id!=='EM019')for($t=$start;$t<$end;$t=$t->modify('+1 hour')){
                $key=$t->format('Y-m-d H:i:s');$day=substr($key,0,10);$limit=min(6,(int)(($end->getTimestamp()-$t->getTimestamp())/600));$real=$db[$id][$key]??null;$old=$history[$id][$key]??null;$rate=self::rate($key,$tariffs);
                $n=(int)($real['n']??0);$useCsv=$limit===6&&$n<6&&$old!==null&&$rate['csv_allowed'];
                $val=null;$cost=null;$minutes=0;$dblocks=0;$ch=0;$unc=0;
                if($useCsv){$val=$old['kwh'];$cost=$rate['rate']!==null?$val*$rate['rate']:null;$minutes=60;$ch=1;$unc=$old['kind']==='CSV_HOUR_NO_DB_CANDIDATE'?1:0;}
                elseif($n>0){$val=self::num($real['kwh']);$cost=self::num($real['rp']);$minutes=$n*10;$dblocks=$n;}
                if($val===null)continue;
                $selectedMinutes+=$minutes;$dbn+=$dblocks;$csvh+=$ch;$unverified+=$unc;$kwh+=$val;if($cost!==null){$rp+=$cost;$ratedMinutes+=$minutes;}
                $days[$day]??=['device_id'=>$id,'date'=>$day,'kwh'=>0.0,'covered_minutes'=>0,'db_blocks'=>0,'csv_hours'=>0,'unverified_csv_hours'=>0,'rated_minutes'=>0,'rp'=>0.0];
                $days[$day]['kwh']+=$val;$days[$day]['covered_minutes']+=$minutes;$days[$day]['db_blocks']+=$dblocks;$days[$day]['csv_hours']+=$ch;$days[$day]['unverified_csv_hours']+=$unc;
                if($cost!==null){$days[$day]['rp']+=$cost;$days[$day]['rated_minutes']+=$minutes;}
            }
            foreach($days as &$dayData){if($dayData['rated_minutes']!==$dayData['covered_minutes'])$dayData['rp']=null;}unset($dayData);
            $dailyByMeter[$id]=$days;$r=$readings[$id]??[];$usable=!isset($duplicates[$id])&&($r['panel_name']??'')===$v['panel'];
            $actual=$usable&&($r['status_energy']??'')==='CONNECT'&&($r['sumber_energy']??'')==='AKTUAL';
            $current=$usable&&($r['status_current']??'')==='CONNECT'&&($r['sumber_current']??'')==='AKTUAL';
            $item=['id'=>$v['panel'],'em_code'=>$id,'name'=>$v['name'],'em_group'=>$v['group'],'em_group_name'=>$v['group_name'],'category'=>$v['category'],'unit_id'=>(int)$m['modbus_id'],'op_status'=>$m['op_status'],
                'last_reading_kwh'=>$actual&&$id!=='EM019'?self::num($r['energy_total']??null):null,'cubical_raw'=>$actual&&$id==='EM019'?self::num($r['cubical_raw']??null):null,'last_hourly_kw'=>$latest[$id]??null,
                'current_r'=>$current?self::num($r['current_r']??null):null,'current_s'=>$current?self::num($r['current_s']??null):null,'current_t'=>$current?self::num($r['current_t']??null):null,
                'last_recorded_at'=>$usable?($r['stamp'].' WIB'):'--','energy_status'=>$usable?($r['status_energy']??'NO DATA'):'NO DATA','active'=>$actual&&($latest[$id]??0)>0,
                'month_kwh'=>$selectedMinutes>0?$kwh:null,'month_rp'=>$selectedMinutes>0&&$ratedMinutes===$selectedMinutes?$rp:null,'covered_minutes'=>$selectedMinutes,'coverage_pct'=>$expected>0&&$id!=='EM019'?round(100*$selectedMinutes/$expected,2):null,'db_blocks'=>$dbn,'csv_hours'=>$csvh,'unverified_csv_hours'=>$unverified,'profile'=>$v['profile']];
            $meters[$id]=$item;
            $g=$v['group'];$groups[$g]??=['group'=>$g,'code'=>'EM '.$g,'name'=>$v['group_name'],'total'=>0,'maintenance'=>0,'operational'=>0,'unknown'=>0,'month_kwh'=>null,'valid_meters'=>0,'partial'=>false];
            $groups[$g]['total']++;$groups[$g]['maintenance']+=(int)($m['op_status']==='M');$groups[$g]['operational']+=(int)($m['op_status']==='O');$groups[$g]['unknown']+=(int)($m['op_status']==='U');
            if($item['month_kwh']!==null){$groups[$g]['month_kwh']=($groups[$g]['month_kwh']??0)+$item['month_kwh'];$groups[$g]['valid_meters']++;}
            if($item['coverage_pct']!==100.0)$groups[$g]['partial']=true;
        }
        ksort($groups);
        $grid=self::sumKnown([$meters['EM002']['month_kwh'],$meters['EM003']['month_kwh']]);$solar=$meters['EM050']['month_kwh'];$total=self::sumKnown([$grid,$solar]);
        $p1=$meters['EM002']['month_kwh'];$p2=self::sumKnown([$meters['EM003']['month_kwh'],$solar]);
        $cost=self::sumKnown([$meters['EM002']['month_rp'],$meters['EM003']['month_rp']]);
        $partial=$expected===0||count(array_filter($main,fn($id)=>$meters[$id]['covered_minutes']!==$expected))>0;
        $daily=[];$dates=[];
        foreach($main as $id)foreach($dailyByMeter[$id] as $day=>$unused)$dates[$day]=true;
        ksort($dates);$daysLogged=count($dates);
        for($t=$start;$t<$end;$t=$t->modify('+1 day'))$dates[$t->format('Y-m-d')]=true;
        ksort($dates);
        foreach($dates as $day=>$unused){$a=$dailyByMeter['EM002'][$day]['kwh']??null;$b=$dailyByMeter['EM003'][$day]['kwh']??null;$c=$dailyByMeter['EM050'][$day]['kwh']??null;
            $daily[]=['date'=>$day,'grid_kwh'=>self::sumKnown([$a,$b]),'plts_kwh'=>$c,'coverage_minutes'=>array_map(fn($id)=>$dailyByMeter[$id][$day]['covered_minutes']??0,$main)];}
        $top=array_values(array_filter($meters,fn($m)=>$m['em_group']!==1&&$m['month_kwh']!==null&&$m['month_kwh']>0));usort($top,fn($a,$b)=>$b['month_kwh']<=>$a['month_kwh']);
        if($expected>0)$meters=$this->tableFallback($meters,$cutoff);
        return ['source'=>'BMS_ENERGY / em62.datalog_energy + reconciled hourly CSV','month'=>$month,'month_label'=>$month,'cutoff_wib'=>$cutoff,'latest_date'=>$daysLogged>0?max(array_merge(array_keys($dailyByMeter['EM002']),array_keys($dailyByMeter['EM003']),array_keys($dailyByMeter['EM050']))):null,'status'=>$total===null?'NO_DATA':($partial?'PARTIAL':(array_sum(array_map(fn($id)=>$meters[$id]['csv_hours'],$main))>0?'ESTIMATE':'OK')),'expected_minutes'=>$expected,'total_meters'=>count($meters),
            'operational_count'=>count(array_filter($meters,fn($m)=>$m['op_status']==='O')),'maintenance_count'=>count(array_filter($meters,fn($m)=>$m['op_status']==='M')),'em_groups'=>array_values($groups),
            'summary'=>['grid_kwh'=>$grid,'plts_kwh'=>$solar,'total_plant_kwh'=>$total,'pln1_kwh'=>$p1,'pln2_kwh'=>$p2,'solar_pct'=>$total!==null&&$total>0?100*$solar/$total:null,'peak_kw'=>$peak,'est_pln_cost_rp'=>$cost,'est_plts_saving_rp'=>$meters['EM050']['month_rp'],'days_logged'=>$daysLogged],
            'daily'=>$daily,'meters'=>array_values($meters),'top_consumers'=>$top,'daily_by_meter'=>$dailyByMeter];
    }
}
