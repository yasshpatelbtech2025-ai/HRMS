<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firm › Firm documents: the firm's own certificates and registrations (incorporation, PAN, GST,
 * PF, ESIC, PT, shop & establishment, Udyam…), each a stored file with its number and expiry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firm_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title');
            $table->string('document_no')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('firm_documents');
    }
};
