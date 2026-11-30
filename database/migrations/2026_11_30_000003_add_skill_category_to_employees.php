<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// An employee's category under the Minimum Wages Act: SK (Skilled), SSK (Semi-Skilled) or USK (Unskilled).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('skill_category', 3)->nullable()->after('position_id');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('skill_category');
        });
    }
};
