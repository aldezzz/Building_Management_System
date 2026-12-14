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
            ['Assembly_Syringe_Phase_1', 'Assembly Syringe Phase 1', 'cleanroom', 3, 1, 'AHU-01', 21.5, 1.5, 42, 58, '2027-05-31', 'fast_rise', 'Fast Thermal Rise (High Machine Load)', 'Inspect AHU-01 chilled water valve & molding machine heat load', 'Inspect AHU-01 supply damper (overcooling)'],
            ['Assembly_Syringe_Phase_2', 'Assembly Syringe Phase 2', 'cleanroom', 3, 2, 'AHU-02', 22.0, 2.0, 40, 60, '2027-05-31', 'moderate', 'Stable Moderate', 'Inspect AHU-02 pre/HEPA filters & cooling setpoint', 'Throttle AHU-02 chilled water valve opening'],
            ['Assembly_Needle',          'Assembly Needle',          'cleanroom', 3, 3, 'AHU-03', 21.0, 1.5, 40, 55, '2027-05-31', 'fast_rise', 'Fast Thermal Rise (High Occupancy)', 'Inspect AHU-03 & verify airlock doors are tightly closed', 'Verify AHU-03 supply duct sensor calibration'],
            ['IV_Catheter',              'IV Catheter',              'cleanroom', 2, 4, 'AHU-04', 20.5, 1.0, 42, 55, '2027-05-31', 'tight_spec', 'Tight Spec (±1.0°C Tolerance)', 'High priority: inspect AHU-04 & dehumidifier immediately', 'Inspect AHU-04 reheat coil status'],
            ['Dialyzer',                 'Dialyzer',                 'cleanroom', 2, 5, 'AHU-05', 22.5, 1.5, 45, 60, '2027-05-31', 'slow_cool', 'Slow Cooldown (High Thermal Mass)', 'Inspect AHU-05 blower belt & filters (slow recovery room)', 'Step up AHU-05 supply setpoint gradually'],
            ['Blood_Bag',                'Blood Bag',                'cleanroom', 1, 6, 'AHU-06', 21.5, 1.5, 45, 55, '2026-12-20', 'rh_sensitive', 'RH-Sensitive (Tight Humidity Spec)', 'Inspect AHU-06 dehumidifier & cooling coil', 'Inspect AHU-06 humidifier & bypass damper'],
            ['Office_Lt2_A',             'Office L2 A - Mezzanine',  'office',    2, 7, 'VRV-2A', 24.0, 2.0, 40, 65, null,         'moderate', 'Stable (Mezzanine Daytime Load)', 'Check VRV-2A indoor unit operation', 'Adjust VRV-2A wall thermostat to 24.0°C'],
            ['Ruang_Director',           'Director Office',          'office',    2, 8, 'VRV-DR', 23.0, 1.5, 42, 60, null,         'slow_drift', 'Highly Stable (Insulated)', 'Check Director Office VRV thermostat & supply louver', 'Adjust Director Office thermostat to 23.0°C'],
            ['Office_Lt1',               'Office Level 1',           'office',    1, 9, 'VRV-1A', 24.5, 2.5, 40, 68, null,         'fast_rise', 'Fast Rise (Main Lobby Entry Traffic)', 'Check main lobby air curtain & Level 1 AC filter', 'Adjust Level 1 AC setpoint'],
            ['Office_Lt2_B',             'Office L2 B - Skybridge',  'office',    2, 10,'VRV-2B', 24.0, 2.0, 40, 65, null,         'slow_drift', 'Slow Thermal Drift (Skybridge)', 'Check VRV-2B outdoor condenser unit', 'Adjust VRV-2B setpoint'],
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
            ['director', 'Executive / Director', 'director'],
            ['admin', 'IT & OT Administrator', 'admin'],
            ['engineer', 'Facility Engineer', 'engineer'],
            ['qa', 'QA Compliance Officer', 'qa'],
        ];
        $envSeedPw = env('BMS_SEED_PASSWORD');
        foreach ($accounts as [$u, $n, $role]) {
            if (DB::table('bms_accounts')->where('username', $u)->exists()) {
                continue;
            }
            $pw = $envSeedPw ?: Str::password(16);
            DB::table('bms_accounts')->insert([
                'username' => $u,
                'name' => $n,
                'role' => $role,
                'password_hash' => Hash::make($pw),
            ]);
            if ($this->command) {
                $this->command->warn("[BMS SEED] Created account '{$u}' ({$role}) — initial password: {$pw}");
            }
        }

        $settings = [
            'alarm_delay_s' => '30',
            'offline_s' => '60',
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
