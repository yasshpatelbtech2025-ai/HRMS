<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The pay cycle chosen when a month's attendance is imported: that month and the ones after it
 * (until another is chosen) run on it. Months before the first choice keep the company's old setting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_cycle_months', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->unsignedTinyInteger('start_day');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_cycle_months');
    }
};
