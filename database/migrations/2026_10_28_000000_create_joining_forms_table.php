<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee › New joiners: the public joining form link HR sends to new
 * employees, and what they send back. HR then assigns the company and
 * salary and adds them as an employee.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The link in use is the latest row; turning the link off removes them all.
        Schema::create('joining_links', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('joining_forms', function (Blueprint $table) {
            $table->id();
            $table->uuid()->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone', 20);
            $table->text('data');            // encrypted JSON: the Add employee form fields
            $table->json('files')->nullable(); // form file field => stored path
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joining_forms');
        Schema::dropIfExists('joining_links');
    }
};
