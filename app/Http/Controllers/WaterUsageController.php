<?php

namespace App\Http\Controllers;

use App\Support\BmsPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Water Usage module (migrasi penuh dari AppSheet "Daily Water Usage Monitoring").
 *
 * Rumus sesuai Water_Usage_Rekap.xlsx:
 *  - Auto-Decimal   = MTR-01/02/03/05/06 (2 desimal), MTR-04 Kawasan (3 desimal), MTR-07 OJI (0 desimal)
 *  - Pemakaian      = Angka_Meteran - Angka_Sebelumnya
 *  - Status         = < 0 -> "CEK: Angka Turun" ; > batas harian -> "CEK: Lonjakan Tinggi" ; else "OK"
 *  - Total Inlet    = MTR-04 (Kawasan) + MTR-07 (OJI)
 *  - Reject WTRO    = MTR-01 x 0.70
 *  - Unmonitored    = MTR-04 - (MTR-01 + MTR-02 + MTR-03 + MTR-05 + MTR-06 + Reject WTRO)
 *  - Tagihan KITIC  = MTR-04, periode tgl 21 bln-2 s/d tgl 20 bln-1 (Tagihan bulan berjalan)
 */
class WaterUsageController extends Controller
{
    private const REJECT_FACTOR = 0.70;
    private const TARIF_AIR_BERSIH = 14725;
    private const TARIF_AIR_LIMBAH = 11160;
    private const ABONEMEN = 3000000;

    private const METER_DECIMALS = [
        'MTR-01' => 2, // WTRO        (e.g. 1519.39)
        'MTR-02' => 2, // Boiler      (e.g. 1116.76)
        'MTR-03' => 2, // WTP         (e.g. 8199.84)
        'MTR-04' => 3, // Kawasan     (e.g. 84970.320)
        'MTR-05' => 2, // Project     (e.g. 1765.76)
        'MTR-06' => 2, // Mess project(e.g. 661.56)
        'MTR-07' => 0, // OJI         (e.g. 24923)
    ];

    /** Data historis REKAP_Tahunan 2026 (Jan–Nov) dari Water_Usage_Rekap.xlsx */
    private const HISTORICAL_2026 = [
        1  => ['bulan' => 'Januari',   'kawasan' => 1150.06, 'oji' => 0.0,    'note' => 'Data tercatat 17 hari (Historis)'],
        2  => ['bulan' => 'Februari',  'kawasan' => 2067.28, 'oji' => 2112.0, 'note' => 'Data historis existing'],
        3  => ['bulan' => 'Maret',     'kawasan' => 1416.21, 'oji' => 1358.0, 'note' => 'Data tercatat 18 hari (Historis)'],
        4  => ['bulan' => 'April',     'kawasan' => 2048.22, 'oji' => 2103.0, 'note' => 'Data historis existing'],
        5  => ['bulan' => 'Mei',       'kawasan' => 1684.77, 'oji' => 1859.0, 'note' => 'Data historis existing'],
        6  => ['bulan' => 'Juni',      'kawasan' => 2321.99, 'oji' => 2220.0, 'note' => 'Data historis existing'],
        7  => ['bulan' => 'Juli',      'kawasan' => 3342.28, 'oji' => 3178.0, 'note' => 'Data historis existing'],
        8  => ['bulan' => 'Agustus',   'kawasan' => 2229.23, 'oji' => 2078.0, 'note' => 'Data historis existing'],
        9  => ['bulan' => 'September', 'kawasan' => 2322.09, 'oji' => 2169.0, 'note' => 'Data historis existing'],
        10 => ['bulan' => 'Oktober',   'kawasan' => 2312.56, 'oji' => 2144.0, 'note' => 'Data historis existing'],
        11 => ['bulan' => 'November',  'kawasan' => 2045.92, 'oji' => 1798.0, 'note' => 'Data historis existing (30 hari)'],
    ];

    private const BULAN_ID = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const BULAN_SHORT = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private function user(Request $req): array
    {
        $u = $req->session()->get('bms_user');
        if (!is_array($u) || empty($u['username']) || empty($u['authenticated'])) {
            return ['authenticated' => false, 'username' => 'guest', 'name' => 'Guest', 'role' => 'guest', 'permissions' => []];
        }
        $u['role'] = BmsPermissions::normalizeRole($u['role']);
        $u['permissions'] = $u['permissions'] ?? BmsPermissions::resolve($u['role'], null);
        return $u;
    }

    private function can(array $u, string $perm): bool
    {
        return !empty($u['authenticated']) && ($u['role'] === 'it_eng' || in_array($perm, $u['permissions'] ?? [], true));
    }

