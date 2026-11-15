<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office computer per login (replaces the shared office computers and office staff links,
 * never used): every admin and user signs in only from their own office computer, set once
 * at Company › Office computer; a change needs the director's approval. Their sign-ins and
 * sign-outs are the firm's office attendance, which only the director sees (Firm › Office attendance).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('office_computers');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['employee_id']);
            $table->dropUnique(['employee_id']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('employee_id'));
        Schema::table('firms', fn (Blueprint $table) => $table->dropConstrainedForeignId('office_company_id'));

        // Each login's one office computer: the browser keeps a key in a cookie, the hash is here.
        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('name', 120);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // A sign-in from another computer: waits for the director to approve it as the new office computer.
        Schema::create('device_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64);
            $table->string('name', 120);
            $table->string('ip', 45)->nullable();
            $table->string('status', 10)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        // Office attendance: per login per day, the first sign-in and the last sign-out / activity.
        Schema::create('office_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->timestamp('signed_in_at');
            $table->timestamp('last_seen_at');
            $table->boolean('signed_out')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_attendances');
        Schema::dropIfExists('device_requests');
        Schema::dropIfExists('user_devices');
        Schema::table('firms', fn (Blueprint $table) => $table->foreignId('office_company_id')->nullable()->constrained('companies')->nullOnDelete());
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('employee_id')->nullable()->unique()->constrained()->nullOnDelete());
        Schema::create('office_computers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('token_hash', 64)->unique();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }
};
