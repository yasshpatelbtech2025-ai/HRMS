<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance › Annexure: the annexures sent with invoices — a manpower annexure (employee, present days, CTC) or a
 * simple one (description, amount), with service charge and totals; optionally tied to an invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_annexures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('finance_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->date('month')->nullable();
            $table->string('title')->default('Annexure - 1');
            $table->string('type', 20)->default('manpower');
            $table->string('site')->nullable();
            $table->json('values');
            $table->decimal('total', 14, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['company_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_annexures');
    }
};
