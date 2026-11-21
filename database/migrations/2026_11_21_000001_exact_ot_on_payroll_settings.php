<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll: on the wage register, pay overtime at the exact rate (Basic + DA ÷ 26 ÷ 8 × 2, not rounded)
 * as the Songwon sheet does; Amneal's sheet rounds the rate to the rupee (the default).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->boolean('exact_ot')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('exact_ot');
        });
    }
};
