<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Migrasi data AppSheet "Daily Water Usage Monitoring" (Water_Usage_Rekap.xlsx)
 * -> tabel water_meters + water_logs (PostgreSQL bms_oji).
 * Idempotent: aman dijalankan berulang (upsert by id / log_code).
 */
class WaterUsageSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/water_usage_dec2026.json');
        if (!is_file($path)) {
            $this->command?->warn('water_usage_dec2026.json not found, skip.');
            return;
        }
        $data = json_decode(file_get_contents($path), true);

        $inlets = ['MTR-04', 'MTR-07'];
        foreach ($data['meters'] as $m) {
            DB::table('water_meters')->updateOrInsert(['id' => $m[0]], [
                'name'            => $m[1],
                'serial_no'       => $m[2],
                'brand'           => $m[3],
                'meter_type'      => in_array($m[0], $inlets, true) ? 'inlet' : 'submeter',
                'initial_reading' => (float) $m[4],
                'daily_limit_m3'  => (float) $m[5],
                'is_active'       => strtolower((string) $m[6]) === 'aktif',
                'area_note'       => $m[7],
            ]);
        }

        foreach ($data['logs'] as $l) {
            $status = $l['validation_status'] === 'Valid' ? 'OK' : $l['validation_status'];
            DB::table('water_logs')->updateOrInsert(['log_code' => $l['log_code']], [
                'recorded_at'       => ($l['recorded_at'] ?? $l['log_date'] . ' 23:00:00') . '+07',
                'log_date'          => $l['log_date'],
                'shift'             => $l['shift'],
                'meter_id'          => $l['meter_id'],
                'reading_m3'        => $l['reading_m3'],
                'prev_reading_m3'   => $l['prev_reading_m3'],
                'usage_m3'          => round($l['usage_m3'], 3),
                'validation_status' => $status,
                'officer_username'  => null,
                'officer_name'      => $l['officer_name'],
                'photo_path'        => null,
                'notes'             => $l['notes'],
            ]);
        }

        $this->command?->info(count($data['meters']) . ' meters, ' . count($data['logs']) . ' logs seeded.');
    }
}
