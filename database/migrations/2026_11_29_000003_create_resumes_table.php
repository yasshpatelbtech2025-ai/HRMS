<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recruitment › Resume: candidates' resumes, the file and what was read from it (App\Models\Resume).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            // The file, kept private (opened through the app).
            $table->string('path');
            $table->string('original_name');
            $table->string('file_type', 10);
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->char('file_hash', 64)->index();
            // What was read from it (and corrected by hand).
            $table->string('name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('alternate_phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('marital_status', 20)->nullable();
            $table->string('languages')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('applied_for')->nullable();
            $table->string('qualification')->nullable();
            $table->string('qualification_level', 20)->nullable();
            // As JSON in text columns, so they can be searched the same way in every database.
            $table->text('education')->nullable();
            $table->decimal('experience_years', 4, 1)->nullable();
            $table->string('current_company')->nullable();
            $table->string('designation')->nullable();
            $table->text('experience')->nullable();
            $table->text('skills')->nullable();
            $table->text('objective')->nullable();
            $table->string('hobbies', 300)->nullable();
            $table->text('details')->nullable();
            $table->text('sections')->nullable();
            $table->text('notes')->nullable();
            // All the text of the file (Aadhaar and PAN numbers masked), for searching and checking.
            $table->longText('text')->nullable();
            $table->string('read_status', 12)->default('read');
            $table->string('read_note')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['deleted_at', 'created_at']);
            $table->index('phone');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resumes');
    }
};
