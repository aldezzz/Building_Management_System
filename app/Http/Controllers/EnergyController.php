<?php

namespace App\Http\Controllers;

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

    private function parseMonth(?string $month): Carbon
    {
        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            return Carbon::createFromFormat('Y-m-d', $month . '-01', 'Asia/Jakarta')->startOfDay();
        }
        return Carbon::now('Asia/Jakarta')->startOfMonth();
    }

    public function dashboard(Request $req)
    {
        if ($deny = $this->authorizeEnergy($req)) return $deny;

        $start = $this->parseMonth($req->query('month'));
        $end = $start->copy()->endOfMonth();
        $monthKey = $start->format('Y-m');

        $payload = Cache::remember("bms_energy_v2_{$monthKey}", 60, function () use ($start, $end, $monthKey) {
            $meters = DB::table('energy_meters')->orderBy('em_group')->orderBy('em_code')->get();
            $rows = DB::table('energy_daily_logs')
                ->whereBetween('log_date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('log_date')->get();

            $byMeter = [];
            $daily = [];
            $latestDate = null;
            foreach ($rows as $r) {
                $d = substr((string) $r->log_date, 0, 10);
                if (!$latestDate || $d > $latestDate) $latestDate = $d;
                $u = round((float) $r->usage_kwh, 1);
                $byMeter[$r->meter_id] = [
                    'month_kwh' => round(($byMeter[$r->meter_id]['month_kwh'] ?? 0.0) + $u, 1),
                    'peak_kw'   => max($byMeter[$r->meter_id]['peak_kw'] ?? 0.0, round((float) $r->peak_kw, 1)),
                    'days'      => ($byMeter[$r->meter_id]['days'] ?? 0) + 1,
                    'latest_day_kwh' => $u,
                ];
                $daily[$d] = $daily[$d] ?? ['date' => $d, 'grid_kwh' => 0.0, 'plts_kwh' => 0.0, 'hvac_kwh' => 0.0, 'prod_kwh' => 0.0];
                if (in_array($r->meter_id, ['LVMDP1', 'LVMDP2'], true)) {
                    $daily[$d]['grid_kwh'] = round($daily[$d]['grid_kwh'] + $u, 1);
                } elseif ($r->meter_id === 'PLTS') {
                    $daily[$d]['plts_kwh'] = round($daily[$d]['plts_kwh'] + $u, 1);
                } elseif (str_starts_with($r->meter_id, 'HVAC')) {
                    $daily[$d]['hvac_kwh'] = round($daily[$d]['hvac_kwh'] + $u, 1);
                } elseif (in_array($r->meter_id, ['INJECTION1', 'INJECTION2', 'COMPRESSOR1', 'EBEAM', 'ETO', 'BB_1'], true)) {
                    $daily[$d]['prod_kwh'] = round($daily[$d]['prod_kwh'] + $u, 1);
                }
            }

            $gridTotal = round(($byMeter['LVMDP1']['month_kwh'] ?? 0) + ($byMeter['LVMDP2']['month_kwh'] ?? 0), 1);
            $pltsTotal = round($byMeter['PLTS']['month_kwh'] ?? 0, 1);
            $totalPlant = round($gridTotal + $pltsTotal, 1);
            $solarPct = $totalPlant > 0 ? round(($pltsTotal / $totalPlant) * 100, 1) : 0.0;
            $estPlnCost = round($gridTotal * self::TARIF_PLN_KWH);
            $estPltsSaving = round($pltsTotal * self::TARIF_PLN_KWH);
            $peakDemand = round(max(
                ($byMeter['LVMDP1']['peak_kw'] ?? 0) + ($byMeter['LVMDP2']['peak_kw'] ?? 0),
                $byMeter['CUBICAL']['peak_kw'] ?? 0
            ), 1);

            $meterList = $meters->map(function ($m) use ($byMeter) {
                $bm = $byMeter[$m->id] ?? ['month_kwh' => 0, 'peak_kw' => 0, 'days' => 0, 'latest_day_kwh' => 0];
                $op = strtoupper((string) ($m->op_status ?? 'O'));
                return [
                    'id' => $m->id,
                    'em_code' => $m->em_code ?? '--',
                    'em_group' => (int) ($m->em_group ?? 8),
                    'em_group_name' => $m->em_group_name ?? 'Utilitas',
                    'unit_id' => $m->unit_id !== null ? (int) $m->unit_id : null,
                    'op_status' => $op,
                    'name' => $m->name,
                    'category' => $m->category,
                    'last_reading_kwh' => round((float) $m->last_reading_kwh, 1),
                    'last_hourly_kw' => round((float) $m->last_hourly_kw, 1),
                    'current_r' => $m->current_r !== null ? round((float) $m->current_r, 1) : null,
                    'current_s' => $m->current_s !== null ? round((float) $m->current_s, 1) : null,
                    'current_t' => $m->current_t !== null ? round((float) $m->current_t, 1) : null,
                    'last_recorded_at' => $m->last_recorded_at ? Carbon::parse($m->last_recorded_at)->timezone('Asia/Jakarta')->format('d M Y H:i') : 'Menunggu BMS_ENERGY',
                    'month_kwh' => $bm['month_kwh'],
                    'latest_day_kwh' => $bm['latest_day_kwh'],
                    'peak_kw' => $bm['peak_kw'],
                    'active' => $op === 'O' && (float) $m->last_hourly_kw > 0,
                ];
            })->values();

            // Ringkasan 8 grup EM 1–EM 8 (persis dokumen PG62 + MA62)
            $emGroups = [];
            for ($g = 1; $g <= 8; $g++) {
                $gm = $meterList->where('em_group', $g);
                if ($gm->isEmpty()) continue;
                $emGroups[] = [
                    'group' => $g,
                    'code' => "EM {$g}",
                    'name' => $gm->first()['em_group_name'],
                    'total' => $gm->count(),
                    'operational' => $gm->where('op_status', 'O')->count(),
                    'maintenance' => $gm->where('op_status', 'M')->count(),
                    'month_kwh' => round($gm->sum('month_kwh'), 1),
                ];
            }

            $topConsumers = $meterList
                ->filter(fn($m) => $m['em_group'] !== 1 && $m['month_kwh'] > 0)
                ->sortByDesc('month_kwh')
                ->values();

            return [
                'month' => $monthKey,
                'month_label' => self::BULAN_ID[$start->month] . ' ' . $start->year,
                'latest_date' => $latestDate,
                'total_meters' => $meterList->count(),
                'operational_count' => $meterList->where('op_status', 'O')->count(),
                'maintenance_count' => $meterList->where('op_status', 'M')->count(),
                'em_groups' => $emGroups,
                'summary' => [
                    'grid_kwh' => $gridTotal,
                    'plts_kwh' => $pltsTotal,
                    'total_plant_kwh' => $totalPlant,
                    'solar_pct' => $solarPct,
                    'peak_kw' => $peakDemand,
                    'est_pln_cost_rp' => $estPlnCost,
                    'est_plts_saving_rp' => $estPltsSaving,
                    'tarif_kwh' => self::TARIF_PLN_KWH,
                    'days_logged' => count($daily),
                ],
                'daily' => array_values($daily),
                'meters' => $meterList,
                'top_consumers' => $topConsumers,
            ];
        });

        return response()->json($payload);
    }

    public function export(Request $req)
    {
        if ($deny = $this->authorizeEnergy($req)) return $deny;
        $start = $this->parseMonth($req->query('month'));
        $end = $start->copy()->endOfMonth();
        $rows = DB::table('energy_daily_logs as l')
            ->leftJoin('energy_meters as m', 'm.id', '=', 'l.meter_id')
            ->select('l.*', 'm.name as meter_name', 'm.category')
            ->whereBetween('l.log_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('l.log_date')->orderBy('l.meter_id')->get();

        $lines = ['sep=,', 'Tanggal,Panel_ID,Nama_Panel,Kategori,Start_kWh,End_kWh,Pemakaian_kWh,Peak_kW,Jam_Tercatat'];
        foreach ($rows as $r) {
            $lines[] = implode(',', [
                substr((string) $r->log_date, 0, 10),
                '"' . $r->meter_id . '"',
                '"' . str_replace('"', '""', (string) $r->meter_name) . '"',
                $r->category,
                $r->start_kwh, $r->end_kwh, $r->usage_kwh, $r->peak_kw, $r->hours_logged,
            ]);
        }
        $fname = 'Oneject_Energy_kWh_' . $start->format('Y-m') . '.csv';
        return response("\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fname}\"",
        ]);
    }
}
