<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company › Firm › Office attendance: the firm's own office staff sign in to the HRMS only
 * from a registered office computer; the day's first sign-in is the punch in and signing
 * out the punch out.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The company whose employees are the firm's own office staff.
        Schema::table('firms', function (Blueprint $table) {
            $table->foreignId('office_company_id')->nullable()->constrained('companies')->nullOnDelete();
        });

        // A user who is one of those staff (then locked to the office computer unless an admin).
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->unique()->constrained()->nullOnDelete();
        });

        // Browsers an admin registered as office computers; the browser keeps the key in a cookie.
        Schema::create('office_computers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_computers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
        });
        Schema::table('firms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('office_company_id');
        });
    }
};
