<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Master resmi 62 kWh Meter — PG62 + MA62 (EM 1–EM 8, 54 Operasional [O], 8 Perawatan [M]).
 * Tidak menimpa angka kWh historis yang sudah di-import dari folder DATALOG.
 */
class EnergyEm62Seeder extends Seeder
{
    public function run(): void
    {
        $groups = [
            1 => ['name' => 'Suplai',           'cat' => 'main'],
            2 => ['name' => 'HVAC',             'cat' => 'hvac'],
            3 => ['name' => 'Injeksi & Piovan', 'cat' => 'production'],
            4 => ['name' => 'Produksi',         'cat' => 'production'],
            5 => ['name' => 'Kompresor',        'cat' => 'utility'],
            6 => ['name' => 'Kantor',           'cat' => 'office'],
            7 => ['name' => 'Steril & Numedik', 'cat' => 'production'],
            8 => ['name' => 'Utilitas',         'cat' => 'utility'],
        ];

        // [em_group, em_code, panel_id, display_name, unit_id, op_status]
        $meters = [
            // EM 1 — Suplai (4)
            [1, 'EM002', 'LVMDP1',                 'Main Panel LVMDP-1',        2,   'O'],
            [1, 'EM003', 'LVMDP2',                 'Main Panel LVMDP-2',        1,   'O'],
            [1, 'EM019', 'CUBICAL',                'Main Cubicle 20kV',         18,  'O'],
            [1, 'EM050', 'PLTS',                   'PLTS Solar Rooftop',        63,  'O'],

            // EM 2 — HVAC (21, 4 M)
            [2, 'EM005', 'panel_hvac',             'Panel HVAC Utama',          4,   'O'],
            [2, 'EM006', 'HVAC1_CHILLER',          'HVAC-1 Chiller',            5,   'O'],
            [2, 'EM007', 'HVAC1_HEATER_AHU3',      'HVAC-1 Heater AHU 3',       6,   'O'],
            [2, 'EM011', 'HVAC2_CHILLER_PUMP',     'HVAC-2 Chiller Pump',       10,  'M'],
            [2, 'EM012', 'HVAC2_CHILLER',          'HVAC-2 Chiller',            11,  'O'],
            [2, 'EM013', 'HVAC1_CHILLER_PUMP',     'HVAC-1 Chiller Pump',       12,  'M'],
            [2, 'EM014', 'HVAC1_HEATER_AHU1',      'HVAC-1 Heater AHU 1',       13,  'O'],
            [2, 'EM015', 'HVAC1_HEATER_AHU2',      'HVAC-1 Heater AHU 2',       14,  'O'],
            [2, 'EM020', 'HVAC3_CHILLER',          'HVAC-3 Chiller',            19,  'O'],
            [2, 'EM021', 'HVAC3_FAN_AHU1',         'HVAC-3 Fan AHU 1',          20,  'O'],
            [2, 'EM023', 'HVAC3_FAN_AHU2',         'HVAC-3 Fan AHU 2',          22,  'O'],
            [2, 'EM024', 'HVAC1_FAN_AHU1',         'HVAC-1 Fan AHU 1',          23,  'O'],
            [2, 'EM025', 'HVAC1_FAN_AHU2',         'HVAC-1 Fan AHU 2',          24,  'O'],
            [2, 'EM026', 'HVAC1_FAN_AHU3',         'HVAC-1 Fan AHU 3',          25,  'O'],
            [2, 'EM027', 'HVAC3_HEATER_AHU1',      'HVAC-3 Heater AHU 1',       26,  'M'],
            [2, 'EM028', 'HVAC3_HEATER_AHU2',      'HVAC-3 Heater AHU 2',       27,  'O'],
            [2, 'EM030', 'HVAC3_HEATER_AHU3',      'HVAC-3 Heater AHU 3',       29,  'O'],
            [2, 'EM031', 'HVAC3_FAN_AHU3',         'HVAC-3 Fan AHU 3',          30,  'O'],
            [2, 'EM032', 'HVAC3_CHILLER_PUMP',     'HVAC-3 Chiller Pump',       31,  'M'],
            [2, 'EM036', 'HVAC2_FAN_AHU_IVD',      'HVAC-2 Fan AHU IVD',        35,  'O'],
            [2, 'EM068', 'ahu_dializer_outdoor',   'AHU Dialyzer Outdoor',      67,  'O'],

            // EM 3 — Injeksi & Piovan (10, 3 M)
            [3, 'EM008', 'INJECTION1',             'Injection Molding #1',      7,   'O'],
            [3, 'EM009', 'INJECTION2',             'Injection Molding #2',      8,   'O'],
            [3, 'EM034', 'INJECTION3',             'Injection Molding #3',      33,  'O'],
            [3, 'EM035', 'INJECTION4',             'Injection Molding #4',      34,  'O'],
            [3, 'EM037', 'CHILLER_PIOVAN_1',       'Chiller Piovan #1',         36,  'O'],
            [3, 'EM038', 'CHILLER_PIOVAN_2',       'Chiller Piovan #2',         37,  'M'],
            [3, 'EM039', 'CHILLER_PIOVAN_3',       'Chiller Piovan #3',         38,  'M'],
            [3, 'EM040', 'CHILLER_PIOVAN_4',       'Chiller Piovan #4',         39,  'M'],
            [3, 'EM041', 'SDP_PIOVAN_1',           'SDP Piovan #1',             40,  'O'],
            [3, 'EM047', 'SDP_PIOVAN_2',           'SDP Piovan #2',             46,  'O'],

            // EM 4 — Produksi (9, 1 M)
            [4, 'EM051', 'blisterpacking_phase_1', 'Blister Packing Phase 1',   50,  'O'],
            [4, 'EM052', 'assy_needle_phase_1',    'Assy Needle Phase 1',       51,  'O'],
            [4, 'EM053', 'assy_syringe_phase_1',   'Assy Syringe Phase 1',      52,  'O'],
            [4, 'EM054', 'blisterpacking_phase_2', 'Blister Packing Phase 2',   53,  'O'],
            [4, 'EM056', 'assy_needle_phase_2',    'Assy Needle Phase 2',       55,  'O'],
            [4, 'EM057', 'assy_syringe_phase_2',   'Assy Syringe Phase 2',      56,  'O'],
            [4, 'EM058', 'WIP',                    'WIP Area',                  57,  'M'],
            [4, 'EM059', 'assy_wego',              'Assy Wego',                 58,  'O'],
            [4, 'EM066', 'Wego',                   'Wego Line',                 65,  'O'],

            // EM 5 — Kompresor (5)
            [5, 'EM016', 'COMPRESSOR1',            'Air Compressor #1',         15,  'O'],
            [5, 'EM017', 'COMPRESSOR3',            'Air Compressor #3',         16,  'O'],
            [5, 'EM049', 'COMPRESSOR2',            'Air Compressor #2',         48,  'O'],
            [5, 'EM065', 'COMPRESSOR4',            'Air Compressor #4',         1,   'O'],
            [5, 'EM067', 'COMPRESSOR5',            'Air Compressor #5',         66,  'O'],

            // EM 6 — Kantor (3)
            [6, 'EM022', 'SDP-KANTOR-1',           'Office Panel SDP-1',        21,  'O'],
            [6, 'EM033', 'SDP-KANTOR-2',           'Office Panel SDP-2',        32,  'O'],
            [6, 'EM055', 'SKY_BRIDGE',             'Skybridge Office',          54,  'O'],

            // EM 7 — Steril & Numedik (4)
            [7, 'EM004', 'EBEAM',                  'E-Beam Sterilization',      3,   'O'],
            [7, 'EM029', 'ETO',                    'ETO Sterilization',         28,  'O'],
            [7, 'EM044', 'NUMEDIK_PP',             'Numedik PP',                43,  'O'],
            [7, 'EM045', 'NUMEDIK_HVAC',           'Numedik HVAC',              44,  'O'],

            // EM 8 — Utilitas (6)
            [8, 'EM010', 'XRAY',                   'X-Ray Utility',             1,   'O'],
            [8, 'EM018', 'BOILER',                 'Steam Boiler Utility',      17,  'O'],
            [8, 'EM042', 'UB',                     'UB / Utility Building',     41,  'O'],
            [8, 'EM043', 'BB_1',                   'Blood Bag Line 1',          42,  'O'],
            [8, 'EM046', 'BB_2',                   'Blood Bag Line 2',          255, 'O'],
            [8, 'EM061', 'DAILIZER',               'Dialyzer Panel',            60,  'O'],
        ];

        foreach ($meters as [$grp, $code, $id, $name, $unitId, $status]) {
            $g = $groups[$grp];
            $cat = $id === 'PLTS' ? 'solar' : $g['cat'];
            $exists = DB::table('energy_meters')->where('id', $id)->exists();
            if ($exists) {
                DB::table('energy_meters')->where('id', $id)->update([
                    'name'          => $name,
                    'category'      => $cat,
                    'em_group'      => $grp,
                    'em_group_name' => $g['name'],
                    'em_code'       => $code,
                    'unit_id'       => $unitId,
                    'op_status'     => $status,
                    'is_active'     => $status === 'O',
                ]);
            } else {
                DB::table('energy_meters')->insert([
                    'id'               => $id,
                    'name'             => $name,
                    'category'         => $cat,
                    'em_group'         => $grp,
                    'em_group_name'    => $g['name'],
                    'em_code'          => $code,
                    'unit_id'          => $unitId,
                    'op_status'        => $status,
                    'last_reading_kwh' => 0,
                    'last_hourly_kw'   => 0,
                    'is_active'        => $status === 'O',
                ]);
            }
        }

        $this->command?->info('Seeded ' . count($meters) . ' official PG62/MA62 energy meters (54 O, 8 M).');
    }
}
