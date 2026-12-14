<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class BmsController extends Controller
{
    private function currentUser(Request $req): array
    {
        $u = $req->session()->get('bms_user');
        if (is_array($u) && !empty($u['username']) && !empty($u['role'])) {
            return $u;
        }
        return ['username' => 'guest', 'name' => 'Executive View (Read-Only)', 'role' => 'director', 'authenticated' => false];
    }

    private function authorizeRoles(Request $req, array $allowedRoles)
    {
        $u = $this->currentUser($req);
        if (empty($u['authenticated']) || !in_array($u['role'], $allowedRoles, true)) {
            $this->audit($u['username'], 'ACCESS_DENIED', "Blocked {$req->method()} {$req->path()} from {$req->ip()}");
            return response()->json(['error' => 'Unauthorized: please sign in with an authorized account.'], 403);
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
        $offlineMs = (int) ($settings['offline_s'] ?? 60) * 1000;
        $lowBatt = (int) ($settings['lowbatt_pct'] ?? 20);

        $conds = [];
        if (($now - (int) $latest->ts) > $offlineMs) {
            $conds['OFFLINE'] = ['v' => round(($now - $latest->ts) / 1000) . 's ago', 'lim' => '≤ ' . ($offlineMs / 1000) . 's', 'sev' => 'HIGH'];
        } else {
            if ($latest->temp !== null && $latest->temp > $hi) $conds['TEMP_HIGH'] = ['v' => $latest->temp . ' °C', 'lim' => "≤ {$hi} °C", 'sev' => 'HIGH'];
            if ($latest->temp !== null && $latest->temp < $lo) $conds['TEMP_LOW']  = ['v' => $latest->temp . ' °C', 'lim' => "≥ {$lo} °C", 'sev' => 'HIGH'];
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
                }
            } elseif ($active->has($type)) {
                DB::table('bms_alarms')->where('id', $active[$type]->id)->update([
                    'status' => 'CLEARED',
                    'end_ts' => $now,
                ]);
            }
        }
    }

    public function dashboard()
    {
        return view('dashboard');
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
            return response()->json(['error' => 'Invalid username or password'], 401);
        }

        RateLimiter::clear($throttleKey);
        $user = ['username' => $acc->username, 'name' => $acc->name, 'role' => $acc->role, 'authenticated' => true];
        $req->session()->regenerate();
        $req->session()->put('bms_user', $user);
        $this->audit($acc->username, 'LOGIN', "Web portal sign-in from {$req->ip()}");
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

    public function overview(Request $req)
    {
        $now = (int) (microtime(true) * 1000);
        $since24 = $now - (24 * 3600 * 1000);
        $roomsRaw = DB::table('bms_rooms')->orderBy('sort_order')->get();
        $activeAlarms = DB::table('bms_alarms as a')
            ->join('bms_rooms as r', 'r.id', '=', 'a.room_id')
            ->select('a.*', 'a.room_id as room', 'r.name as room_name')
            ->where('a.status', 'ACTIVE')
            ->orderByDesc('a.start_ts')
            ->get();

        $recentAlarms = DB::table('bms_alarms as a')
            ->join('bms_rooms as r', 'r.id', '=', 'a.room_id')
            ->select('a.*', 'a.room_id as room', 'r.name as room_name')
            ->orderByDesc('a.start_ts')
            ->limit(10)
            ->get();

        // Latest reading per room using PostgreSQL DISTINCT ON (fast & clean!)
        $latestRows = DB::select("SELECT DISTINCT ON (room_id) room_id, ts, temp, rh, battery, lq FROM bms_readings ORDER BY room_id, ts DESC");
        $latestByRoom = [];
        foreach ($latestRows as $lr) $latestByRoom[$lr->room_id] = $lr;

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
            $needsWatch = ($status === 'NORMAL' && $margin !== null && $margin <= 0.45);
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
                'ahuLive' => ['power' => true, 'fanHz' => 50, 'scrPct' => 0, 'damperPct' => 75, 'filterDpPa' => 142, 'ou' => []],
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

        return response()->json([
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
        ]);
    }

    public function rooms()
    {
        return response()->json(DB::table('bms_rooms')->orderBy('sort_order')->get());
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
        $hours = max(1, min(720, (int) $req->query('hours', 24)));
        $to = (int) $req->query('to', microtime(true) * 1000);
        $from = (int) $req->query('from', $to - $hours * 3600 * 1000);
        $roomsParam = (string) $req->query('rooms', $req->query('room', 'all'));
        $roomIds = $roomsParam === 'all'
            ? DB::table('bms_rooms')->orderBy('sort_order')->pluck('id')->all()
            : array_values(array_filter(array_map('trim', explode(',', $roomsParam))));

        if (empty($roomIds)) {
            return response()->json(['from' => $from, 'to' => $to, 'series' => []]);
        }

        $bucketMs = $hours <= 6 ? 60000 : ($hours <= 26 ? 300000 : 1800000);
        $placeholders = implode(',', array_fill(0, count($roomIds), '?'));
        $rows = DB::select("
            SELECT room_id AS room, ((ts / ?) * ?) AS ts,
                   ROUND(AVG(temp)::numeric, 2) AS temp,
                   ROUND(AVG(rh)::numeric, 2) AS rh
            FROM bms_readings
            WHERE ts BETWEEN ? AND ? AND room_id IN ({$placeholders})
            GROUP BY room_id, (ts / ?)
            ORDER BY ts ASC
        ", array_merge([$bucketMs, $bucketMs, $from, $to], $roomIds, [$bucketMs]));

        $series = [];
        foreach ($rows as $row) {
            $series[$row->room][] = ['ts' => (int) $row->ts, 'temp' => (float) $row->temp, 'rh' => (float) $row->rh];
        }
        return response()->json(['from' => $from, 'to' => $to, 'series' => $series]);
    }

    public function alarms(Request $req)
    {
        $status = $req->query('status', 'all');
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
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer', 'qa'])) return $deny;

        $u = $this->currentUser($req);
        $note = mb_substr(trim((string) $req->input('note', 'Acknowledged')), 0, 255);
        DB::table('bms_alarms')->where('id', $id)->update([
            'ack_ts' => (int) (microtime(true) * 1000),
            'ack_by' => $u['name'],
            'ack_note' => $note,
        ]);
        $this->audit($u['username'], 'ALARM_ACK', "ACK alarm #{$id} from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function clearAlarm(Request $req, int $id)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        $u = $this->currentUser($req);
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

        foreach (['alarm_delay_s', 'offline_s', 'lowbatt_pct', 'escalation_min', 'telegram_token', 'telegram_chat_id', 'email_to'] as $k) {
            if ($req->has($k)) {
                $val = (string) $req->input($k);
                if ($k === 'telegram_token' && $val === '********') {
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
        if ($deny = $this->authorizeRoles($req, ['admin'])) return $deny;

        $ch = in_array($req->input('channel'), ['telegram', 'email'], true) ? $req->input('channel') : 'telegram';
        DB::table('bms_notifications')->insert([
            'ts' => (int) (microtime(true) * 1000),
            'channel' => $ch,
            'target' => $ch === 'email' ? 'engineering@oneject.co.id' : 'Telegram Bot',
            'message' => '[TEST] BMS Notification Test',
            'status' => 'DEMO_LOG',
        ]);
        return response()->json(['ok' => true]);
    }

    public function users(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin'])) return $deny;

        return response()->json(DB::table('bms_accounts')->select('username', 'name', 'role')->get());
    }

    public function saveUser(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin'])) return $deny;

        $validated = $req->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'name' => 'required|string|min:2|max:100',
            'role' => 'required|in:director,admin,engineer,qa',
            'password' => 'required|string|min:8|max:128',
        ]);

        $uname = strtolower(trim($validated['username']));
        DB::table('bms_accounts')->updateOrInsert(
            ['username' => $uname],
            [
                'name' => trim($validated['name']),
                'role' => $validated['role'],
                'password_hash' => Hash::make($validated['password']),
            ]
        );
        $this->audit($this->currentUser($req)['username'], 'USER_SAVE', "Updated account {$uname} ({$validated['role']}) from {$req->ip()}");
        return response()->json(['ok' => true]);
    }

    public function report(Request $req)
    {
        $hours = (int) $req->query('hours', 24);
        $to = (int) $req->query('to', microtime(true) * 1000);
        $from = (int) $req->query('from', $to - $hours * 3600 * 1000);
        $type = $req->query('type') === 'alarm' ? 'alarm' : 'env';

        if ($type === 'alarm') {
            $rows = DB::select("
                SELECT a.id, r.name AS zone, a.type AS event_type, a.severity, a.value AS measured, a.lim AS spec_limit, a.status
                FROM bms_alarms a JOIN bms_rooms r ON r.id = a.room_id
                WHERE a.start_ts BETWEEN ? AND ? ORDER BY a.start_ts DESC
            ", [$from, $to]);
            $cols = ['id', 'zone', 'event_type', 'severity', 'measured', 'spec_limit', 'status'];
        } else {
            $rows = DB::select("
                SELECT r.name AS zone,
                       TO_CHAR(TO_TIMESTAMP(x.ts / 1000.0), 'YYYY-MM-DD HH24:00') AS hour,
                       ROUND(AVG(x.temp)::numeric, 2) AS temp_avg,
                       ROUND(MIN(x.temp)::numeric, 2) AS temp_min,
                       ROUND(MAX(x.temp)::numeric, 2) AS temp_max,
                       ROUND(AVG(x.rh)::numeric, 2) AS rh_avg,
                       CASE WHEN MAX(x.temp) > r.temp_sp + r.temp_tol OR MIN(x.temp) < r.temp_sp - r.temp_tol THEN 'DEVIATION' ELSE 'IN-SPEC' END AS status
                FROM bms_readings x JOIN bms_rooms r ON r.id = x.room_id
                WHERE x.ts BETWEEN ? AND ?
                GROUP BY r.id, r.name, r.sort_order, r.temp_sp, r.temp_tol, hour
                ORDER BY r.sort_order, hour DESC LIMIT 300
            ", [$from, $to]);
            $cols = ['zone', 'hour', 'temp_avg', 'temp_min', 'temp_max', 'rh_avg', 'status'];
        }

        if ($req->query('format') === 'csv') {
            $sanitizeCsv = static function ($v): string {
                $s = str_replace(["\r", "\n", ';'], ' ', (string) ($v ?? ''));
                if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t"], true)) {
                    $s = "'" . $s;
                }
                return $s;
            };
            $lines = [implode(';', $cols)];
            foreach ($rows as $row) {
                $arr = (array) $row;
                $lines[] = implode(';', array_map(fn($c) => $sanitizeCsv($arr[$c] ?? ''), $cols));
            }
            return response("\xEF\xBB\xBF" . implode("\r\n", $lines), 200, [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="Oneject_BMS_' . $type . '.csv"',
            ]);
        }
        return response()->json(['columns' => $cols, 'rows' => $rows, 'from' => $from, 'to' => $to, 'by' => $this->currentUser($req)['name']]);
    }

    public function simulate(Request $req)
    {
        if ($deny = $this->authorizeRoles($req, ['admin', 'engineer'])) return $deny;

        $scenario = (string) $req->input('scenario', 'normal');
        $roomParam = (string) $req->input('room', 'all');
        $settings = DB::table('bms_settings')->pluck('value', 'key')->all();
        $targets = $roomParam === 'all'
            ? DB::table('bms_rooms')->get()
            : DB::table('bms_rooms')->where('id', $roomParam)->get();

        $now = (int) (microtime(true) * 1000);
        foreach ($targets as $r) {
            $temp = (float) $r->temp_sp;
            $rh = round(($r->rh_min + $r->rh_max) / 2, 1);
            $batt = $r->id === 'Office_Lt2_B' ? 26 : 88;
            $ts = $now;

            if ($scenario === 'drift' || $scenario === 'temp_high') $temp = round($r->temp_sp + $r->temp_tol + 1.6, 1);
            elseif ($scenario === 'temp_low') $temp = round($r->temp_sp - $r->temp_tol - 1.6, 1);
            elseif ($scenario === 'rh_high') $rh = round($r->rh_max + 6.5, 1);
            elseif ($scenario === 'rh_low') $rh = round($r->rh_min - 6.5, 1);
            elseif ($scenario === 'lowbatt') $batt = 12;
            elseif ($scenario === 'offline') $ts = $now - (((int) ($settings['offline_s'] ?? 60) + 15) * 1000);

            DB::table('bms_readings')->insert([
                'ts' => $ts, 'room_id' => $r->id, 'temp' => $temp, 'rh' => $rh, 'battery' => $batt, 'lq' => 175,
            ]);
            $this->evaluateRoom($r, (object) ['ts' => $ts, 'temp' => $temp, 'rh' => $rh, 'battery' => $batt], $settings);
        }

        $this->audit($this->currentUser($req)['username'], 'SIMULATION', "{$scenario} → {$roomParam}");
        return response()->json(['ok' => true, 'scenario' => $scenario, 'room' => $roomParam]);
    }
}
