<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('energy_meters', function (Blueprint $table) {
            if (!Schema::hasColumn('energy_meters', 'em_group'))      $table->smallInteger('em_group')->default(8);
            if (!Schema::hasColumn('energy_meters', 'em_group_name')) $table->string('em_group_name', 40)->default('Utilitas');
            if (!Schema::hasColumn('energy_meters', 'em_code'))       $table->string('em_code', 16)->nullable();
            if (!Schema::hasColumn('energy_meters', 'unit_id'))       $table->smallInteger('unit_id')->nullable();
            if (!Schema::hasColumn('energy_meters', 'op_status'))     $table->string('op_status', 4)->default('O'); // O | M
            if (!Schema::hasColumn('energy_meters', 'current_r'))     $table->double('current_r')->nullable();
            if (!Schema::hasColumn('energy_meters', 'current_s'))     $table->double('current_s')->nullable();
            if (!Schema::hasColumn('energy_meters', 'current_t'))     $table->double('current_t')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('energy_meters', function (Blueprint $table) {
            foreach (['em_group', 'em_group_name', 'em_code', 'unit_id', 'op_status', 'current_r', 'current_s', 'current_t'] as $c) {
                if (Schema::hasColumn('energy_meters', $c)) $table->dropColumn($c);
            }
        });
    }
};
