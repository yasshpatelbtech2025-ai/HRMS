<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Finance › Expense Sheet: what was typed or changed on each month's sheet (the rest comes from invoices and salary),
// and the month an invoice is for when it is not its date's month.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_expense_sheets', function (Blueprint $table) {
            $table->id();
            $table->date('month')->unique();
            $table->json('values');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->date('for_month')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_expense_sheets');
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->dropColumn('for_month');
        });
    }
};
