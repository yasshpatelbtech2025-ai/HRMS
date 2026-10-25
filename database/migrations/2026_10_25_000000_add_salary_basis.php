<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll › Salary basis: a company pays by the month or by the
 * day, and its employees follow that unless their own pay frequency is set
 * (the per-employee override). Every company starts on monthly, so the
 * employees already on monthly follow it and the rest keep their own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('salary_basis', 10)->default('monthly')->after('calculation_method');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('follows_company_basis')->default(true)->after('pay_frequency');
        });

        DB::table('employees')->where('pay_frequency', '!=', 'monthly')->update(['follows_company_basis' => false]);
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('follows_company_basis');
        });

        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('salary_basis');
        });
    }
};
