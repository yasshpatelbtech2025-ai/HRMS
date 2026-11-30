<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A position's skill category under the Minimum Wages Act (SK / SSK / USK / HSK), as on the TOESL wages sheet.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->string('skill_category', 3)->nullable()->after('minimum_wage');
        });
    }

    public function down(): void
    {
        Schema::table('positions', function (Blueprint $table) {
            $table->dropColumn('skill_category');
        });
    }
};
