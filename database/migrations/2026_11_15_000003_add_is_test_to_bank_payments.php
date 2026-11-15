<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Test bank files: made and downloadable like real ones, but nothing is marked paid or locked. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_payments', function (Blueprint $table) {
            $table->boolean('is_test')->default(false)->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('bank_payments', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
