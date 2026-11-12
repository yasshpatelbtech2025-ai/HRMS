<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The salaries as they were before each salary structure upload, so deleting
 * the upload puts them back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_structure_uploads', function (Blueprint $table) {
            $table->json('salaries_before')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('salary_structure_uploads', function (Blueprint $table) {
            $table->dropColumn('salaries_before');
        });
    }
};
