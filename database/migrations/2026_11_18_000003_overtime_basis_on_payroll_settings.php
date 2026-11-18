<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll: what overtime and PH present wages are worked out on (per day basic or gross) for
 * employees without a shift of their own (a shift's own settings still apply). Grasim: overtime on gross,
 * PH present wages on basic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('ot_effect_on', 10)->default('basic');
            $table->string('ph_effect_on', 10)->default('basic');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn(['ot_effect_on', 'ph_effect_on']);
        });
    }
};
