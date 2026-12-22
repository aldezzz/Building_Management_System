<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bms_accounts', function (Blueprint $table) {
            if (!Schema::hasColumn('bms_accounts', 'permissions')) {
                $table->text('permissions')->nullable();
            }
            if (!Schema::hasColumn('bms_accounts', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('bms_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('bms_accounts', 'permissions')) {
                $table->dropColumn('permissions');
            }
            if (Schema::hasColumn('bms_accounts', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }
};
