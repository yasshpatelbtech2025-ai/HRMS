<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configs › Payroll › Pay cycle: the day a company's attendance month starts. 1 = the calendar month
 * (as before); 21 = 21st to 20th; 26 = 26th to 25th, the cycle ending in the salary month
 * (October 2026 on 26–25 is 26 Sep – 25 Oct).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('cycle_start_day')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->dropColumn('cycle_start_day');
        });
    }
};
