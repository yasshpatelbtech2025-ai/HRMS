<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll › Salary Structure: each company's uploaded salary structure
 * sheets, kept so the file behind every employee's salary can be seen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_structure_uploads', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('path');
            $table->unsignedInteger('employees_updated')->default(0);
            $table->json('elements')->nullable(); // the salary elements the sheet had columns for
            $table->json('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_structure_uploads');
    }
};
