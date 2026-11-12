<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a company pays a public holiday worked: the present day and 8 hours'
 * overtime (ot), or two present days (double).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('holiday_work_pay', 10)->default('ot')->after('esi_effect_on');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('holiday_work_pay');
        });
    }
};
