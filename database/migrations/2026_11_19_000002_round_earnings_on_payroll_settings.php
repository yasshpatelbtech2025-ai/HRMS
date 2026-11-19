<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll: round each earning (basic, HRA, conveyance, bonus) to the rupee, as the
 * RPSPL, PepsiCo and PI sheets do with =ROUND(rate × payable days, 0). Overtime stays exact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->boolean('round_earnings')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('round_earnings');
        });
    }
};
