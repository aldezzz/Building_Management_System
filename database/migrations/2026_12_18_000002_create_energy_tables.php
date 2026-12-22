<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('energy_meters')) {
            Schema::create('energy_meters', function (Blueprint $table) {
                $table->string('id', 40)->primary();          // e.g. LVMDP1, PLTS, HVAC1_CHILLER
                $table->string('name', 100);
                $table->string('category', 30);             // main | solar | hvac | production | utility | office
                $table->string('drive_file_id', 80)->nullable();
                $table->double('last_reading_kwh')->default(0);
                $table->double('last_hourly_kw')->default(0);
                $table->timestampTz('last_recorded_at')->nullable();
                $table->boolean('is_active')->default(true);
            });
        }

        if (!Schema::hasTable('energy_daily_logs')) {
            Schema::create('energy_daily_logs', function (Blueprint $table) {
                $table->id();
                $table->date('log_date');
                $table->string('meter_id', 40);
                $table->double('start_kwh')->default(0);
                $table->double('end_kwh')->default(0);
                $table->double('usage_kwh')->default(0);
                $table->double('peak_kw')->default(0);
                $table->integer('hours_logged')->default(0);
                $table->unique(['log_date', 'meter_id']);
                $table->index('log_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('energy_daily_logs');
        Schema::dropIfExists('energy_meters');
    }
};
