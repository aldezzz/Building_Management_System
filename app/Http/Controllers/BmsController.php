<?php

namespace App\Http\Controllers;

use App\Services\AlarmNotifier;
use App\Services\MonitoringBb1;
use App\Support\BmsPermissions;
use App\Support\BuildFingerprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

class BmsController extends Controller
{
    private function currentUser(Request $req): array
    {
        $u = $req->session()->get('bms_user');
        if (is_array($u) && !empty($u['username']) && !empty($u['role'])) {
            $u['role'] = BmsPermissions::normalizeRole($u['role']);
            $u['role_label'] = BmsPermissions::roleLabel($u['role']);
            $u['permissions'] = $u['permissions'] ?? BmsPermissions::resolve($u['role'], null);
            return $u;
        }
        return [
            'username' => 'guest',
            'name' => 'Guest',
            'role' => 'guest',
            'role_label' => 'Guest',
            'permissions' => [],
            'authenticated' => false,
        ];
    }

    private function authorizePermission(Request $req, string $perm)
    {
        $u = $this->currentUser($req);
        if (empty($u['authenticated']) || ($u['role'] !== 'it_eng' && !in_array($perm, $u['permissions'] ?? [], true))) {
            $this->audit($u['username'], 'ACCESS_DENIED', "Missing perm '{$perm}' for {$req->method()} {$req->path()} from {$req->ip()}");
            return response()->json(['error' => 'Akses ditolak: akun Anda tidak memiliki hak akses untuk fitur ini.'], 403);
        }
        return null;
    }

    private function authorizeAnyPermission(Request $req, array $perms)
    {
        $u = $this->currentUser($req);
        if (empty($u['authenticated'])) {
            return response()->json(['error' => 'Unauthorized: silakan login terlebih dahulu.'], 401);
        }
        if ($u['role'] === 'it_eng') return null;
        foreach ($perms as $p) {
            if (in_array($p, $u['permissions'] ?? [], true)) return null;
        }
        $this->audit($u['username'], 'ACCESS_DENIED', "Missing perms [" . implode(',', $perms) . "] for {$req->method()} {$req->path()} from {$req->ip()}");
        return response()->json(['error' => 'Akses ditolak: akun Anda tidak memiliki hak akses untuk fitur ini.'], 403);
    }