    private function deny(array $u, Request $req)
    {
        DB::table('bms_audit_logs')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'username' => $u['username'],
            'action' => 'ACCESS_DENIED',
            'detail' => "Water module {$req->method()} {$req->path()} from {$req->ip()}",
        ]);
        return response()->json(['error' => 'Akses ditolak: akun Anda tidak memiliki hak akses untuk fitur ini.'], 403);
    }

    private function decimalsFor(string $meterId): int
    {
        return self::METER_DECIMALS[$meterId] ?? 2;
    }

    /**
     * Auto-decimal correction seperti formula AppSheet:
     * Jika teknisi lupa mengetik titik/koma desimal (misal ketik 152145 padahal stand lalu 1519.39),
     * sistem otomatis membagi 10^decimals (atau 10^2 untuk MTR-04 jika hanya ketik 2 digit desimal).
     */
    private function normalizeReading(string $rawInput, float $prev, int $decimals): array
    {
        $clean = trim(str_replace(' ', '', $rawInput));
        $hasSep = str_contains($clean, '.') || str_contains($clean, ',');
        $normalizedStr = str_replace(',', '.', $clean);
        if (!is_numeric($normalizedStr)) {
            return ['value' => null, 'auto_corrected' => false];
        }
        $val = (float) $normalizedStr;
        $corrected = false;

        if (!$hasSep && $decimals > 0 && $prev > 0) {
            $div = (float) (10 ** $decimals);
            if ($val >= $prev * ($div * 0.4)) {
                $val = round($val / $div, $decimals);
                $corrected = true;
            } elseif ($decimals === 3 && $val >= $prev * 40.0) {
                $val = round($val / 100.0, $decimals);
                $corrected = true;
            }
        }
        return ['value' => round($val, $decimals), 'auto_corrected' => $corrected];
    }

    private function latestReadingsMap(): array
    {
        $rows = DB::select("SELECT DISTINCT ON (meter_id) meter_id, reading_m3 FROM water_logs ORDER BY meter_id, log_date DESC, recorded_at DESC");
        $map = [];
        foreach ($rows as $r) $map[$r->meter_id] = (float) $r->reading_m3;
        return $map;
    }

    private function loggedByDateMap(string $fromDate, string $toDate): array
    {
        $rows = DB::table('water_logs')
            ->whereBetween('log_date', [$fromDate, $toDate])
            ->select('log_date', 'meter_id')
            ->distinct()
            ->get();
        $map = [];
        foreach ($rows as $r) {
            $d = substr((string) $r->log_date, 0, 10);
            $map[$d][] = $r->meter_id;
        }
        return $map;
    }

    private function latestReading(string $meterId, float $fallback, ?int $excludeId = null): float
    {
        $q = DB::table('water_logs')->where('meter_id', $meterId);
        if ($excludeId !== null) {
            $q->where('id', '!=', $excludeId);
        }
        $row = $q->orderByDesc('log_date')->orderByDesc('recorded_at')->first();
        return $row ? (float) $row->reading_m3 : $fallback;
    }

    private function validationStatus(float $usage, float $limit): string
    {
        if ($usage < 0) return 'CEK: Angka Turun';
        if ($usage > $limit) return 'CEK: Lonjakan Tinggi';
        return 'OK';
    }

    private function parseMonth(?string $month): Carbon
    {
        if ($month && preg_match('/^\d{4}-\d{2}$/', $month)) {
            return Carbon::createFromFormat('Y-m-d', $month . '-01', 'Asia/Jakarta')->startOfDay();
        }
        return Carbon::now('Asia/Jakarta')->startOfMonth();
    }

    private function calcBill(string $label, Carbon $from, Carbon $to, ?float $overrideM3 = null): array
    {
        $m3 = $overrideM3 !== null
            ? round($overrideM3, 3)
            : round((float) DB::table('water_logs')->where('meter_id', 'MTR-04')
                ->whereBetween('log_date', [$from->toDateString(), $to->toDateString()])
                ->sum('usage_m3'), 3);
        $airBersih = round($m3 * self::TARIF_AIR_BERSIH);
        $limbah = round($m3 * self::TARIF_AIR_LIMBAH);
        $ppn = round($limbah * 0.11);
        $pph = -round($limbah * 0.02);
        return [
            'label' => $label,
            'period_from' => $from->toDateString(),
            'period_to' => $to->toDateString(),
            'due_date' => $to->copy()->addMonthNoOverflow()->day(25)->toDateString(),
            'm3' => $m3,
            'air_bersih' => $airBersih,
            'abonemen' => self::ABONEMEN,
            'air_limbah' => $limbah,
            'ppn' => $ppn,
            'pph23' => $pph,
            'total' => $airBersih + self::ABONEMEN + $limbah + $ppn + $pph,
        ];
    }

    private function mapLog(object $l): array
    {
        $dec = $this->decimalsFor($l->meter_id);
        return [
            'id' => $l->id,
            'log_code' => $l->log_code,
            'recorded_at' => Carbon::parse($l->recorded_at)->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
            'log_date' => substr((string) $l->log_date, 0, 10),
            'shift' => $l->shift,
            'meter_id' => $l->meter_id,
            'meter_name' => $l->meter_name ?? null,
            'decimals' => $dec,
            'reading_m3' => round((float) $l->reading_m3, $dec),
            'prev_reading_m3' => round((float) $l->prev_reading_m3, $dec),
            'usage_m3' => round((float) $l->usage_m3, $dec),
            'validation_status' => $l->validation_status,
            'officer_username' => $l->officer_username,
            'officer_name' => $l->officer_name,
            'photo_url' => $l->photo_path ? '/' . ltrim($l->photo_path, '/') : null,
            'notes' => $l->notes,
        ];
    }

    public function dashboard(Request $req)
    {
        $u = $this->user($req);
        $canView = $this->can($u, 'water_view');
        $canInput = $this->can($u, 'water_input');
        if (!$canView && !$canInput) return $this->deny($u, $req);

        // Auto-pull from private Google Sheet (AppSheet) at most once every 2 minutes when configured
        try { $this->pullFromGoogleSheet(false); } catch (\Throwable) {}

        $start = $this->parseMonth($req->query('month'));
        $end = $start->copy()->endOfMonth();
        $today = Carbon::now('Asia/Jakarta')->toDateString();
        $meterFilter = $req->query('meter');
        $ver = (int) Cache::get('wu_ver', 1);

        if (!$canView) {
            $latestMap = $this->latestReadingsMap();
            $meters = DB::table('water_meters')->orderBy('id')->get()->map(function ($m) use ($latestMap) {
                $dec = $this->decimalsFor($m->id);
                return [
                    'id' => $m->id, 'name' => $m->name, 'serial_no' => $m->serial_no, 'brand' => $m->brand,
                    'meter_type' => $m->meter_type, 'decimals' => $dec, 'daily_limit_m3' => (float) $m->daily_limit_m3,
                    'area_note' => $m->area_note, 'is_active' => (bool) $m->is_active,
                    'last_reading_m3' => round($latestMap[$m->id] ?? (float) $m->initial_reading, $dec),
                ];
            });
            $logs = DB::table('water_logs as l')
                ->leftJoin('water_meters as m', 'm.id', '=', 'l.meter_id')
                ->select('l.*', 'm.name as meter_name')
                ->where('l.officer_username', $u['username'])
                ->where(function ($q) use ($today) {
                    $q->where('l.log_date', $today)
                      ->orWhereRaw("DATE(l.recorded_at AT TIME ZONE 'Asia/Jakarta') = ?", [$today]);
                })
                ->orderByDesc('l.recorded_at')->limit(50)->get()->map(fn($l) => $this->mapLog($l));

            $loggedMap = $this->loggedByDateMap(
                Carbon::now('Asia/Jakarta')->subDays(7)->toDateString(),
                Carbon::now('Asia/Jakarta')->addDay()->toDateString()
            );
            return response()->json(['scope' => 'today_own', 'today' => $today, 'meters' => $meters, 'logs' => $logs, 'logged_by_date' => $loggedMap]);
        }

        $cacheKey = "wu_dash_v{$ver}_{$start->format('Y-m')}_" . ($meterFilter ?: 'all');
        $payload = Cache::remember($cacheKey, 60, function () use ($start, $end, $today, $meterFilter) {
            $latestMap = $this->latestReadingsMap();
            $meters = DB::table('water_meters')->orderBy('id')->get()->map(function ($m) use ($latestMap) {
                $dec = $this->decimalsFor($m->id);
                return [
                    'id' => $m->id, 'name' => $m->name, 'serial_no' => $m->serial_no, 'brand' => $m->brand,
                    'meter_type' => $m->meter_type, 'decimals' => $dec, 'daily_limit_m3' => (float) $m->daily_limit_m3,
                    'area_note' => $m->area_note, 'is_active' => (bool) $m->is_active,
                    'last_reading_m3' => round($latestMap[$m->id] ?? (float) $m->initial_reading, $dec),
                ];
            });

            $logQ = DB::table('water_logs as l')
                ->leftJoin('water_meters as m', 'm.id', '=', 'l.meter_id')
                ->select('l.*', 'm.name as meter_name')
                ->whereBetween('l.log_date', [$start->toDateString(), $end->toDateString()]);
            if ($meterFilter && preg_match('/^MTR-\d{2}$/', $meterFilter)) {
                $logQ->where('l.meter_id', $meterFilter);
            }
            $logs = $logQ->orderByDesc('l.log_date')->orderByDesc('l.recorded_at')->limit(500)->get()->map(fn($l) => $this->mapLog($l));

            // 1 query for daily + monthly + flagged
            $dailyRows = DB::table('water_logs')
                ->whereBetween('log_date', [$start->toDateString(), $end->toDateString()])
                ->groupBy('log_date', 'meter_id')
                ->selectRaw("log_date, meter_id, SUM(usage_m3) as total, SUM(CASE WHEN validation_status != 'OK' THEN 1 ELSE 0 END) as bad")
                ->orderBy('log_date')->get();

            $monthly = [];
            $daily = [];
            $flagged = 0;
            foreach ($dailyRows as $r) {
                $d = substr((string) $r->log_date, 0, 10);
                $v = round((float) $r->total, 3);
                $monthly[$r->meter_id] = round(($monthly[$r->meter_id] ?? 0.0) + $v, 3);
                $daily[$d] = $daily[$d] ?? ['date' => $d];
                $daily[$d][$r->meter_id] = $v;
                $flagged += (int) $r->bad;
            }
            $g = fn(string $id) => $monthly[$id] ?? 0.0;
            $reject = round($g('MTR-01') * self::REJECT_FACTOR, 3);
            $totalInlet = round($g('MTR-04') + $g('MTR-07'), 3);
            $unmonitored = round($g('MTR-04') - ($g('MTR-01') + $g('MTR-02') + $g('MTR-03') + $g('MTR-05') + $g('MTR-06') + $reject), 3);

            foreach ($daily as $d => $row) {
                $kaw = $row['MTR-04'] ?? 0;
                $oji = $row['MTR-07'] ?? 0;
                $wtro = $row['MTR-01'] ?? 0;
                $rej = round($wtro * self::REJECT_FACTOR, 3);
                $sub = ($row['MTR-01'] ?? 0) + ($row['MTR-02'] ?? 0) + ($row['MTR-03'] ?? 0) + ($row['MTR-05'] ?? 0) + ($row['MTR-06'] ?? 0) + $rej;
                $daily[$d]['inlet'] = round($kaw + $oji, 3);
                $daily[$d]['reject_wtro'] = $rej;
                $daily[$d]['unmonitored'] = round(max(0, $kaw - $sub), 3);
            }

            // 1 query for yearly
            $year = (int) $start->year;
            $yrRows = DB::table('water_logs')
                ->whereYear('log_date', $year)
                ->whereIn('meter_id', ['MTR-04', 'MTR-07'])
                ->selectRaw('EXTRACT(MONTH FROM log_date)::int as m, meter_id, SUM(usage_m3) as total')
                ->groupByRaw('EXTRACT(MONTH FROM log_date)::int, meter_id')
                ->get();
            $yrDb = [];
            foreach ($yrRows as $r) $yrDb[(int) $r->m][$r->meter_id] = round((float) $r->total, 2);
            $yearly = [];
            for ($m = 1; $m <= 12; $m++) {
                $dbKaw = $yrDb[$m]['MTR-04'] ?? null;
                $dbOji = $yrDb[$m]['MTR-07'] ?? null;
                if ($year === 2026 && isset(self::HISTORICAL_2026[$m])) {
                    $h = self::HISTORICAL_2026[$m];
                    $yearly[] = ['month' => $m, 'bulan' => $h['bulan'], 'kawasan' => $h['kawasan'], 'oji' => $h['oji'], 'total' => round($h['kawasan'] + $h['oji'], 2), 'note' => $h['note']];
                } else {
                    $k = $dbKaw ?? 0.0; $o = $dbOji ?? 0.0;
                    $yearly[] = ['month' => $m, 'bulan' => self::BULAN_ID[$m], 'kawasan' => $k, 'oji' => $o, 'total' => round($k + $o, 2), 'note' => $k > 0 || $o > 0 ? 'Live Log Harian' : '-'];
                }
            }

            // 1 single query for all MTR-04 billing periods (eliminates 6 separate queries!)
            $baseBill = Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta');
            $winFrom = $baseBill->copy()->subMonthNoOverflow()->day(21)->toDateString();
            $winTo = $baseBill->copy()->addMonthsNoOverflow(6)->day(20)->toDateString();
            $m4Rows = DB::table('water_logs')->where('meter_id', 'MTR-04')
                ->whereBetween('log_date', [$winFrom, $winTo])
                ->select('log_date', 'usage_m3')->get();
            $sumRange = static function (string $f, string $t) use ($m4Rows): float {
                $s = 0.0;
                foreach ($m4Rows as $r) {
                    $d = substr((string) $r->log_date, 0, 10);
                    if ($d >= $f && $d <= $t) $s += (float) $r->usage_m3;
                }
                return round($s, 3);
            };

            $billingList = [];
            $billingList[] = $this->calcBill('Des-2026', Carbon::create(2026, 10, 21, 0, 0, 0, 'Asia/Jakarta'), Carbon::create(2026, 11, 20, 0, 0, 0, 'Asia/Jakarta'), 2362.0);
            for ($i = 0; $i < 6; $i++) {
                $ref = $baseBill->copy()->addMonthsNoOverflow($i);
                $billMonth = $ref->copy()->addMonthNoOverflow();
                $lbl = self::BULAN_SHORT[$billMonth->month] . '-' . $billMonth->year;
                $from = $ref->copy()->subMonthNoOverflow()->day(21);
                $to = $ref->copy()->day(20);
                $billingList[] = $this->calcBill($lbl, $from, $to, $sumRange($from->toDateString(), $to->toDateString()));
            }
            $nowWib = Carbon::now('Asia/Jakarta');
            $billOffset = ($start->isSameMonth($nowWib) && $nowWib->day >= 21) ? 2 : 1;
            $activeBillMonth = $start->copy()->addMonthsNoOverflow($billOffset);
            $activeBillLabel = self::BULAN_SHORT[$activeBillMonth->month] . '-' . $activeBillMonth->year;
            $activeBilling = collect($billingList)->firstWhere('label', $activeBillLabel)
                ?? $this->calcBill($activeBillLabel, $start->copy()->subMonthNoOverflow()->day(21), $start->copy()->day(20));

            $loggedMap = $this->loggedByDateMap(
                min($start->toDateString(), Carbon::now('Asia/Jakarta')->subDays(7)->toDateString()),
                max($end->toDateString(), Carbon::now('Asia/Jakarta')->addDay()->toDateString())
            );
            return [
                'scope' => 'all',
                'month' => $start->format('Y-m'),
                'month_label' => self::BULAN_ID[$start->month] . ' ' . $start->year,
                'year' => $year,
                'today' => $today,
                'meters' => $meters,
                'logs' => $logs,
                'logged_by_date' => $loggedMap,
                'summary' => [
                    'per_meter' => $monthly,
                    'total_inlet' => $totalInlet,
                    'reject_wtro' => $reject,
                    'unmonitored' => $unmonitored,
                    'flagged' => $flagged,
                    'days_logged' => count($daily),
                ],
                'daily' => array_values($daily),
                'yearly' => $yearly,
                'billing' => $activeBilling,
                'billing_list' => $billingList,
            ];
        });

        return response()->json($payload);
    }

    public function store(Request $req)
    {
        $u = $this->user($req);
        if (!$this->can($u, 'water_input')) return $this->deny($u, $req);

        $data = $req->validate([
            'meter_id' => ['required', 'string', 'regex:/^MTR-\d{2}$/', 'exists:water_meters,id'],
            'log_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . Carbon::now('Asia/Jakarta')->addDay()->toDateString()],
            'shift' => ['required', 'in:Shift 1,Shift 2,Shift 3'],
            'reading_m3' => ['required', 'string', 'max:30'],
            'pic_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:8192'],
        ]);

        $meter = DB::table('water_meters')->where('id', $data['meter_id'])->first();
        $exists = DB::table('water_logs')
            ->where('meter_id', $meter->id)
            ->where('log_date', $data['log_date'])
            ->exists();
        if ($exists) {
            return response()->json([
                'error' => "Meteran {$meter->name} ({$meter->id}) untuk tanggal {$data['log_date']} sudah diinput. Gunakan tombol Edit di Daily Logs jika ingin mengubah.",
            ], 422);
        }
        $dec = $this->decimalsFor($meter->id);
        $prev = $this->latestReading($meter->id, (float) $meter->initial_reading);

        $norm = $this->normalizeReading($data['reading_m3'], $prev, $dec);
        if ($norm['value'] === null || $norm['value'] < 0) {
            return response()->json(['error' => 'Angka meteran tidak valid.'], 422);
        }
        $reading = $norm['value'];
        $usage = round($reading - $prev, $dec);
        $status = $this->validationStatus($usage, (float) $meter->daily_limit_m3);

        $photoPath = null;
        if ($req->hasFile('photo') && $req->file('photo')->isValid()) {
            $file = $req->file('photo');
            $dir = public_path('uploads/water_photos/' . date('Y-m'));
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $name = $meter->id . '_' . str_replace('-', '', $data['log_date']) . '_' . Str::lower(Str::random(10)) . '.' . $ext;
            $file->move($dir, $name);
            $photoPath = 'uploads/water_photos/' . date('Y-m') . '/' . $name;
        }

        $pic = trim((string) ($data['pic_name'] ?? ''));
        if ($pic === '') $pic = $u['name'] ?? $u['username'];

        $code = substr(str_replace('-', '', (string) Str::uuid()), 0, 8);
        $id = DB::table('water_logs')->insertGetId([
            'log_code' => $code,
            'recorded_at' => Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:sP'),
            'log_date' => $data['log_date'],
            'shift' => $data['shift'],
            'meter_id' => $meter->id,
            'reading_m3' => $reading,
            'prev_reading_m3' => $prev,
            'usage_m3' => $usage,
            'validation_status' => $status,
            'officer_username' => $u['username'],
            'officer_name' => $pic,
            'photo_path' => $photoPath,
            'notes' => $data['notes'] ?? null,
        ]);

        DB::table('bms_audit_logs')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'username' => $u['username'],
            'action' => 'WATER_INPUT',
            'detail' => "{$meter->id} {$meter->name}: {$reading} m3 (pakai {$usage} m3, {$status}) PIC={$pic}",
        ]);

        Cache::increment('wu_ver');
        $row = DB::table('water_logs as l')->leftJoin('water_meters as m', 'm.id', '=', 'l.meter_id')
            ->select('l.*', 'm.name as meter_name')->where('l.id', $id)->first();

        return response()->json([
            'ok' => true,
            'auto_corrected' => $norm['auto_corrected'],
            'log' => $this->mapLog($row),
        ]);
    }

    public function update(Request $req, int $id)
    {
        $u = $this->user($req);
        $row = DB::table('water_logs')->where('id', $id)->first();
        if (!$row) return response()->json(['error' => 'Data tidak ditemukan'], 404);

        $isOwnerToday = $row->officer_username === $u['username']
            && Carbon::parse($row->recorded_at)->timezone('Asia/Jakarta')->isToday();
        $isSupervisor = in_array($u['role'] ?? '', ['it_eng', 'section_head'], true);
        if (!$isSupervisor && !$isOwnerToday) return $this->deny($u, $req);

        $data = $req->validate([
            'shift' => ['required', 'in:Shift 1,Shift 2,Shift 3'],
            'reading_m3' => ['required', 'string', 'max:30'],
            'pic_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $meter = DB::table('water_meters')->where('id', $row->meter_id)->first();
        $dec = $this->decimalsFor($row->meter_id);
        $prev = (float) $row->prev_reading_m3;
        $norm = $this->normalizeReading($data['reading_m3'], $prev, $dec);
        if ($norm['value'] === null || $norm['value'] < 0) {
            return response()->json(['error' => 'Angka meteran tidak valid.'], 422);
        }
        $reading = $norm['value'];
        $usage = round($reading - $prev, $dec);
        $status = $this->validationStatus($usage, (float) $meter->daily_limit_m3);

        DB::table('water_logs')->where('id', $id)->update([
            'shift' => $data['shift'],
            'reading_m3' => $reading,
            'usage_m3' => $usage,
            'validation_status' => $status,
            'officer_name' => trim((string) ($data['pic_name'] ?? '')) ?: $row->officer_name,
            'notes' => $data['notes'] ?? null,
        ]);

        DB::table('bms_audit_logs')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'username' => $u['username'],
            'action' => 'WATER_EDIT',
            'detail' => "Edit {$row->log_code} {$row->meter_id}: {$row->reading_m3} -> {$reading} m3",
        ]);

        Cache::increment('wu_ver');
        $updated = DB::table('water_logs as l')->leftJoin('water_meters as m', 'm.id', '=', 'l.meter_id')
            ->select('l.*', 'm.name as meter_name')->where('l.id', $id)->first();

        return response()->json(['ok' => true, 'log' => $this->mapLog($updated)]);
    }

    public function destroy(Request $req, int $id)
    {
        $u = $this->user($req);
        $row = DB::table('water_logs')->where('id', $id)->first();
        if (!$row) return response()->json(['error' => 'Data tidak ditemukan'], 404);

        $isOwnerToday = $row->officer_username === $u['username']
            && Carbon::parse($row->recorded_at)->timezone('Asia/Jakarta')->isToday();
        if (($u['role'] ?? '') !== 'it_eng' && !$isOwnerToday) return $this->deny($u, $req);

        $latest = DB::table('water_logs')->where('meter_id', $row->meter_id)
            ->orderByDesc('log_date')->orderByDesc('recorded_at')->first();
        if ($latest && $latest->id !== $row->id) {
            return response()->json(['error' => 'Hanya inputan terakhir dari meteran ini yang bisa dihapus.'], 422);
        }

        DB::table('water_logs')->where('id', $id)->delete();
        if ($row->photo_path && is_file(public_path($row->photo_path))) @unlink(public_path($row->photo_path));
        DB::table('bms_audit_logs')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'username' => $u['username'],
            'action' => 'WATER_DELETE',
            'detail' => "Hapus {$row->log_code} {$row->meter_id} {$row->reading_m3} m3",
        ]);
        Cache::increment('wu_ver');
        return response()->json(['ok' => true]);
    }

    public function export(Request $req)
    {
        $u = $this->user($req);
        if (!$this->can($u, 'water_view') && !$this->can($u, 'reports')) return $this->deny($u, $req);

        $start = $this->parseMonth($req->query('month'));
        $end = $start->copy()->endOfMonth();
        $rows = DB::table('water_logs as l')->leftJoin('water_meters as m', 'm.id', '=', 'l.meter_id')
            ->select('l.*', 'm.name as meter_name')
            ->whereBetween('l.log_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('l.log_date')->orderBy('l.meter_id')->get();

        $safe = static function ($v): string {
            $s = (string) ($v ?? '');
            if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) $s = "'" . $s;
            return '"' . str_replace('"', '""', $s) . '"';
        };

        $lines = ['sep=,', implode(',', ['ID_Log', 'Timestamp', 'Tanggal', 'Shift', 'ID_Meteran', 'Lokasi', 'Angka_Meteran', 'Angka_Sebelumnya', 'Pemakaian_m3', 'Status_Validasi', 'Petugas', 'Foto', 'Catatan'])];
        foreach ($rows as $r) {
            $m = $this->mapLog($r);
            $lines[] = implode(',', array_map($safe, [
                $m['log_code'], $m['recorded_at'], $m['log_date'], $m['shift'], $m['meter_id'], $m['meter_name'],
                $m['reading_m3'], $m['prev_reading_m3'], $m['usage_m3'], $m['validation_status'], $m['officer_name'],
                $m['photo_url'] ? url($m['photo_url']) : '', $m['notes'],
            ]));
        }

        $fname = 'Oneject_Water_Usage_' . $start->format('Y-m') . '.csv';
        return response("\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fname}\"",
        ]);
    }

    private function upsertSheetRows(array $rows): array
    {
        $meters = DB::table('water_meters')->get();
        $byId = $meters->keyBy('id');
        $byName = [];
        foreach ($meters as $m) {
            $byName[strtolower(trim((string) $m->name))] = $m;
        }

        $upserted = 0;
        $skipped = 0;
        $nowWib = Carbon::now('Asia/Jakarta');

        usort($rows, static function ($a, $b) {
            $da = (string) ($a['log_date'] ?? $a['Tanggal'] ?? '');
            $db = (string) ($b['log_date'] ?? $b['Tanggal'] ?? '');
            return strcmp($da, $db);
        });

        foreach ($rows as $item) {
            if (!is_array($item)) { $skipped++; continue; }
            $rawMeter = trim((string) ($item['meter_id'] ?? $item['ID_Meteran'] ?? $item['lokasi'] ?? $item['Lokasi_Meteran'] ?? $item['Lokasi'] ?? ''));
            $meter = $byId->get(strtoupper($rawMeter)) ?? ($byName[strtolower($rawMeter)] ?? null);
            if (!$meter) { $skipped++; continue; }

            $rawDate = trim((string) ($item['log_date'] ?? $item['Tanggal'] ?? ''));
            if ($rawDate === '') { $skipped++; continue; }
            try {
                $logDate = Carbon::parse($rawDate, 'Asia/Jakarta')->toDateString();
            } catch (\Throwable) {
                $skipped++; continue;
            }

            $rawReading = str_replace([',', ' '], ['.', ''], (string) ($item['reading_m3'] ?? $item['Angka_Meteran'] ?? ''));
            if ($rawReading === '' || !is_numeric($rawReading)) { $skipped++; continue; }

            $dec = $this->decimalsFor($meter->id);
            $rawPrev = str_replace([',', ' '], ['.', ''], (string) ($item['prev_reading_m3'] ?? $item['Angka_Sebelumnya'] ?? ''));
            $rawUsage = str_replace([',', ' '], ['.', ''], (string) ($item['usage_m3'] ?? $item['Pemakaian_m3'] ?? ''));

            if ($rawPrev !== '' && is_numeric($rawPrev)) {
                $prev = round((float) $rawPrev, $dec);
            } else {
                $prevRow = DB::table('water_logs')
                    ->where('meter_id', $meter->id)
                    ->where('log_date', '<', $logDate)
                    ->orderByDesc('log_date')
                    ->orderByDesc('id')
                    ->first();
                $prev = $prevRow ? (float) $prevRow->reading_m3 : (float) ($meter->initial_reading ?? 0);
            }

            $val = (float) $rawReading;
            if (method_exists($this, 'autoCorrectReading')) {
                [$val] = $this->autoCorrectReading($rawReading, $prev, $dec);
            }
            $val = round($val, $dec);
            $usage = ($rawUsage !== '' && is_numeric($rawUsage))
                ? round((float) $rawUsage, $dec)
                : round($val - $prev, $dec);
            $limit = (float) ($meter->daily_limit_m3 ?? 250);
            $status = $usage < 0 ? 'CEK: Angka Turun' : ($usage > $limit ? 'CEK: Lonjakan Tinggi' : 'OK');

            $shift = trim((string) ($item['shift'] ?? $item['Shift'] ?? 'Shift 3')) ?: 'Shift 3';
            $pic = mb_substr(trim((string) ($item['pic_name'] ?? $item['PIC'] ?? $item['Petugas'] ?? 'AppSheet')), 0, 80) ?: 'AppSheet';
            $notes = mb_substr(trim((string) ($item['notes'] ?? $item['Catatan'] ?? 'Synced from AppSheet')), 0, 480);

            $existing = DB::table('water_logs')
                ->where('meter_id', $meter->id)
                ->where('log_date', $logDate)
                ->first();

            if ($existing) {
                if (
                    abs((float) $existing->reading_m3 - $val) > 0.0001
                    || abs((float) $existing->prev_reading_m3 - $prev) > 0.0001
                    || abs((float) $existing->usage_m3 - $usage) > 0.0001
                    || $existing->shift !== $shift
                    || $existing->officer_name !== $pic
                ) {
                    DB::table('water_logs')->where('id', $existing->id)->update([
                        'shift' => $shift,
                        'reading_m3' => $val,
                        'prev_reading_m3' => $prev,
                        'usage_m3' => $usage,
                        'validation_status' => $status,
                        'officer_name' => $pic,
                        'notes' => $notes,
                    ]);
                    $upserted++;
                }
            } else {
                DB::table('water_logs')->insert([
                    'log_code' => 'GS-' . strtoupper(Str::random(6)),
                    'recorded_at' => $nowWib->format('Y-m-d H:i:sP'),
                    'log_date' => $logDate,
                    'shift' => $shift,
                    'meter_id' => $meter->id,
                    'reading_m3' => $val,
                    'prev_reading_m3' => $prev,
                    'usage_m3' => $usage,
                    'validation_status' => $status,
                    'officer_username' => 'appsheet_sync',
                    'officer_name' => $pic,
                    'notes' => $notes,
                ]);
                $upserted++;
            }
        }

        if ($upserted > 0) {
            Cache::increment('wu_ver');
        }
        return ['ok' => true, 'upserted' => $upserted, 'skipped' => $skipped];
    }

    private function pullFromGoogleSheet(bool $force = false): array
    {
        $url = trim((string) config('services.water_sync.url', ''));
        $token = trim((string) config('services.water_sync.token', ''));
        if ($url === '') {
            return ['ok' => false, 'configured' => false, 'error' => 'BMS_WATER_SHEET_URL belum diisi di .env'];
        }
        $lastPull = (int) Cache::get('wu_sheet_last_pull', 0);
        if (!$force && (time() - $lastPull) < 120) {
            return ['ok' => true, 'cached' => true, 'upserted' => 0];
        }
        Cache::put('wu_sheet_last_pull', time(), 300);

        $ca = 'C:/laragon/etc/ssl/cacert.pem';
        $sep = str_contains($url, '?') ? '&' : '?';
        $target = $token !== '' ? ($url . $sep . 'token=' . urlencode($token)) : $url;

        $resp = Http::withOptions([
            'verify' => is_file($ca) ? $ca : true,
            'allow_redirects' => true,
        ])->timeout(15)->get($target);

        if (!$resp->successful()) {
            return ['ok' => false, 'error' => 'HTTP ' . $resp->status() . ' dari Google Apps Script'];
        }
        $json = $resp->json();
        if (!is_array($json) || !isset($json['rows']) || !is_array($json['rows'])) {
            return ['ok' => false, 'error' => $json['error'] ?? 'Format JSON dari Apps Script tidak valid'];
        }
        $res = $this->upsertSheetRows($json['rows']);
        $res['total_rows'] = count($json['rows']);
        $res['synced_at'] = Carbon::now('Asia/Jakarta')->format('H:i:s') . ' WIB';
        return $res;
    }

    public function syncSheets(Request $req)
    {
        $u = $this->user($req);
        if (!$this->can($u, 'water_view') && !$this->can($u, 'water_input')) return $this->deny($u, $req);
        try {
            $res = $this->pullFromGoogleSheet(true);
            return response()->json($res, ($res['ok'] ?? false) ? 200 : 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 502);
        }
    }

    public function sheetsWebhook(Request $req)
    {
        $expected = (string) config('services.water_sync.token', '');
        $provided = (string) ($req->header('X-BMS-Sync-Token') ?: $req->input('token', ''));
        if ($expected === '' || !hash_equals($expected, $provided)) {
            return response()->json(['error' => 'Unauthorized sync token'], 401);
        }
        $payload = $req->all();
        $rows = isset($payload['rows']) && is_array($payload['rows']) ? $payload['rows'] : [$payload];
        return response()->json($this->upsertSheetRows($rows));
    }
}
