<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('water_meters')) {
            Schema::create('water_meters', function (Blueprint $table) {
                $table->string('id', 20)->primary(); // MTR-01 .. MTR-07
                $table->string('name', 80);
                $table->string('serial_no', 60)->nullable();
                $table->string('brand', 40)->nullable();
                $table->string('meter_type', 20)->default('submeter'); // inlet | submeter
                $table->double('initial_reading')->default(0);
                $table->double('daily_limit_m3')->default(100);
                $table->boolean('is_active')->default(true);
                $table->string('area_note', 160)->nullable();
            });
        }

        if (!Schema::hasTable('water_logs')) {
            Schema::create('water_logs', function (Blueprint $table) {
                $table->id();
                $table->string('log_code', 32)->unique();
                $table->timestampTz('recorded_at');
                $table->date('log_date');
                $table->string('shift', 20)->default('Shift 3');
                $table->string('meter_id', 20);
                $table->double('reading_m3');
                $table->double('prev_reading_m3');
                $table->double('usage_m3');
                $table->string('validation_status', 40)->default('OK');
                $table->string('officer_username', 50)->nullable();
                $table->string('officer_name', 100);
                $table->string('photo_path', 255)->nullable();
                $table->text('notes')->nullable();
                $table->index(['meter_id', 'log_date']);
                $table->index('log_date');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('water_logs');
        Schema::dropIfExists('water_meters');
    }
};
