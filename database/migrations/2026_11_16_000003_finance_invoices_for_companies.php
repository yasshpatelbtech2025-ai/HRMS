<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Finance › Invoice is one master invoice for every company: each invoice can belong to a company. */
    public function up(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->foreignId('company_id')->nullable()->after('format')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
