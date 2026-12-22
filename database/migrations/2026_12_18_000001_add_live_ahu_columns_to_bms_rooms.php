<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bms_rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('bms_rooms', 'ahu_inverter'))  $table->double('ahu_inverter')->nullable();
            if (!Schema::hasColumn('bms_rooms', 'ahu_scr'))       $table->double('ahu_scr')->nullable();
            if (!Schema::hasColumn('bms_rooms', 'ahu_motorized')) $table->double('ahu_motorized')->nullable();
            if (!Schema::hasColumn('bms_rooms', 'ahu_suhu_sv'))   $table->double('ahu_suhu_sv')->nullable();
            if (!Schema::hasColumn('bms_rooms', 'ahu_rh_sv'))     $table->double('ahu_rh_sv')->nullable();
        });

        // Fix false alarm on BB2 (Steril & Packing Alu): normal operating RH ~33-55%, Temp 20-26°C
        DB::table('bms_rooms')->where('id', 'Blood_Bag_2')->update([
            'temp_sp'  => 23.0,
            'temp_tol' => 3.0,
            'rh_min'   => 30.0,
            'rh_max'   => 65.0,
        ]);

        // Clear stale false alarms on BB2
        DB::table('bms_alarms')
            ->where('room_id', 'Blood_Bag_2')
            ->where('status', 'ACTIVE')
            ->update([
                'status' => 'CLEARED',
                'end_ts' => (int) (microtime(true) * 1000),
            ]);
    }

    public function down(): void
    {
        Schema::table('bms_rooms', function (Blueprint $table) {
            foreach (['ahu_inverter', 'ahu_scr', 'ahu_motorized', 'ahu_suhu_sv', 'ahu_rh_sv'] as $col) {
                if (Schema::hasColumn('bms_rooms', $col)) $table->dropColumn($col);
            }
        });
    }
};
