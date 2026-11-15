<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Employee › Full & Final: each employee's settlement sheet as last saved, so it reopens with the changes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('full_final_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('values');
            $table->decimal('net_payable', 12, 2)->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('full_final_settlements');
    }
};
