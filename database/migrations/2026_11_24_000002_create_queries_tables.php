<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Query: questions and change requests about the HRMS from its users, where they used to send them on WhatsApp.
 * Each query names the section, sub-section and option, is described in plain words, and is read by Claude, which
 * asks multiple-choice questions until it understands; the director then approves it to be worked on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('queries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('section');
            $table->string('sub_section');
            $table->string('option');
            $table->text('description');
            // thinking, needs_answer, awaiting_approval, approved, done, rejected, error
            $table->string('status', 30)->default('thinking')->index();
            $table->string('category', 30)->nullable();
            $table->text('summary')->nullable();
            $table->text('proposed_change')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('query_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('query_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // user: description, answers or more detail; assistant: questions or understood; note: status notes
            $table->string('role', 20);
            $table->json('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('query_messages');
        Schema::dropIfExists('queries');
    }
};
