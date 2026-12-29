<?php
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * EM019 only. RAW stand is retained. All energy/money are provisional at 1 RAW = 1 kWh.
 * This service never participates in existing PLN, PLTS, group or peak totals.
 */
final class CubicalEnergy
{
    private PDO $pdo;
    private float $deadline;
    private const TZ = 'Asia/Jakarta';
    private const SCALE = 1.0;
    // Parameters from actual PLN invoice issued Dec 2026 (usage Nov 2026).
    // Keep assumptions explicit; this is not an official billing engine.
    private const PBJT = 0.02;
    private const METERAI_RP = 10000;
    private const WBP_FALLBACK_SHARE = 187548.0 / 1057824.0;
    private string $historyPath;

    public function __construct(string $privatePath,?string $credentialPath=null)
    {
        $this->deadline = microtime(true) + 100;
        $this->historyPath = $privatePath.'/energy-cubical-hourly-v52.csv';
        $auth = json_decode((string)@file_get_contents($credentialPath??($privatePath.'/energy-overview.json')), true, 512, JSON_THROW_ON_ERROR);
        if (($auth['username'] ?? '') !== 'BMS_ENERGY_VIEW' || !is_string($auth['password'] ?? null) || $auth['password'] === '')
            throw new RuntimeException('Dedicated viewer credentials required.');
        $this->pdo = new PDO('pgsql:host=192.104.113.63;port=5432;dbname=BMS_ENERGY;connect_timeout=3;sslmode=prefer',
            $auth['username'], $auth['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $this->pdo->exec("SET default_transaction_read_only = on");
        $this->pdo->exec("SET statement_timeout = '12000ms'");
        $this->pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
        $id=$this->query("SELECT current_database() db,current_user username,current_setting('transaction_read_only') ro,CASE WHEN rolsuper THEN 1 ELSE 0 END superuser FROM pg_roles WHERE rolname=current_user")[0]??[];
        if (($id['db']??'')!=='BMS_ENERGY'||($id['username']??'')!=='BMS_ENERGY_VIEW'||($id['ro']??'')!=='on'||(int)($id['superuser']??1)!==0)
            throw new RuntimeException('Database identity/read-only check failed.');
        if ($this->query("SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='em62' AND c.relkind IN ('r','p','v','m','f') AND has_table_privilege(c.oid,'INSERT,UPDATE,DELETE,TRUNCATE')"))
            throw new RuntimeException('Viewer has write privileges.');
        $m=$this->query("SELECT device_id,panel_name,profil FROM em62.master_meter WHERE device_id='EM019'");
        if(count($m)!==1||$m[0]['panel_name']!=='CUBICAL'||$m[0]['profil']!=='cub')throw new RuntimeException('EM019 mapping changed.');
    }

    private function query(string $sql,array $params=[]):array
    {
        if(microtime(true)>$this->deadline)throw new RuntimeException('Cubical time budget exceeded.');
        $this->pdo->beginTransaction();
        try{
            $this->pdo->exec('SET TRANSACTION READ ONLY');
            $s=$this->pdo->prepare($sql);$s->execute($params);$r=$s->fetchAll();$this->pdo->commit();return $r;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public static function stamp(string $s):DateTimeImmutable
    {
        $t=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$s,new DateTimeZone(self::TZ));
        if(!$t||$t->format('Y-m-d H:i:s')!==$s)throw new RuntimeException('Invalid WIB timestamp.');
        return $t;
    }
    private static function num(mixed $v):?float
    {
        if(!is_numeric($v))return null;
        $v=(float)$v;return is_finite($v)&&$v>=0?$v:null;
    }
    private static function fmt(int $ts):string
    { return (new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone(self::TZ))->format('Y-m-d H:i:s'); }

    private function archive():array
    {
        $h=fopen($this->historyPath,'rb');if(!$h)throw new RuntimeException('CUBICAL history unavailable.');
        $out=[];
        try{
            if(fgetcsv($h,0,',','"','')!==['hour_start_wib','stand_start_raw','stand_end_raw'])throw new RuntimeException('CUBICAL history header invalid.');
            while(($r=fgetcsv($h,0,',','"',''))!==false){
                if(count($r)!==3)throw new RuntimeException('CUBICAL history row invalid.');
                $ts=self::stamp($r[0])->getTimestamp();$a=self::num($r[1]);$b=self::num($r[2]);
                if($ts%3600!==0||$a===null||$a<=0||$b===null||$b<$a||isset($out[$ts]))throw new RuntimeException('CUBICAL history invalid.');
                $out[$ts]=[$a,$b];
            }
        }finally{fclose($h);}
        return $out;
    }

    private function rows(DateTimeImmutable $a,DateTimeImmutable $b):array
    {
        return $this->query(<<<'SQL'
SELECT to_char(d.waktu,'YYYY-MM-DD HH24:MI:SS') AS stamp,d.cubical_raw,
       d.status_energy,d.sumber_energy
FROM em62.datalog_energy d
WHERE d.device_id='EM019' AND d.profil='cub' AND d.panel_name='CUBICAL'
  AND d.waktu>=CAST(:a AS timestamptz) AND d.waktu<=CAST(:b AS timestamptz)
  AND date_trunc('minute',d.waktu)=d.waktu
ORDER BY d.waktu
SQL,['a'=>$a->format('Y-m-d H:i:s P'),'b'=>$b->format('Y-m-d H:i:s P')]);
    }

    // Only retry a PostgreSQL statement timeout, with a smaller bounded interval.
    private function boundedRows(DateTimeImmutable $a,DateTimeImmutable $b):array
    {
        try{return $this->rows($a,$b);}
        catch(PDOException $e){
            if((string)$e->getCode()!=='57014'||stripos($e->getMessage(),'statement timeout')===false)throw $e;
            $mid=$a->setTimestamp(intdiv(intdiv($a->getTimestamp()+$b->getTimestamp(),2),3600)*3600);
            if($mid<=$a||$mid>=$b)throw $e;
            $left=$this->boundedRows($a,$mid);$right=$this->boundedRows($mid,$b);
            // Both bounded reads are inclusive. Keep the shared endpoint from one side only.
            $key=$mid->format('Y-m-d H:i:s');
            return array_merge($left,array_values(array_filter($right,fn($r)=>$r['stamp']!==$key)));
        }
    }

    // No tariff guess. Effective date and WIB peak hours come from master_tarif.
    private static function rate(int $ts,array $tariffs):?array
    {
        $dt=self::fmt($ts);$date=substr($dt,0,10);$clock=substr($dt,11);$t=null;$dupe=false;
        foreach($tariffs as $r){
            if($r['berlaku']>$date)continue;
            if($t===null||$r['berlaku']>$t['berlaku']){$t=$r;$dupe=false;}
            elseif($r['berlaku']===$t['berlaku'])$dupe=true;
        }
        if(!$t||$dupe)return null;
        $a=$t['mulai'];$b=$t['akhir'];$l=self::num($t['lwbp']);$w=self::num($t['wbp']);
        $aligned='/^(?:[01][0-9]|2[0-3]):[0-5]0:00$/D';
        if(!is_string($a)||!is_string($b)||!preg_match($aligned,$a)||!preg_match($aligned,$b)||$a===$b||$l===null||$w===null)return null;
        $peak=$a<$b?($clock>=$a&&$clock<$b):($clock>=$a||$clock<$b);
        return ['band'=>$peak?'wbp':'lwbp','rate'=>$peak?$w:$l];
    }

    /**
     * Pure calculation for an aligned day/slice. DB blocks require 11 minute boundaries,
     * real CONNECT/AKTUAL endpoints, no duplicates, no gaps and no negative/reset step.
     * One CSV hour replaces (never adds to) partial DB coverage only when consistent.
     */
    public static function calculate(DateTimeImmutable $a,DateTimeImmutable $b,array $rows,array $archive,array $tariffs):array
    {
        $start=$a->getTimestamp();$end=$b->getTimestamp();$samples=[];
        foreach($rows as $r){
            $ts=self::stamp($r['stamp'])->getTimestamp();
            if($ts<$start||$ts>$end||$ts%60!==0)continue;
            if(array_key_exists($ts,$samples)){$samples[$ts]=null;continue;}
            $v=self::num($r['cubical_raw']??null);
            $actual=($r['status_energy']??'')==='CONNECT'&&($r['sumber_energy']??'')==='AKTUAL';
            if($v===null||$v<=0||!in_array($r['sumber_energy']??'',['AKTUAL','SALINAN'],true)){
                $samples[$ts]=null;continue;
            }
            $samples[$ts]=['v'=>$v,'actual'=>$actual];
        }
        // Reconcile actual stand anchors with reviewed CSV endpoints. Never
        // allocate missing usage after a conflict or a measured counter reset.
        $anchors=[];$balanceOk=true;
        foreach($samples as $ts=>$sample)if($sample&&$sample['actual'])$anchors[$ts]=$sample['v'];
        for($hour=$start;$hour+3600<=$end;$hour+=3600){
            $old=$archive[$hour]??null;if($old===null)continue;
            foreach([$hour=>$old[0],$hour+3600=>$old[1]] as $ts=>$v){
                if(isset($anchors[$ts])&&abs($anchors[$ts]-$v)>0.00001)$balanceOk=false;
                else $anchors[$ts]=$v;
            }
            for($ts=$hour+60;$ts<$hour+3600;$ts+=60)
                if(isset($anchors[$ts])&&($anchors[$ts]<$old[0]||$anchors[$ts]>$old[1]))$balanceOk=false;
        }
        ksort($anchors,SORT_NUMERIC);
        $prev=null;
        foreach($anchors as $v){if($prev!==null&&$v<$prev)$balanceOk=false;$prev=$v;}
        $firstAnchor=$anchors?[array_key_first($anchors),reset($anchors)]:null;
        $lastAnchor=$anchors?[array_key_last($anchors),end($anchors)]:null;
        $out=['balance_ok'=>$balanceOk,'first_anchor'=>$firstAnchor,'last_anchor'=>$lastAnchor,
            'start_raw'=>$anchors[$start]??null,'end_raw'=>$anchors[$end]??null,
            'kwh'=>0.0,'rp'=>0.0,'covered'=>0,'rated'=>0,'db_blocks'=>0,'csv_hours'=>0,
            'lwbp_kwh'=>0.0,'wbp_kwh'=>0.0,'lwbp_rp'=>0.0,'wbp_rp'=>0.0,'lwbp_minutes'=>0,'wbp_minutes'=>0,
            'last_kw'=>null,'last_raw'=>null,'last_stamp'=>null];
        $append=function(float $delta,int $minutes,?array $rate,bool $csv)use(&$out){
            $kwh=$delta*self::SCALE;
            $out['kwh']+=$kwh;$out['covered']+=$minutes;
            if($csv)$out['csv_hours']++;else $out['db_blocks']++;
            if($rate!==null){
                $band=$rate['band'];$rp=$kwh*$rate['rate'];
                $out['rated']+=$minutes;$out['rp']+=$rp;$out[$band.'_kwh']+=$kwh;
                $out[$band.'_rp']+=$rp;$out[$band.'_minutes']+=$minutes;
            }
        };
        for($hour=$start;$hour<$end;$hour+=3600){
            $finish=min($hour+3600,$end);$blocks=[];
            for($t=$hour;$t+600<=$finish;$t+=600){
                $s=$samples[$t]??null;$e=$samples[$t+600]??null;
                if(!$s||!$e||!$s['actual']||!$e['actual'])continue;
                $prev=$s['v'];$ok=true;
                for($i=$t+60;$i<=$t+600;$i+=60){
                    $v=$samples[$i]['v']??null;
                    if($v===null||$v<$prev){$ok=false;break;}
                    $prev=$v;
                }
                if($ok){
                    $blocks[$t]=$e['v']-$s['v'];
                    if($t+600===$end)$out['last_kw']=$blocks[$t]*self::SCALE*6;
                }
            }
            $old=$archive[$hour]??null;$use=false;$hourRate=self::rate($hour,$tariffs);
            if($old!==null&&$finish===$hour+3600&&count($blocks)<6){
                // An hourly candidate cannot be divided across two tariff bands.
                $same=true;
                for($t=$hour+600;$t<$finish;$t+=600)if(self::rate($t,$tariffs)!==$hourRate)$same=false;
                $use=$same;
                for($t=$hour;$use&&$t<=$finish;$t+=60){
                    if(!array_key_exists($t,$samples))continue;
                    $v=$samples[$t];
                    if(!$v){$use=false;break;}
                    if($v['actual']&&($v['v']<$old[0]||$v['v']>$old[1]||($t===$hour&&$v['v']!=$old[0])||($t===$finish&&$v['v']!=$old[1])))$use=false;
                }
            }
            if($use)$append($old[1]-$old[0],60,$hourRate,true);
            else foreach($blocks as $t=>$delta)$append($delta,10,self::rate($t,$tariffs),false);
        }
        $last=$samples[$end]??null;
        if($last&&$last['actual']){$out['last_raw']=$last['v'];$out['last_stamp']=self::fmt($end);}
        return $out;
    }

    /**
     * Current accrued estimate, no projection beyond cutoff.
     * Measured/reconciled DB and CSV amounts stay intact. A remaining measured
     * cumulative delta may be allocated with Nov-2026 official WBP share only
     * when month boundaries agree, no reset/conflict, and tariff is uniform.
     */
    public static function billing(array $tot,int $expected,DateTimeImmutable $a,DateTimeImmutable $b,array $tariffs):array
    {
        $out=['mode'=>'UNAVAILABLE','kwh'=>null,'lwbp_kwh'=>null,'wbp_kwh'=>null,'lwbp_rp'=>null,'wbp_rp'=>null,
            'gap_estimated_kwh'=>null,'energy_rp'=>null,'pbjt_rate'=>self::PBJT,'pbjt_rp'=>null,
            'kvarh_verified'=>false,'kvarh_assumed_rp'=>0,'meterai_rp'=>self::METERAI_RP,'payment_rp'=>null];
        if($expected<=0||$tot['covered']<=0||$tot['rated']!==$tot['covered'])return $out;
        $l=(float)$tot['lwbp_kwh'];$w=(float)$tot['wbp_kwh'];$lr=(float)$tot['lwbp_rp'];$wr=(float)$tot['wbp_rp'];
        $gap=0.0;$mode=$tot['covered']===$expected?'FULL':'COVERED_ONLY';
        if($mode==='COVERED_ONLY'&&($tot['balance_ok']??false)&&($tot['start_raw']??null)!==null&&($tot['end_raw']??null)!==null){
            $balance=($tot['end_raw']-$tot['start_raw'])*self::SCALE;
            $remaining=$balance-$tot['kwh'];
            if($remaining>=-0.00001){
                // Missing energy split is only estimated when each band used
                // one consistent valid rate over the selected month-to-date.
                $rates=[];$valid=true;
                for($day=$a;$day<$b;$day=$day->modify('+1 day')){
                    for($i=0;$i<144;$i++){
                        $r=self::rate($day->getTimestamp()+600*$i,$tariffs);
                        if($r===null){$valid=false;break;}
                        $band=$r['band'];$value=$r['rate'];
                        if(isset($rates[$band])&&$rates[$band]!==$value){$valid=false;break;}
                        $rates[$band]=$value;
                    }
                    if(!$valid)break;
                }
                if($valid&&isset($rates['lwbp'],$rates['wbp'])){
                    $gap=max(0.0,$remaining);$gw=$gap*self::WBP_FALLBACK_SHARE;$gl=$gap-$gw;
                    $l+=$gl;$w+=$gw;$lr+=$gl*$rates['lwbp'];$wr+=$gw*$rates['wbp'];
                    $mode='STAND_ESTIMATE';
                }
            }
        }
        $energy=(int)round($lr+$wr);
        $tax=(int)round($energy*self::PBJT);
        return array_replace($out,['mode'=>$mode,'kwh'=>$l+$w,'lwbp_kwh'=>$l,'wbp_kwh'=>$w,
            'lwbp_rp'=>$lr,'wbp_rp'=>$wr,'gap_estimated_kwh'=>$gap,'energy_rp'=>$energy,
            'pbjt_rp'=>$tax,'payment_rp'=>$energy+$tax+self::METERAI_RP]);
    }

    public function read(string $month,?callable $cacheDay=null):array
    {
        if(!preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D',$month))throw new RuntimeException('Invalid month.');
        $now=self::stamp($this->query("SELECT to_char(date_bin(interval '10 minutes',statement_timestamp(),timestamptz '2000-01-01 00:00:00+07'),'YYYY-MM-DD HH24:MI:SS') cutoff")[0]['cutoff']);
        $a=self::stamp($month.'-01 00:00:00');$b=max($a,min($a->modify('+1 month'),$now));
        $expected=(int)(($b->getTimestamp()-$a->getTimestamp())/60);
        $tariffs=$this->query("SELECT berlaku,lwbp,wbp,mulai,akhir FROM em62.master_tarif ORDER BY berlaku");
        $archive=$this->archive();
        $first=$a;
        if($expected>0){
            try{
                $firstDay=$this->query("SELECT to_char(min(waktu),'YYYY-MM-DD') first_day FROM em62.datalog_energy WHERE device_id='EM019' AND waktu>=CAST(:a AS timestamptz) AND waktu<=CAST(:b AS timestamptz)",['a'=>$a->format('Y-m-d H:i:s P'),'b'=>$b->format('Y-m-d H:i:s P')])[0]['first_day'];
                $first=$firstDay===null?$b:max($a,self::stamp($firstDay.' 00:00:00'));
            }catch(PDOException $e){
                if((string)$e->getCode()!=='57014'||stripos($e->getMessage(),'statement timeout')===false)throw $e;
            }
        }
        $tot=self::calculate($a,$a,[],[],$tariffs);
        $fields=['kwh','rp','covered','rated','db_blocks','csv_hours','lwbp_kwh','wbp_kwh','lwbp_rp','wbp_rp','lwbp_minutes','wbp_minutes'];
        $tag=hash('sha256',json_encode($tariffs,JSON_THROW_ON_ERROR).'|'.hash_file('sha256',$this->historyPath));
        $previousAnchor=null;
        for($t=$a;$t<$b;$t=$u){
            $u=min($t->modify('+1 day'),$b);
            // Query previous day too when it touches the first day boundary.
            $work=fn()=>self::calculate($t,$u,$u<$first?[]:$this->boundedRows($t,$u),$archive,$tariffs);
            $key='bms_cubical_v53_day_'.hash('sha256',$t->format('Y-m-d').'|'.$tag);
            $closed=$u==$t->modify('+1 day')&&$u<=$now->setTime(0,0);
            $d=$cacheDay&&$closed?$cacheDay($key,$work):$work();
            foreach($fields as $k)$tot[$k]+=$d[$k];
            if(!$d['balance_ok'])$tot['balance_ok']=false;
            if($previousAnchor&&$d['first_anchor']){
                if($previousAnchor[1]>$d['first_anchor'][1]||
                    ($previousAnchor[0]===$d['first_anchor'][0]&&$previousAnchor[1]!=$d['first_anchor'][1]))$tot['balance_ok']=false;
            }
            if($d['last_anchor'])$previousAnchor=$d['last_anchor'];
            if($t==$a)$tot['start_raw']=$d['start_raw'];
            if($u==$b)$tot['end_raw']=$d['end_raw'];
            if($u==$b)foreach(['last_kw','last_raw','last_stamp'] as $k)$tot[$k]=$d[$k];
        }
        return ['device_id'=>'EM019','panel_name'=>'CUBICAL','month'=>$month,'cutoff_wib'=>$b->format('Y-m-d H:i:s'),
            'source'=>'BMS_ENERGY / em62.datalog_energy + reviewed hourly CSV','scale_verified'=>false,'raw_to_kwh_assumption'=>self::SCALE,
            'status'=>$tot['covered']===0?'NO_DATA':($tot['covered']<$expected?'PARTIAL':'ESTIMATE'),
            'expected_minutes'=>$expected,'covered_minutes'=>$tot['covered'],'rated_minutes'=>$tot['rated'],
            'coverage_pct'=>$expected>0?round(100*$tot['covered']/$expected,2):null,
            'db_blocks'=>$tot['db_blocks'],'csv_hours'=>$tot['csv_hours'],
            'month_kwh'=>$tot['covered']>0?$tot['kwh']:null,
            'month_rp'=>$tot['covered']>0&&$tot['rated']===$tot['covered']?$tot['rp']:null,
            'lwbp_kwh'=>$tot['lwbp_minutes']>0?$tot['lwbp_kwh']:null,'wbp_kwh'=>$tot['wbp_minutes']>0?$tot['wbp_kwh']:null,
            'lwbp_rp'=>$tot['lwbp_minutes']>0?$tot['lwbp_rp']:null,'wbp_rp'=>$tot['wbp_minutes']>0?$tot['wbp_rp']:null,
            'last_raw'=>$tot['last_raw'],'last_kw'=>$tot['last_kw'],'last_stamp'=>$tot['last_stamp'],
            'billing'=>self::billing($tot,$expected,$a,$b,$tariffs)];
    }
}
