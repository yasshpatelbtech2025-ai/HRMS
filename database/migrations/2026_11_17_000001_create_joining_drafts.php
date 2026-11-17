<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The joining form saved part-way (Save on each page): what a new employee has filled in
 * and attached so far, kept for their browser until they send the form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('joining_drafts', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->text('data')->nullable();   // encrypted JSON: the form fields so far
            $table->json('files')->nullable();  // form file field => ['path' => stored path, 'name' => original name]
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joining_drafts');
    }
};
