<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll: on the wage register, round the month's wages (a ROUND OFF line) and the net pay to the
 * rupee, as the Amneal and Songwon sheets do (the default), or keep paise, as the Daramic sheet does.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->boolean('round_wages')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('round_wages');
        });
    }
};