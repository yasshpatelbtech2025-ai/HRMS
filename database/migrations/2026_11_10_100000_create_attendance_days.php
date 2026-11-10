<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance marked by day from the client's Form 16 attendance sheet
 * (P, H, EL, WO, PH, A…), with the day's overtime hours and whether a
 * holiday was worked, instead of in and out punches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->string('code', 8); // as on the sheet: P, H, EL, SL, PL, L, WO, PH, 2PH, A
            $table->boolean('holiday_worked')->default(false); // the sheet's PH(P) row
            $table->decimal('ot_hours', 5, 2)->default(0);
            $table->string('file_name')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_days');
    }
};
