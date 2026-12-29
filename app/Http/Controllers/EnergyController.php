<?php

namespace App\Http\Controllers;

use App\Services\EnergyOverview;
use App\Services\EnergyDetail;
use App\Services\CubicalEnergy;
use App\Support\BmsPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EnergyController extends Controller
{
    private const TARIF_PLN_KWH = 1444.70; // Tarif industri I-3/TM rata-rata (Rp/kWh)

    private const BULAN_ID = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private function user(Request $req): array
    {
        $u = $req->session()->get('bms_user');
        if (!is_array($u) || empty($u['username']) || empty($u['authenticated'])) {
            return ['authenticated' => false, 'username' => 'guest', 'role' => 'guest', 'permissions' => []];
        }
        $u['role'] = BmsPermissions::normalizeRole($u['role']);
        $u['permissions'] = $u['permissions'] ?? BmsPermissions::resolve($u['role'], null);
        return $u;
    }

    private function authorizeEnergy(Request $req)
    {
        $u = $this->user($req);
        if (empty($u['authenticated'])) {
            return response()->json(['error' => 'Unauthorized: silakan login terlebih dahulu.'], 401);
        }
        if ($u['role'] === 'it_eng') return null;
        $perms = $u['permissions'] ?? [];
        if (in_array('overview', $perms, true) || in_array('water_view', $perms, true) || in_array('reports', $perms, true)) {
            return null;
        }
        return response()->json(['error' => 'Akses ditolak: akun Anda tidak memiliki hak akses Energy & PLTS.'], 403);
    }

    /** Independent overview API: existing Energy dashboard and exports are unchanged. */
    public function overview(Request $req)
    {
        $u = $this->user($req);
        if (empty($u['authenticated'])) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }
        if ($u['role'] !== 'it_eng' && !in_array('overview', $u['permissions'] ?? [], true)) {
            return response()->json(['error' => 'Akses Overview ditolak.'], 403);
        }
        try {
            $source = EnergyOverview::fromFile(storage_path('app/private/energy-overview.json'));
            // Explicit filesystem cache: never write a cache record into a database.
            $cache = Cache::store('file');
            $snapshot = $cache->remember('bms_energy_overview_datalog10_v31', 15, fn() => $source->readSnapshot());
            // Month query is independent: a cost timeout must not erase valid kW.
            $snapshot['month_cost'] = $cache->remember('bms_energy_overview_monthly_v41', 300, function () use ($source) {
                try { return $source->readMonthCost(storage_path('app/private/energy-hourly-history-v4.csv')); }
                catch (\Throwable $e) { return ['status'=>'UNAVAILABLE', 'estimated_pln_rp'=>null, 'estimated_plts_saving_rp'=>null]; }
            });
            return response()->json($snapshot)
                ->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            // Do not expose remote DSN, role, exception details or credentials to clients.
            return response()->json(['error' => 'BMS_ENERGY unavailable', 'source_connected' => false], 503)
                ->header('Cache-Control', 'no-store');
        }
    }

    private function detailMonth(Request $req): string
    {
        $month=$req->query('month');
        if ($month===null || $month==='') return Carbon::now('Asia/Jakarta')->format('Y-m');
        if (!is_string($month) || !preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/',$month)) abort(422,'Invalid month');
        return $month;
    }

    private function detailData(string $month): array
    {
        $cache=Cache::store('file');
        // First request may warm bounded history slices; subsequent reads reuse closed days.
        set_time_limit(PHP_SAPI==='cli'?220:145);
        return $cache->remember('bms_energy_detail_v57_'.$month,300,
            fn()=> (new EnergyDetail(storage_path('app/private')))->read($month,
                fn($key,$load)=>$cache->remember($key,1800,$load),null,null,PHP_SAPI==='cli'?180:110));
    }

    public function dashboard(Request $req)
    {
        if ($deny=$this->authorizeEnergy($req)) return $deny;
        $month=$this->detailMonth($req);
        try {
            $data=$this->detailData($month);
            unset($data['daily_by_meter']);
            return response()->json($data)->header('Cache-Control','no-store');
        } catch (\Throwable $e) {
            return response()->json(['error'=>'BMS_ENERGY detail unavailable','source_connected'=>false],503)->header('Cache-Control','no-store');
        }
    }

    /** Independent EM019 estimate; a failure cannot affect existing 62-meter totals. */
    public function cubical(Request $req)
    {
        if ($deny=$this->authorizeEnergy($req)) return $deny;
        $month=$this->detailMonth($req);
        try {
            set_time_limit(125);
            $cache=Cache::store('file');
            $data=$cache->remember('bms_cubical_table_v53_'.$month,120,
                fn()=> (new CubicalEnergy(storage_path('app/private')))->read($month,
                    fn($key,$load)=>$cache->remember($key,1800,$load)));
            return response()->json($data)->header('Cache-Control','no-store');
        } catch (\Throwable $e) {
            return response()->json(['error'=>'CUBICAL datalog unavailable','source_connected'=>false],503)
                ->header('Cache-Control','no-store');
        }
    }

    public function export(Request $req)
    {
        if ($deny=$this->authorizeEnergy($req)) return $deny;
        $month=$this->detailMonth($req);
        try { $data=$this->detailData($month); }
        catch (\Throwable $e) { return response()->json(['error'=>'BMS_ENERGY detail unavailable'],503); }
        $meters=array_column($data['meters'],null,'em_code');
        return response()->streamDownload(function()use($data,$meters){
            $f=fopen('php://output','wb');
            fwrite($f,"\xEF\xBB\xBF");
            fputcsv($f,['Tanggal_WIB','EM','Panel','Grup','Kandidat_kWh','Menit_tercakup','Blok_DB_10menit','Jam_CSV','Jam_CSV_tanpa_pembanding_DB','Estimasi_Rp','Cutoff_WIB'],',','"','');
            foreach($data['daily_by_meter'] as $id=>$rows)foreach($rows as $r)
                fputcsv($f,[$r['date'],$id,$meters[$id]['id'],$meters[$id]['em_group_name'],$r['kwh'],$r['covered_minutes'],$r['db_blocks'],$r['csv_hours'],$r['unverified_csv_hours'],$r['rp'],$data['cutoff_wib']],',','"','');
            fclose($f);
        },'Oneject_Energy_DB_CSV_'.$month.'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}
