<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EnergySeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/energy_dec2026.json');
        if (!is_file($path)) {
            $this->command?->warn('energy_dec2026.json not found, skip.');
            return;
        }
        $data = json_decode(file_get_contents($path), true);

        foreach ($data['meters'] as $m) {
            DB::table('energy_meters')->updateOrInsert(['id' => $m['id']], [
                'name'             => $m['name'],
                'category'         => $m['category'],
                'drive_file_id'    => $m['drive_file_id'] ?? null,
                'last_reading_kwh' => $m['last_reading_kwh'],
                'last_hourly_kw'   => $m['last_hourly_kw'],
                'last_recorded_at' => $m['last_recorded_at'] ? $m['last_recorded_at'] . '+07' : null,
                'is_active'        => true,
            ]);
        }

        foreach ($data['daily'] as $d) {
            DB::table('energy_daily_logs')->updateOrInsert(
                ['log_date' => $d['log_date'], 'meter_id' => $d['meter_id']],
                [
                    'start_kwh'    => $d['start_kwh'],
                    'end_kwh'      => $d['end_kwh'],
                    'usage_kwh'    => $d['usage_kwh'],
                    'peak_kw'      => $d['peak_kw'],
                    'hours_logged' => $d['hours_logged'],
                ]
            );
        }

        $this->command?->info(count($data['meters']) . ' energy meters, ' . count($data['daily']) . ' daily rows seeded.');
    }
}
