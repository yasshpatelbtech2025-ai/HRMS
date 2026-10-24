<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll › Salary calculation method: "standard", or the
 * "wage_register" kept for Amneal (Form 17). The wage register pays the
 * monthly advance bonus on each designation's minimum wage per day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('calculation_method', 20)->default('standard')->after('salary_structure');
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->decimal('minimum_wage', 10, 2)->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('minimum_wage');
        });

        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('calculation_method');
        });
    }
};
