<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Finance › Status Invoice: whether each invoice was paid, its TDS, credit note and what was received.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->string('status', 20)->default('Pending');
            $table->decimal('tds_rate', 5, 2)->default(2);
            $table->decimal('credit_note', 14, 2)->nullable();
            $table->date('received_on')->nullable();
            $table->decimal('received_amount', 14, 2)->nullable();
            $table->string('remarks', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->dropColumn(['status', 'tds_rate', 'credit_note', 'received_on', 'received_amount', 'remarks']);
        });
    }
};
