<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A bank file's lines keep their own copy of each payment (name, account, amount…). A test file, or a
 * cancelled one, no longer stops its salary being generated again or deleted: the line just loses its
 * link to the old payslip. A file that stands still locks its salary (approved, so it cannot be
 * generated again, and its approval cannot be undone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_payment_lines', function (Blueprint $table) {
            $table->dropForeign(['payslip_id']);
            $table->dropForeign(['salary_sheet_id']);
        });
        Schema::table('bank_payment_lines', function (Blueprint $table) {
            $table->foreignId('payslip_id')->nullable()->change();
            $table->foreignId('salary_sheet_id')->nullable()->change();
            $table->foreign('payslip_id')->references('id')->on('payslips')->nullOnDelete();
            $table->foreign('salary_sheet_id')->references('id')->on('salary_sheets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bank_payment_lines', function (Blueprint $table) {
            $table->dropForeign(['payslip_id']);
            $table->dropForeign(['salary_sheet_id']);
            $table->foreign('payslip_id')->references('id')->on('payslips')->restrictOnDelete();
            $table->foreign('salary_sheet_id')->references('id')->on('salary_sheets')->restrictOnDelete();
        });
    }
};
