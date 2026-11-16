<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Finance › Invoice: invoices made on the clients' own formats (config/finance_invoices.php). */
    public function up(): void
    {
        Schema::create('finance_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('format', 60);
            $table->string('invoice_no', 50)->nullable()->index();
            $table->date('invoice_date')->nullable();
            $table->string('customer')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->json('values');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_invoices');
    }
};
