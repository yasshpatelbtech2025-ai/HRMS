<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The minimum wage per day for each designation, on which the monthly
 * advance bonus is paid (Bonus % × minimum wage × 26), as on the wage
 * register. ESI is worked out on basic by default, as on the wage register.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->decimal('minimum_wage', 10, 2)->nullable()->after('details');
        });

        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('esi_effect_on', 10)->default('basic')->change();
        });
        DB::table('payroll_settings')->update(['esi_effect_on' => 'basic']);
    }

    public function down(): void
    {
        Schema::table('payroll_settings', function (Blueprint $table) {
            $table->string('esi_effect_on', 10)->default('gross')->change();
        });

        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('minimum_wage');
        });
    }
};
