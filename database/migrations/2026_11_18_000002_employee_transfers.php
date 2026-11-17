<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transfer to another company: the employee is separated from the old company and a copy of them
 * starts at the new one, linked both ways. The same person then has two records (one separated),
 * so an email is only unique among current employees (checked when saving), not in the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['email']);
            $table->index('email');
            $table->foreignId('transferred_from_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('transferred_to_id')->nullable()->constrained('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transferred_to_id');
            $table->dropConstrainedForeignId('transferred_from_id');
            $table->dropIndex(['email']);
            $table->unique('email');
        });
    }
};
