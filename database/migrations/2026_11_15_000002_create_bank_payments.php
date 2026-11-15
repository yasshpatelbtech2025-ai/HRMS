<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll › Bank Transfer: the salary bank files sent to HDFC. Each line keeps exactly what
 * went into the file (account, IFSC, amount, …) so the file can be downloaded again unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // e.g. HINDALCO: the narration becomes HINDALCOSALSEP26.
            $table->string('bank_narration_code', 12)->nullable()->after('pt_no');
        });

        Schema::create('bank_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('reference', 30)->unique();
            $table->date('month');
            $table->date('payment_date');
            $table->unsignedInteger('line_count');
            $table->decimal('total', 14, 2);
            $table->foreignId('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_payment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payslip_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('salary_sheet_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('serial');
            $table->string('transaction_type', 1);
            $table->text('account_number'); // encrypted
            $table->decimal('amount', 14, 2);
            $table->string('name', 40);
            $table->string('instruction_reference', 20)->nullable();
            $table->string('narration', 20);
            $table->string('ifsc', 11);
            $table->string('bank_name', 40);
            $table->string('email', 100);
            // Set while the file stands; cleared when it is cancelled. One live line per payslip.
            $table->foreignId('live_payslip_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['bank_payment_id', 'serial']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_payment_lines');
        Schema::dropIfExists('bank_payments');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('bank_narration_code');
        });
    }
};
