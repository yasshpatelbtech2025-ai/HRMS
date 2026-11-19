<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll: round the overtime and PH present hourly rates to the rupee before multiplying
 * by the hours, as the Grasim sheet does (=ROUND(per day ÷ 8 × 2, 0)).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->boolean('round_ot_rate')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('round_ot_rate');
        });
    }
};
