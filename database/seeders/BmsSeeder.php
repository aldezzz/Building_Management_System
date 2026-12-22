<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BmsSeeder extends Seeder
{
    public function run(): void
    {
        $rooms = [
            // Floor 3 — 6 Production Cleanrooms (Phase 1 Left · Phase 2 Right) — Spec: 20–26°C (Alarm ±2°C: 18–28°C)
            ['Injection_Phase_1',        'Injection Phase 1',          'cleanroom', 3, 1,  'AHU-INJ1',      23.0, 3.0, 40, 65, '2027-05-31', 'fast_rise',   'Molding P1 (live_injection_p1)',    'Inspect AHU Injection P1 cooling coil & heat load', 'Inspect AHU Injection P1 supply damper'],
            ['Injection_Phase_2',        'Injection Phase 2',          'cleanroom', 3, 2,  'AHU-INJ2',      23.0, 3.0, 40, 65, '2027-05-31', 'fast_rise',   'Molding P2 (live_injection_p2)',    'Inspect AHU Injection P2 cooling coil & heat load', 'Inspect AHU Injection P2 supply damper'],
            ['Assembly_Needle',          'Assembly Needle Phase 1',    'cleanroom', 3, 3,  'AHU-NDL1',      23.0, 3.0, 40, 65, '2027-05-31', 'fast_rise',   'Needle P1 (live_needle_p1)',        'Inspect AHU Needle P1 & verify airlock doors', 'Verify AHU Needle P1 duct sensor'],
            ['BCT_Phase_2',              'ASSY WEGO (BCT P2)',         'cleanroom', 3, 4,  'AHU ASSY WEGO', 23.0, 3.0, 40, 65, '2027-05-31', 'moderate',    'ASSY WEGO (live_bct_p2)',           'Inspect AHU ASSY WEGO filters & cooling valve', 'Adjust AHU ASSY WEGO chilled water valve'],
            ['Assembly_Syringe_Phase_1', 'Assembly Syringe Phase 1',   'cleanroom', 3, 5,  'AHU-SYR1',      23.0, 3.0, 40, 65, '2027-05-31', 'fast_rise',   'Syringe P1 (live_syringe_p1)',      'Inspect AHU Syringe P1 chilled water valve', 'Inspect AHU Syringe P1 supply damper'],
            ['Assembly_Syringe_Phase_2', 'Assembly Syringe Phase 2',   'cleanroom', 3, 6,  'AHU-SYR2',      23.0, 3.0, 40, 65, '2027-05-31', 'moderate',    'Syringe P2 (live_syringe_p2)',      'Inspect AHU Syringe P2 pre/HEPA filters', 'Throttle AHU Syringe P2 cooling valve'],

            // Floor 2 — Dialyzer, UB/HD (L1–2) & Administrative Offices
            ['Dialyzer',                 'Dialyzer',                   'cleanroom', 2, 7,  'AHU-DLZ',       23.0, 3.0, 35, 65, '2027-05-31', 'slow_cool',   'Dialyzer (live_dialyzer)',          'Inspect AHU Dialyzer OU1-3 & SCR heater', 'Step up AHU Dialyzer supply setpoint'],
            ['IV_Catheter',              'UB / HD (FCU & IVD)',        'cleanroom', 2, 8,  'AHU UB/HD',     23.0, 3.0, 40, 65, '2027-05-31', 'tight_spec',  'Ruangan UB/HD (live_ivd)',          'Inspect AHU UB/HD & dehumidifier immediately', 'Inspect AHU UB/HD reheat coil status'],
            ['Office_Lt2_A',             'Office L2 A - Mezzanine',    'office',    2, 9,  'VRV-2A',        23.0, 3.0, 40, 65, null,         'moderate',    'SONOFF Zigbee (Mezzanine)',         'Check VRV-2A indoor unit operation', 'Adjust VRV-2A wall thermostat to 23.0°C'],
            ['Ruang_Director',           'Director Office',            'office',    2, 10, 'VRV-DR',        23.0, 3.0, 40, 65, null,         'slow_drift',  'SONOFF Zigbee (Director Office)',   'Check Director Office VRV thermostat', 'Adjust Director Office thermostat to 23.0°C'],
            ['Office_Lt2_B',             'Office L2 B - Skybridge',    'office',    2, 11, 'VRV-2B',        23.0, 3.0, 40, 65, null,         'slow_drift',  'SONOFF Zigbee (Skybridge)',         'Check VRV-2B outdoor condenser unit', 'Adjust VRV-2B setpoint'],

            // Floor 1 — Blood Bag 1, 2, 3 & Office Level 1
            ['Blood_Bag',                'BB1 (ASSY & QC BB)',         'cleanroom', 1, 12, 'AHU-BB1',       23.0, 3.0, 40, 65, '2026-12-20', 'rh_sensitive','ASSY BB & QC BB (live_bb1)',        'Inspect AHU BB1 dehumidifier & cooling coil', 'Inspect AHU BB1 humidifier & damper'],
            ['Blood_Bag_2',              'BB2 (Steril & Packing Alu)', 'cleanroom', 1, 13, 'AHU-BB2',       23.0, 3.0, 40, 65, '2027-05-31', 'rh_sensitive','Steril BB & Packing Alu (live_bb2)','Inspect AHU BB2 dehumidifier & cooling coil', 'Inspect AHU BB2 humidifier & damper'],
            ['Blood_Bag_3',              'BB3 (Mixing & Filling)',     'cleanroom', 1, 14, 'AHU-BB3',       23.0, 3.0, 40, 65, '2027-05-31', 'rh_sensitive','Mixing & Filling (live_bb3)',       'Inspect AHU BB3 dehumidifier & cooling coil', 'Inspect AHU BB3 humidifier & damper'],
            ['Office_Lt1',               'Office Level 1',             'office',    1, 15, 'VRV-1A',        23.0, 3.0, 40, 68, null,         'fast_rise',   'SONOFF Zigbee (Lobby Level 1)',     'Check main lobby air curtain & AC filter', 'Adjust Level 1 AC setpoint'],
        ];

        foreach ($rooms as $r) {
            DB::table('bms_rooms')->updateOrInsert(
                ['id' => $r[0]],
                [
                    'name' => $r[1], 'area' => $r[2], 'floor' => $r[3], 'sort_order' => $r[4],
                    'ahu_unit' => $r[5], 'temp_sp' => $r[6], 'temp_tol' => $r[7],
                    'rh_min' => $r[8], 'rh_max' => $r[9], 'calibrated_until' => $r[10],
                    'thermal_profile' => $r[11], 'thermal_label' => $r[12],
                    'action_high' => $r[13], 'action_low' => $r[14],
                ]
            );
        }

        $accounts = [
            ['iteng',    'IT-Eng Administrator', 'it_eng'],
            ['manager',  'Engineering Manager',  'manager'],
            ['assmgr',   'Assistant Manager',    'assistant_manager'],
            ['sechead',  'Section Head',         'section_head'],
            ['teknisi',  'Teknisi Lapangan',     'teknisi'],
            ['qa',       'QA Compliance',        'qa'],
            ['tv',       'TV Control Display',   'tv_mode'],
        ];
        $envSeedPw = env('BMS_SEED_PASSWORD') ?: (env('APP_ENV') === 'local' ? 'oneject123' : null);
        foreach ($accounts as [$u, $n, $role]) {
            $defaultPerms = json_encode(\App\Support\BmsPermissions::ROLE_PRESETS[$role]['perms'] ?? ['overview']);
            $existing = DB::table('bms_accounts')->where('username', $u)->first();
            if ($existing) {
                if (empty($existing->permissions)) {
                    DB::table('bms_accounts')->where('username', $u)->update([
                        'role' => $role,
                        'permissions' => $defaultPerms,
                        'is_active' => true,
                    ]);
                }
                continue;
            }
            $pw = $envSeedPw ?: Str::password(16);
            DB::table('bms_accounts')->insert([
                'username' => $u,
                'name' => $n,
                'role' => $role,
                'permissions' => $defaultPerms,
                'is_active' => true,
                'password_hash' => Hash::make($pw),
            ]);
            if ($this->command) {
                $this->command->warn("[BMS SEED] Created account '{$u}' ({$role}) — initial password: {$pw}");
            }
        }
        // Normalize legacy seeded accounts if present
        DB::table('bms_accounts')->where('username', 'admin')->update(['role' => 'it_eng', 'permissions' => json_encode(\App\Support\BmsPermissions::ROLE_PRESETS['it_eng']['perms'])]);
        DB::table('bms_accounts')->where('username', 'director')->update(['role' => 'manager', 'permissions' => json_encode(\App\Support\BmsPermissions::ROLE_PRESETS['manager']['perms'])]);
        DB::table('bms_accounts')->where('username', 'engineer')->update(['role' => 'section_head', 'permissions' => json_encode(\App\Support\BmsPermissions::ROLE_PRESETS['section_head']['perms'])]);

        $settings = [
            'alarm_delay_s' => '30',
            'offline_s' => '600',
            'lowbatt_pct' => '20',
            'escalation_min' => '2',
            'telegram_token' => '',
            'telegram_chat_id' => '',
            'email_to' => 'supervisor.eng@oneject.co.id, qa@oneject.co.id',
        ];
        foreach ($settings as $k => $v) {
            DB::table('bms_settings')->updateOrInsert(['key' => $k], ['value' => $v]);
        }

        // Backfill 48 hours of realistic 10-minute telemetry if readings table is empty
        if (DB::table('bms_readings')->count() === 0) {
            $nowMs = (int) (microtime(true) * 1000);
            $stepMs = 600000; // 10 min
            $startMs = $nowMs - (48 * 3600 * 1000);
            $batch = [];

            foreach ($rooms as $idx => $r) {
                $sp = $r[6];
                $rhTarget = ($r[8] + $r[9]) / 2;
                $batt = $r[0] === 'Office_Lt2_B' ? 26 : (82 + ($idx % 15));
                for ($ts = $startMs; $ts <= $nowMs; $ts += $stepMs) {
                    $phase = ($ts / 3600000) * 0.45 + $idx;
                    $temp = round($sp + sin($phase) * 0.28 + cos($phase * 1.9) * 0.12, 1);
                    $rh = round($rhTarget + cos($phase * 0.8) * 1.8, 1);
                    $batch[] = [
                        'ts' => $ts,
                        'room_id' => $r[0],
                        'temp' => $temp,
                        'rh' => $rh,
                        'battery' => $batt,
                        'lq' => 145 + (($idx * 7) % 60),
                    ];
                    if (count($batch) >= 500) {
                        DB::table('bms_readings')->insert($batch);
                        $batch = [];
                    }
                }
            }
            if ($batch) {
                DB::table('bms_readings')->insert($batch);
            }
        }
    }
}
