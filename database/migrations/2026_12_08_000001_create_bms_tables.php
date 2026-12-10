<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bms_rooms', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('name', 120);
            $table->string('area', 32); // cleanroom | office
            $table->smallInteger('floor')->default(1);
            $table->smallInteger('sort_order')->default(1);
            $table->string('ahu_unit', 32)->nullable();
            $table->double('temp_sp');
            $table->double('temp_tol');
            $table->double('rh_min');
            $table->double('rh_max');
            $table->date('calibrated_until')->nullable();
            $table->string('thermal_profile', 40)->default('moderate');
            $table->string('thermal_label', 120)->nullable();
            $table->string('action_high', 255)->nullable();
            $table->string('action_low', 255)->nullable();
        });

        Schema::create('bms_readings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('ts')->index(); // unix epoch ms
            $table->string('room_id', 64);
            $table->double('temp')->nullable();
            $table->double('rh')->nullable();
            $table->smallInteger('battery')->nullable();
            $table->smallInteger('lq')->nullable();

            $table->index(['room_id', 'ts']);
            $table->foreign('room_id')->references('id')->on('bms_rooms')->onDelete('cascade');
        });

        Schema::create('bms_alarms', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('room_id', 64);
            $table->string('type', 32); // TEMP_HIGH | TEMP_LOW | RH_HIGH | RH_LOW | OFFLINE | LOW_BATT
            $table->string('severity', 16); // HIGH | MEDIUM | LOW
            $table->string('value', 40);
            $table->string('lim', 40);
            $table->bigInteger('start_ts');
            $table->bigInteger('end_ts')->nullable();
            $table->bigInteger('ack_ts')->nullable();
            $table->string('ack_by', 80)->nullable();
            $table->string('ack_note', 255)->nullable();
            $table->boolean('escalated')->default(false);
            $table->string('status', 16)->default('ACTIVE'); // ACTIVE | CLEARED

            $table->index(['status', 'room_id']);
            $table->index('start_ts');
        });

        Schema::create('bms_notifications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('ts')->index();
            $table->string('channel', 24);
            $table->string('target', 160);
            $table->text('message');
            $table->string('status', 32)->default('DEMO_LOG');
        });

        Schema::create('bms_audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('ts')->index();
            $table->string('username', 64);
            $table->string('action', 64);
            $table->text('detail')->nullable();
        });

        Schema::create('bms_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
        });

        Schema::create('bms_accounts', function (Blueprint $table) {
            $table->string('username', 64)->primary();
            $table->string('name', 120);
            $table->string('role', 32); // director | admin | engineer | qa
            $table->string('password_hash', 255);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bms_accounts');
        Schema::dropIfExists('bms_settings');
        Schema::dropIfExists('bms_audit_logs');
        Schema::dropIfExists('bms_notifications');
        Schema::dropIfExists('bms_alarms');
        Schema::dropIfExists('bms_readings');
        Schema::dropIfExists('bms_rooms');
    }
};