    private function isPrivateLanIp(?string $ip): bool
    {
        if (!$ip) return false;
        if ($ip === '127.0.0.1' || $ip === '::1') return true;
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    private function authorizeRoles(Request $req, array $allowedRoles)
    {
        $u = $this->currentUser($req);
        if (empty($u['authenticated'])) {
            return response()->json(['error' => 'Unauthorized: please sign in first.'], 403);
        }
        if ($u['role'] === 'it_eng') {
            return null;
        }
        $normAllowed = array_map(fn($r) => BmsPermissions::normalizeRole($r), $allowedRoles);
        if (!in_array($u['role'], $normAllowed, true)) {
            $this->audit($u['username'], 'ACCESS_DENIED', "Blocked {$req->method()} {$req->path()} from {$req->ip()}");
            return response()->json(['error' => 'Unauthorized: insufficient role permissions.'], 403);
        }
        return null;
    }

    private function calcDewPoint(?float $temp, ?float $rh): ?float
    {
        if ($temp === null || $rh === null || $rh <= 0) return null;
        $a = 17.625; $b = 243.04;
        $gamma = log($rh / 100.0) + ($a * $temp) / ($b + $temp);
        return round(($b * $gamma) / ($a - $gamma), 1);
    }

    private function calcMkt(array $temps): ?float
    {
        if (empty($temps)) return null;
        $dH_R = 10000.0;
        $sum = 0.0;
        foreach ($temps as $t) {
            $sum += exp(-$dH_R / ($t + 273.15));
        }
        $mktK = $dH_R / (-log($sum / count($temps)));
        return round($mktK - 273.15, 1);
    }

    private function audit(string $username, string $action, string $detail = ''): void
    {
        DB::table('bms_audit_logs')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'username' => $username,
            'action' => $action,
            'detail' => $detail,
        ]);
    }

    private function evaluateRoom(object $room, ?object $latest, array $settings): void
    {
        if (!$latest) return;
        $now = (int) (microtime(true) * 1000);
        $hi = round($room->temp_sp + $room->temp_tol, 1);
        $lo = round($room->temp_sp - $room->temp_tol, 1);
        // 2-Tier Industrial Alarming:
        //   Internal Engineering Spec = lo..hi (e.g. 20.0 - 26.0°C -> WARNING / Pre-Alarm only)
        //   Critical Alarm & Notification = ±2.0°C beyond spec (e.g. < 18.0°C or > 28.0°C)
        $alarmBuffer = 2.0;
        $alarmHi = round($hi + $alarmBuffer, 1);
        $alarmLo = round($lo - $alarmBuffer, 1);
        $offlineMs = (int) ($settings['offline_s'] ?? 600) * 1000;
        $lowBatt = (int) ($settings['lowbatt_pct'] ?? 20);

        $conds = [];
        if (($now - (int) $latest->ts) > $offlineMs) {
            $conds['OFFLINE'] = ['v' => round(($now - $latest->ts) / 1000) . 's ago', 'lim' => '≤ ' . ($offlineMs / 1000) . 's', 'sev' => 'HIGH'];
        } else {
            if ($latest->temp !== null && $latest->temp > $alarmHi) $conds['TEMP_HIGH'] = ['v' => $latest->temp . ' °C', 'lim' => "≤ {$alarmHi} °C (Spec {$hi}°C +2°C)", 'sev' => 'HIGH'];
            if ($latest->temp !== null && $latest->temp < $alarmLo) $conds['TEMP_LOW']  = ['v' => $latest->temp . ' °C', 'lim' => "≥ {$alarmLo} °C (Spec {$lo}°C -2°C)", 'sev' => 'HIGH'];
            if ($latest->rh !== null && $latest->rh > $room->rh_max) $conds['RH_HIGH'] = ['v' => $latest->rh . ' %', 'lim' => "≤ {$room->rh_max} %", 'sev' => 'MEDIUM'];
            if ($latest->rh !== null && $latest->rh < $room->rh_min) $conds['RH_LOW']  = ['v' => $latest->rh . ' %', 'lim' => "≥ {$room->rh_min} %", 'sev' => 'MEDIUM'];
            if ($latest->battery !== null && $latest->battery < $lowBatt) $conds['LOW_BATT'] = ['v' => $latest->battery . ' %', 'lim' => "≥ {$lowBatt} %", 'sev' => 'LOW'];
        }

        $active = DB::table('bms_alarms')->where('room_id', $room->id)->where('status', 'ACTIVE')->get()->keyBy('type');
        foreach (['OFFLINE', 'TEMP_HIGH', 'TEMP_LOW', 'RH_HIGH', 'RH_LOW', 'LOW_BATT'] as $type) {
            if (isset($conds[$type])) {
                if (!$active->has($type)) {
                    DB::table('bms_alarms')->insert([
                        'room_id' => $room->id,
                        'type' => $type,
                        'severity' => $conds[$type]['sev'],
                        'value' => $conds[$type]['v'],
                        'lim' => $conds[$type]['lim'],
                        'start_ts' => $now,
                        'status' => 'ACTIVE',
                    ]);
                    // Trigger multi-channel alert (Email + Telegram + WhatsApp) on critical/medium alarms
                    $subj = "[BMS ALARM - {$conds[$type]['sev']}] {$room->name}: {$type}";
                    $msg = "[PT ONEJECT BMS ALARM]\n"
                        . "Ruangan : {$room->name} (Floor {$room->floor})\n"
                        . "Tipe    : {$type} ({$conds[$type]['sev']})\n"
                        . "Nilai   : {$conds[$type]['v']}\n"
                        . "Batas   : {$conds[$type]['lim']}\n"
                        . "Waktu   : " . now('Asia/Jakarta')->format('Y-m-d H:i:s') . " WIB";
                    AlarmNotifier::dispatch($subj, $msg, $settings);
                }
            } elseif ($active->has($type)) {
                DB::table('bms_alarms')->where('id', $active[$type]->id)->update([
                    'status' => 'CLEARED',
                    'end_ts' => $now,
                ]);
                $subj = "[BMS RECOVERED] {$room->name}: {$type} Normal";
                $msg = "[PT ONEJECT BMS RECOVERED]\n"
                    . "Ruangan : {$room->name} (Floor {$room->floor})\n"
                    . "Status  : {$type} kembali NORMAL\n"
                    . "Waktu   : " . now('Asia/Jakarta')->format('Y-m-d H:i:s') . " WIB";
                AlarmNotifier::dispatch($subj, $msg, $settings);
            }
        }
    }

    public function loginPage(Request $req)
    {
        $u = $this->currentUser($req);
        if (!empty($u['authenticated']) && $u['role'] !== 'tv_mode') {
            return redirect('/');
        }
        return view('login');
    }

    public function tvMode(Request $req)
    {
        // Security: /tv auto-login hanya diizinkan dari jaringan LAN lokal (bukan internet publik!)
        $u = $this->currentUser($req);
        if (empty($u['authenticated']) && !$this->isPrivateLanIp($req->ip())) {
            $this->audit('guest', 'TV_BLOCKED_PUBLIC', "Blocked unauthenticated /tv from public IP {$req->ip()}");
            return redirect('/login');
        }
        $tvUser = [
            'username' => 'tv',
            'name' => 'TV Control Display',
            'role' => 'tv_mode',
            'role_label' => 'TV Mode',
            'permissions' => BmsPermissions::ROLE_PRESETS['tv_mode']['perms'],
            'authenticated' => true,
        ];
        $req->session()->regenerate();
        $req->session()->put('bms_user', $tvUser);
        $this->audit('tv', 'TV_MODE_LAUNCH', "TV Display Kiosk started from {$req->ip()}");
        return redirect('/?tv=1');
    }

    public function dashboard(Request $req)
    {
        $u = $this->currentUser($req);
        if (empty($u['authenticated'])) {
            if ($req->query('tv') === '1') {
                return $this->tvMode($req);
            }
            return redirect('/login');
        }
        return view('dashboard');
    }

    public function version()
    {
        return response()->json([
            'ok' => true,
            'fingerprint' => BuildFingerprint::fingerprint(),
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');
    }

    public function me(Request $req)
    {
        return response()->json($this->currentUser($req));
    }

    public function switchRole(Request $req)
    {
        if (!filter_var(env('BMS_ALLOW_ROLE_SWITCH', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->audit($this->currentUser($req)['username'], 'ROLE_SWITCH_BLOCKED', "Blocked from {$req->ip()}");
            return response()->json(['error' => 'Role switching is disabled. Please sign in with your account.'], 403);
        }
        $role = (string) $req->input('role', 'director');
        $map = [
            'director' => ['username' => 'director', 'name' => 'Executive / Director', 'role' => 'director', 'authenticated' => true],
            'admin'    => ['username' => 'admin',    'name' => 'IT & OT Administrator', 'role' => 'admin', 'authenticated' => true],
            'engineer' => ['username' => 'engineer', 'name' => 'Facility Engineer', 'role' => 'engineer', 'authenticated' => true],
            'qa'       => ['username' => 'qa',       'name' => 'QA Compliance Officer', 'role' => 'qa', 'authenticated' => true],
        ];
        $user = $map[$role] ?? $map['director'];
        $req->session()->regenerate();
        $req->session()->put('bms_user', $user);
        return response()->json($user);
    }

    public function login(Request $req)
    {
        $username = strtolower(trim((string) $req->input('username', '')));
        $password = (string) $req->input('password', '');
        $throttleKey = 'bms-login:' . sha1($req->ip() . '|' . $username);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $sec = RateLimiter::availableIn($throttleKey);
            $this->audit($username ?: 'unknown', 'LOGIN_LOCKED', "Rate limit triggered from {$req->ip()}");
            return response()->json(['error' => "Too many login attempts. Try again in {$sec}s."], 429);
        }

        if ($username === '' || $password === '') {
            return response()->json(['error' => 'Username and password are required'], 422);
        }

        $acc = DB::table('bms_accounts')->where('username', $username)->first();
        if (!$acc || !Hash::check($password, $acc->password_hash)) {
            RateLimiter::hit($throttleKey, 60);
            $this->audit($username, 'LOGIN_FAILED', "Failed sign-in from {$req->ip()}");
            return response()->json(['error' => 'Username atau password salah'], 401);
        }
        if (isset($acc->is_active) && !$acc->is_active) {
            $this->audit($username, 'LOGIN_INACTIVE', "Disabled account attempted login from {$req->ip()}");
            return response()->json(['error' => 'Akun dinonaktifkan oleh IT-Eng'], 403);
        }

        RateLimiter::clear($throttleKey);
        $normRole = BmsPermissions::normalizeRole($acc->role);
        $perms = BmsPermissions::resolve($normRole, $acc->permissions ?? null);
        $user = [
            'username' => $acc->username,
            'name' => $acc->name,
            'role' => $normRole,
            'role_label' => BmsPermissions::roleLabel($normRole),
            'permissions' => $perms,
            'authenticated' => true,
        ];
        $req->session()->regenerate();
        $req->session()->put('bms_user', $user);
        $this->audit($acc->username, 'LOGIN', "Web portal sign-in ({$user['role_label']}) from {$req->ip()}");
        return response()->json($user);
    }

    public function logout(Request $req)
    {
        $u = $this->currentUser($req);
        $this->audit($u['username'], 'LOGOUT', "Signed out from {$req->ip()}");
        $req->session()->forget('bms_user');
        $req->session()->invalidate();
        $req->session()->regenerateToken();
        return response()->json(['ok' => true]);
    }

    public function logoutRedirect(Request $req)
    {
        $u = $this->currentUser($req);
        $this->audit($u['username'], 'LOGOUT', "Signed out from {$req->ip()}");
        $req->session()->forget('bms_user');
        $req->session()->invalidate();
        $req->session()->regenerateToken();
        return redirect('/login');
    }

    public function overview(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['overview', 'cleanroom', 'trends', 'datalog'])) return $deny;
        $payload = Cache::remember('monitoring_bb1_overview_v1', 3, fn() => (new MonitoringBb1())->overview());
        return response()->json($payload);
    }

    private function buildOverviewPayload(): array
    {
        $now = (int) (microtime(true) * 1000);
        $since24 = $now - (24 * 3600 * 1000);
        $roomsRaw = DB::table('bms_rooms')->orderBy('sort_order')->get();

        $recentAlarms = DB::table('bms_alarms as a')
            ->join('bms_rooms as r', 'r.id', '=', 'a.room_id')
            ->select('a.*', 'a.room_id as room', 'r.name as room_name')
            ->orderByDesc('a.start_ts')
            ->limit(10)
            ->get();

        // Latest reading per room using PostgreSQL DISTINCT ON (1 single fast query)
        $latestRows = DB::select("SELECT DISTINCT ON (room_id) room_id, ts, temp, rh, battery, lq FROM bms_readings ORDER BY room_id, ts DESC");
        $latestByRoom = [];
        foreach ($latestRows as $lr) $latestByRoom[$lr->room_id] = $lr;

        // Throttle alarm evaluation to at most once every 15s (eliminates 90+ queries/request!)
        if (Cache::add('bms_eval_lock', 1, 15)) {
            $settingsMap = DB::table('bms_settings')->pluck('value', 'key')->toArray();
            foreach ($roomsRaw as $rm) {
                if (isset($latestByRoom[$rm->id])) {
                    $this->evaluateRoom($rm, $latestByRoom[$rm->id], $settingsMap);
                }
            }
        }
        $activeAlarms = DB::table('bms_alarms as a')
            ->join('bms_rooms as r', 'r.id', '=', 'a.room_id')
            ->select('a.*', 'a.room_id as room', 'r.name as room_name')
            ->where('a.status', 'ACTIVE')
            ->orderByDesc('a.start_ts')
            ->get();

        // 24h sparklines (hourly buckets)
        $sparkRows = DB::select("
            SELECT room_id, (ts / 3600000) AS bkt, ROUND(AVG(temp)::numeric, 1) AS t, ROUND(AVG(rh)::numeric, 1) AS h
            FROM bms_readings WHERE ts >= ? GROUP BY room_id, bkt ORDER BY bkt ASC
        ", [$since24]);
        $sparkT = []; $sparkH = [];
        foreach ($sparkRows as $sr) {
            $sparkT[$sr->room_id][] = (float) $sr->t;
            $sparkH[$sr->room_id][] = (float) $sr->h;
        }

        // 24h min/max & in-spec %
        $statRows = DB::select("
            SELECT x.room_id,
              ROUND(MIN(x.temp)::numeric, 1) AS tmin,
              ROUND(MAX(x.temp)::numeric, 1) AS tmax,
              ROUND(MIN(x.rh)::numeric, 1) AS hmin,
              ROUND(MAX(x.rh)::numeric, 1) AS hmax,
              ROUND(SUM(CASE WHEN x.temp BETWEEN r.temp_sp - r.temp_tol AND r.temp_sp + r.temp_tol AND x.rh BETWEEN r.rh_min AND r.rh_max THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(*), 0), 1) AS inspec
            FROM bms_readings x JOIN bms_rooms r ON r.id = x.room_id
            WHERE x.ts >= ? GROUP BY x.room_id
        ", [$since24]);
        $statMap = [];
        foreach ($statRows as $st) $statMap[$st->room_id] = $st;

        $rooms = [];
        foreach ($roomsRaw as $r) {
            $L = $latestByRoom[$r->id] ?? null;
            $lo = round($r->temp_sp - $r->temp_tol, 1);
            $hi = round($r->temp_sp + $r->temp_tol, 1);
            $st24 = $statMap[$r->id] ?? null;
            $spT = array_slice($sparkT[$r->id] ?? [], -24);
            $spH = array_slice($sparkH[$r->id] ?? [], -24);
            if ($L && $L->temp !== null) $spT[] = (float) $L->temp;
            if ($L && $L->rh !== null) $spH[] = (float) $L->rh;

            $roomActs = $activeAlarms->where('room_id', $r->id);
            $status = 'NORMAL';
            if ($roomActs->contains('type', 'OFFLINE')) $status = 'OFFLINE';
            elseif ($roomActs->contains(fn($x) => $x->severity !== 'LOW')) $status = 'ALARM';
            elseif ($roomActs->count() > 0) $status = 'WARNING';

            $temp = $L ? (float) $L->temp : null;
            $rh = $L ? (float) $L->rh : null;
            $margin = $temp !== null ? round(min($hi - $temp, $temp - $lo), 2) : null;
            // Internal Engineering spec warning (outside 20–26°C, before ±2°C critical alarm triggers notification)
            $outOfEngSpec = ($temp !== null && ($temp > $hi || $temp < $lo));
            if ($status === 'NORMAL' && $outOfEngSpec) $status = 'WARNING';
            $needsWatch = ($outOfEngSpec || ($status === 'NORMAL' && $margin !== null && $margin <= 0.45));
            $calDays = $r->calibrated_until ? (int) ceil((strtotime($r->calibrated_until) - time()) / 86400) : null;

            $rooms[] = [
                'id' => $r->id,
                'name' => $r->name,
                'area' => $r->area,
                'floor' => (int) $r->floor,
                'ahu' => $r->ahu_unit,
                'temp_sp' => (float) $r->temp_sp,
                'temp_tol' => (float) $r->temp_tol,
                'temp_low' => $lo,
                'temp_high' => $hi,
                'rh_min' => (float) $r->rh_min,
                'rh_max' => (float) $r->rh_max,
                'calibrated_until' => $r->calibrated_until,
                'calDaysLeft' => $calDays,
                'temp' => $temp,
                'rh' => $rh,
                'battery' => $L ? (int) $L->battery : null,
                'lq' => $L ? (int) $L->lq : null,
                'ts' => $L ? (int) $L->ts : null,
                'age_s' => $L ? max(0, (int) round(($now - $L->ts) / 1000)) : null,
                'dewPoint' => $this->calcDewPoint($temp, $rh),
                'mkt24' => $this->calcMkt($spT),
                'marginToLimit' => $margin,
                'ratePerMin' => 0,
                'trendDir' => 'stable',
                'needsWatch' => $needsWatch,
                'recommendedAction' => $status === 'ALARM' ? ($r->action_high ?? 'Inspect HVAC unit') : 'Operating within spec — no action required',
                'tmin24' => $st24 ? (float) $st24->tmin : $temp,
                'tmax24' => $st24 ? (float) $st24->tmax : $temp,
                'hmin24' => $st24 ? (float) $st24->hmin : $rh,
                'hmax24' => $st24 ? (float) $st24->hmax : $rh,
                'inspec24' => $st24 && $st24->inspec !== null ? (float) $st24->inspec : 100.0,
                'spark24' => $spT,
                'sparkRh' => $spH,
                'status' => $status,
                'alarms' => $roomActs->pluck('type')->values(),
                'ahuLive' => [
                    'power' => $r->ahu_inverter === null ? true : ((float) $r->ahu_inverter > 0),
                    'fanHz' => $r->ahu_inverter !== null ? round((float) $r->ahu_inverter, 1) : 50,
                    'scrPct' => $r->ahu_scr !== null ? round((float) $r->ahu_scr, 1) : 0,
                    'damperPct' => $r->ahu_motorized !== null ? round((float) $r->ahu_motorized, 1) : 0,
                    'suhuSv' => $r->ahu_suhu_sv !== null ? round((float) $r->ahu_suhu_sv, 1) : (float) $r->temp_sp,
                    'rhSv' => $r->ahu_rh_sv !== null ? round((float) $r->ahu_rh_sv, 1) : null,
                    'filterDpPa' => 142,
                    'ou' => [],
                ],
            ];
        }

        $cleanrooms = array_values(array_filter($rooms, fn($x) => $x['area'] === 'cleanroom'));
        $offices = array_values(array_filter($rooms, fn($x) => $x['area'] === 'office'));
        $calSoon = array_values(array_filter($rooms, fn($x) => $x['calDaysLeft'] !== null && $x['calDaysLeft'] <= 30));
        usort($calSoon, fn($a, $b) => $a['calDaysLeft'] <=> $b['calDaysLeft']);

        $withMargin = array_values(array_filter($rooms, fn($x) => $x['marginToLimit'] !== null));
        usort($withMargin, fn($a, $b) => $a['marginToLimit'] <=> $b['marginToLimit']);
        $tightest = isset($withMargin[0]) ? [
            'id' => $withMargin[0]['id'],
            'name' => $withMargin[0]['name'],
            'margin' => $withMargin[0]['marginToLimit'],
            'temp' => $withMargin[0]['temp'],
            'limit' => "{$withMargin[0]['temp_low']}–{$withMargin[0]['temp_high']}°C",
        ] : null;

        $withBatt = array_values(array_filter($rooms, fn($x) => $x['battery'] !== null));
        usort($withBatt, fn($a, $b) => $a['battery'] <=> $b['battery']);
        $lowestBatt = isset($withBatt[0]) ? [
            'id' => $withBatt[0]['id'],
            'name' => $withBatt[0]['name'],
            'battery' => $withBatt[0]['battery'],
        ] : null;

        $dpGaps = array_values(array_filter(array_map(fn($r) => ($r['temp'] !== null && $r['dewPoint'] !== null) ? ['name' => $r['name'], 'gap' => round($r['temp'] - $r['dewPoint'], 1)] : null, $cleanrooms)));
        usort($dpGaps, fn($a, $b) => $a['gap'] <=> $b['gap']);

        $comp24 = DB::selectOne("
            SELECT ROUND(SUM(CASE WHEN x.temp BETWEEN r.temp_sp - r.temp_tol AND r.temp_sp + r.temp_tol AND x.rh BETWEEN r.rh_min AND r.rh_max THEN 1 ELSE 0 END) * 100.0 / NULLIF(COUNT(*), 0), 1) AS pct
            FROM bms_readings x JOIN bms_rooms r ON r.id = x.room_id WHERE x.ts >= ?
        ", [$since24]);

        return [
            'now' => $now,
            'rooms' => $rooms,
            'active' => $activeAlarms,
            'recentAlarms' => $recentAlarms,
            'calAlerts' => array_map(fn($r) => ['id' => $r['id'], 'name' => $r['name'], 'until' => $r['calibrated_until'], 'daysLeft' => $r['calDaysLeft']], $calSoon),
            'tightestRoom' => $tightest,
            'lowestBattRoom' => $lowestBatt,
            'minDpGap' => $dpGaps[0] ?? null,
            'compliance24h' => $comp24 && $comp24->pct !== null ? (float) $comp24->pct : 100.0,
            'cleanroomSummary' => ['total' => count($cleanrooms), 'normal' => count(array_filter($cleanrooms, fn($r) => $r['status'] === 'NORMAL'))],
            'officeSummary' => ['total' => count($offices), 'normal' => count(array_filter($offices, fn($r) => $r['status'] === 'NORMAL'))],
            'mqtt' => ['connected' => true, 'engine' => 'Laravel 11 + PostgreSQL'],
        ];
    }

    public function rooms(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['overview', 'cleanroom', 'trends', 'datalog'])) return $deny;
        $mapped = (new MonitoringBb1())->roomMeta();
        $rooms = DB::table('bms_rooms')->orderBy('sort_order')->get()->map(fn($r) => $mapped[$r->id] ?? $r);
        return response()->json($rooms);
    }

    public function updateRoom(Request $req, string $id)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        $validated = $req->validate([
            'temp_sp' => 'required|numeric|between:-50,100',
            'temp_tol' => 'required|numeric|between:0.1,20',
            'rh_min' => 'required|numeric|between:0,100',
            'rh_max' => 'required|numeric|between:0,100|gte:rh_min',
            'calibrated_until' => 'nullable|date',
        ]);

        DB::table('bms_rooms')->where('id', $id)->update([
            'temp_sp' => (float) $validated['temp_sp'],
            'temp_tol' => (float) $validated['temp_tol'],
            'rh_min' => (float) $validated['rh_min'],
            'rh_max' => (float) $validated['rh_max'],
            'calibrated_until' => $validated['calibrated_until'] ?? null,
        ]);
        $this->audit($this->currentUser($req)['username'], 'ROOM_CONFIG', "Updated limits for {$id} from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function readings(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['overview', 'cleanroom', 'trends', 'datalog'])) return $deny;
        $hours = max(1, min(720, (int) $req->query('hours', 24)));
        $to = (int) $req->query('to', microtime(true) * 1000);
        $from = (int) $req->query('from', $to - $hours * 3600 * 1000);
        if ($from > $to || $to - $from > 31 * 86400000) {
            return response()->json(['error'=>'Invalid time range (max 31 days).'], 422);
        }
        try {
            return response()->json((new MonitoringBb1())->trend($hours,$from,$to,(string)$req->query('rooms',$req->query('room','all'))));
        } catch (\Throwable $e) {
            return response()->json(['error'=>'MONITORING_BB1 historical data unavailable.'], 503);
        }
    }

    public function alarms(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['overview', 'datalog', 'ack_alarm'])) return $deny;
        $status = strtolower((string) $req->query('status', 'all'));
        if (!$req->boolean('legacy')) {
            $payload = Cache::remember('monitoring_bb1_overview_v1', 3, fn() => (new MonitoringBb1())->overview());
            $rows = $payload['allAlarms'] ?? $payload['active'] ?? [];
            if ($status === 'active') {
                $rows = array_values(array_filter($rows, fn($r) => ($r['status'] ?? '') === 'ACTIVE'));
            } elseif ($status === 'cleared') {
                $rows = array_values(array_filter($rows, fn($r) => ($r['status'] ?? '') === 'CLEARED'));
            }
            return response()->json($rows);
        }
        $q = DB::table('bms_alarms as a')
            ->join('bms_rooms as r', 'r.id', '=', 'a.room_id')
            ->select('a.*', 'a.room_id as room', 'r.name as room_name')
            ->orderByDesc('a.start_ts')
            ->limit(200);
        if ($status !== 'all') $q->where('a.status', strtoupper($status));
        return response()->json($q->get());
    }

    public function ackAlarm(Request $req, int $id)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['ack_alarm', 'manage_users'])) return $deny;

        $u = $this->currentUser($req);
        $note = mb_substr(trim((string) $req->input('note', 'Acknowledged')), 0, 255);
        DB::table('bms_alarms')->where('id', $id)->update([
            'ack_ts' => (int) (microtime(true) * 1000),
            'ack_by' => $u['name'],
            'ack_note' => $note,
        ]);
        Cache::forget('monitoring_bb1_overview_v1');
        $this->audit($u['username'], 'ALARM_ACK', "ACK alarm #{$id} from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function clearAlarm(Request $req, int $id)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        $u = $this->currentUser($req);
        if (!$req->boolean('legacy')) return response()->json(['error'=>'Current DB observations are read-only.'], 409);
        DB::table('bms_alarms')->where('id', $id)->update([
            'status' => 'CLEARED',
            'end_ts' => (int) (microtime(true) * 1000),
        ]);
        $this->audit($u['username'], 'ALARM_CLEAR', "Manual clear alarm #{$id} from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function getSettings(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin'])) return $deny;

        $rows = DB::table('bms_settings')->pluck('value', 'key')->all();
        if (!empty($rows['telegram_token'])) {
            $rows['telegram_token'] = '********';
        }
        return response()->json($rows);
    }

    public function saveSettings(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin'])) return $deny;

        foreach (['alarm_delay_s', 'offline_s', 'lowbatt_pct', 'escalation_min', 'telegram_token', 'telegram_chat_id', 'whatsapp_url', 'whatsapp_token', 'whatsapp_to', 'email_to'] as $k) {
            if ($req->has($k)) {
                $val = (string) $req->input($k);
                if (in_array($k, ['telegram_token', 'whatsapp_token'], true) && $val === '********') {
                    continue;
                }
                DB::table('bms_settings')->updateOrInsert(['key' => $k], ['value' => $val]);
            }
        }
        $this->audit($this->currentUser($req)['username'], 'SETTINGS_CHANGE', "Updated system settings from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function testNotification(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        $ch = in_array($req->input('channel'), ['telegram', 'email', 'whatsapp'], true) ? $req->input('channel') : 'telegram';
        $msg = "[TEST BMS] Notifikasi uji coba dari PT Oneject BMS (" . now('Asia/Jakarta')->format('Y-m-d H:i:s') . " WIB)";
        $res = AlarmNotifier::dispatch('[TEST] PT Oneject BMS Alert', $msg, null, $ch);
        return response()->json(['ok' => true, 'channel' => $ch, 'status' => $res[$ch] ?? 'UNKNOWN']);
    }

    public function notifications(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['datalog', 'manage_users'])) return $deny;
        return response()->json(
            DB::table('bms_notifications')->orderByDesc('ts')->limit(60)->get()
        );
    }

    public function auditLogs(Request $req)
    {
        if ($deny = $this->authorizeAnyPermission($req, ['datalog', 'manage_users'])) return $deny;
        $rows = DB::table('bms_audit_logs')->orderByDesc('ts')->limit(60)->get()->map(fn($r) => [
            'ts' => $r->ts,
            'user' => $r->username,
            'action' => $r->action,
            'detail' => $r->detail,
        ]);
        return response()->json($rows);
    }

    public function users(Request $req)
    {
        if ($deny = $this->authorizePermission($req, 'manage_users')) return $deny;

        $rows = DB::table('bms_accounts')
            ->select('username', 'name', 'role', 'permissions', 'is_active')
            ->orderBy('username')
            ->get()
            ->map(function ($a) {
                $norm = BmsPermissions::normalizeRole($a->role);
                return [
                    'username' => $a->username,
                    'name' => $a->name,
                    'role' => $norm,
                    'role_label' => BmsPermissions::roleLabel($norm),
                    'permissions' => BmsPermissions::resolve($norm, $a->permissions ?? null),
                    'is_active' => $a->is_active ?? true,
                ];
            });

        return response()->json([
            'accounts' => $rows,
            'catalog' => BmsPermissions::ALL,
            'presets' => BmsPermissions::ROLE_PRESETS,
        ]);
    }

    public function saveUser(Request $req)
    {
        if ($deny = $this->authorizePermission($req, 'manage_users')) return $deny;

        $uname = strtolower(trim((string) $req->input('username', '')));
        $exists = DB::table('bms_accounts')->where('username', $uname)->exists();

        $validated = $req->validate([
            'username' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'name' => 'required|string|min:2|max:100',
            'role' => 'required|string|max:40',
            'password' => $exists ? 'nullable|string|min:6|max:128' : 'required|string|min:6|max:128',
            'permissions' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $normRole = BmsPermissions::normalizeRole($validated['role']);
        $allowedKeys = array_keys(BmsPermissions::ALL);
        $perms = $normRole === 'it_eng'
            ? $allowedKeys
            : array_values(array_intersect($validated['permissions'] ?? BmsPermissions::ROLE_PRESETS[$normRole]['perms'] ?? ['overview'], $allowedKeys));

        $payload = [
            'name' => trim($validated['name']),
            'role' => $normRole,
            'permissions' => json_encode($perms),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ];
        if (!empty($validated['password'])) {
            $payload['password_hash'] = Hash::make($validated['password']);
        }

        DB::table('bms_accounts')->updateOrInsert(['username' => $uname], $payload);
        $this->audit($this->currentUser($req)['username'], 'USER_SAVE', "Saved account {$uname} ({$normRole}, " . count($perms) . " perms) from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function deleteUser(Request $req, string $username)
    {
        if ($deny = $this->authorizePermission($req, 'manage_users')) return $deny;
        $target = strtolower(trim($username));
        if ($target === $this->currentUser($req)['username'] || $target === 'iteng') {
            return response()->json(['error' => 'Tidak dapat menghapus akun IT-Eng yang sedang aktif.'], 422);
        }
        DB::table('bms_accounts')->where('username', $target)->delete();
        $this->audit($this->currentUser($req)['username'], 'USER_DELETE', "Deleted account {$target} from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function aiSummary(Request $req)
    {
        if ($deny = $this->authorizePermission($req, 'ai_summary')) return $deny;

        $question = trim((string) $req->input('prompt', 'Ringkas kondisi suhu, RH, air, dan energi plant PT Oneject hari ini untuk laporan manajemen.'));
        if ($question === '') {
            $question = 'Ringkas kondisi suhu, RH, air, dan energi plant PT Oneject hari ini untuk laporan manajemen.';
        }

        // 1. Gather Temp & RH (live MONITORING_BB1 with safe fallback to local bms_readings)
        $lines = [];
        $onlineCount = 0;
        $totalRooms = 0;
        try {
            $p = Cache::remember('monitoring_bb1_overview_v1', 3, fn() => (new MonitoringBb1())->overview());
            $onlineCount = (int) ($p['onlineCount'] ?? 0);
            if ($onlineCount === 0) throw new \RuntimeException('No live MONITORING_BB1 data');
            $totalRooms = count($p['rooms'] ?? []);
            foreach ($p['rooms'] ?? [] as $r) {
                $lines[] = '- ' . $r['floor'] . 'F ' . $r['name'] . ': ' . ($r['temp'] ?? '--') . '°C / ' . ($r['rh'] ?? '--') . '% RH (' . $r['status'] . ')';
            }
        } catch (\Throwable $e) {
            $rooms = DB::table('bms_rooms')->orderBy('sort_order')->get();
            $latest = DB::select("SELECT DISTINCT ON (room_id) room_id, temp, rh FROM bms_readings ORDER BY room_id, ts DESC");
            $lMap = [];
            foreach ($latest as $lr) $lMap[$lr->room_id] = $lr;
            $totalRooms = $rooms->count();
            foreach ($rooms as $r) {
                $L = $lMap[$r->id] ?? null;
                if ($L) $onlineCount++;
                $lines[] = '- ' . $r->floor . 'F ' . $r->name . ': ' . ($L ? "{$L->temp}°C / {$L->rh}% RH" : '--');
            }
        }

        // 2. Gather Water Usage & Energy snapshots (read-only from local bms_oji)
        $monthStart = now('Asia/Jakarta')->startOfMonth()->toDateString();
        $waterInlet = round((float) DB::table('water_logs')->whereIn('meter_id', ['MTR-04', 'MTR-07'])->where('log_date', '>=', $monthStart)->sum('usage_m3'), 2);
        $energyGrid = round((float) DB::table('energy_daily_logs')->whereIn('meter_id', ['LVMDP1', 'LVMDP2'])->where('log_date', '>=', $monthStart)->sum('usage_kwh'), 0);
        $energyPlts = round((float) DB::table('energy_daily_logs')->where('meter_id', 'PLTS')->where('log_date', '>=', $monthStart)->sum('usage_kwh'), 0);

        $context = "Waktu: " . now('Asia/Jakarta')->format('d M Y H:i') . " WIB\n"
            . "Area Suhu & RH ({$onlineCount}/{$totalRooms} aktif):\n" . implode("\n", $lines) . "\n\n"
            . "Water Usage Bulan Ini (Inlet Kawasan + OJI): {$waterInlet} m3\n"
            . "Energy Bulan Ini: PLN Grid {$energyGrid} kWh | PLTS Solar {$energyPlts} kWh";

        // 3. Call Gemini API via config/services.php (works cleanly with php artisan config:cache!)
        $apiKey = trim((string) config('services.gemini.key', ''));
        $model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';
        if ($apiKey !== '') {
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
                $sys = "Anda adalah asisten Engineering BMS PT Oneject Indonesia. Jawab dalam Bahasa Indonesia yang ringkas, terstruktur (bullet poin), akurat sesuai data, tanpa mengarang angka.";
                $http = Http::timeout(25)
                    ->withHeaders(['x-goog-api-key' => $apiKey, 'Content-Type' => 'application/json']);
                $ca = 'C:/laragon/etc/ssl/cacert.pem';
                if (is_file($ca)) $http = $http->withOptions(['verify' => $ca]);
                $resp = $http->post($endpoint, [
                    'contents' => [[
                        'parts' => [['text' => "{$sys}\n\nDATA PLANT SAAT INI:\n{$context}\n\nPERTANYAAN USER:\n{$question}"]],
                    ]],
                ]);
                if ($resp->successful()) {
                    $text = data_get($resp->json(), 'candidates.0.content.parts.0.text');
                    if (is_string($text) && trim($text) !== '') {
                        return response()->json([
                            'source' => 'gemini',
                            'model' => $model,
                            'generated_at' => now('Asia/Jakarta')->format('d M Y H:i:s') . ' WIB',
                            'summary' => trim($text),
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                // Fall back cleanly to local analytics below
            }
        }

        return response()->json([
            'source' => 'local_analytics',
            'model' => 'Local BMS Analytics (Gemini belum aktif / offline)',
            'generated_at' => now('Asia/Jakarta')->format('d M Y H:i:s') . ' WIB',
            'summary' => "### Ringkasan Plant PT Oneject\n{$context}\n\n*(Isi GEMINI_API_KEY di .env lalu jalankan `php artisan config:cache` untuk mengaktifkan analisis AI Gemini.)*",
        ]);
    }

    public function report(Request $req)
    {
        if ($deny = $this->authorizePermission($req, 'reports')) return $deny;
        $hours = max(1, (int) $req->query('hours', 24));
        $nowMs = (int) round(microtime(true) * 1000);
        $to = $req->filled('to') ? (int) $req->query('to') : $nowMs;
        $from = $req->filled('from') ? (int) $req->query('from') : ($to - $hours * 3600 * 1000);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $rawType = (string) $req->query('type', 'env');
        $type = in_array($rawType, ['env', 'raw', 'alarm'], true) ? $rawType : 'env';
        $roomFilter = trim((string) $req->query('rooms', 'all'));
        $filterRoom = ($roomFilter !== '' && $roomFilter !== 'all');

        if ($to - $from > 31 * 86400000) return response()->json(['error'=>'Maximum real-data report period is 31 days.'],422);
        try {
            [$cols,$rows]=(new MonitoringBb1())->report($type,$from,$to,$roomFilter);
        } catch (\Throwable $e) {
            return response()->json(['error'=>'MONITORING_BB1 report unavailable.'],503);
        }

        if ($req->query('format') === 'csv') {
            $sanitizeCsv = static function ($v): string {
                $s = str_replace(["\r", "\n"], ' ', (string) ($v ?? ''));
                if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
                    $s = "'" . $s;
                }
                if (str_contains($s, ',') || str_contains($s, '"')) {
                    $s = '"' . str_replace('"', '""', $s) . '"';
                }
                return $s;
            };
            // "sep=," instructs Microsoft Excel to auto-split columns cleanly on EVERY Windows locale (US & ID)!
            $lines = ['sep=,', implode(',', $cols)];
            foreach ($rows as $row) {
                $arr = (array) $row;
                $lines[] = implode(',', array_map(fn($c) => $sanitizeCsv($arr[$c] ?? ''), $cols));
            }
            return response("\xEF\xBB\xBF" . implode("\r\n", $lines), 200, [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="Oneject_BMS_' . $type . '.csv"',
            ]);
        }
        return response()->json(['columns' => $cols, 'rows' => $rows, 'from' => $from, 'to' => $to, 'by' => $this->currentUser($req)['name'], 'source'=>'MONITORING_BB1', 'alarmMode'=>'observed_only']);
    }

    public function simulate(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        return response()->json(['error'=>'Simulation is disabled in real-data mode. Source DB and PLC are read-only.'],409);
    }
}
