<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Recruitment › Candidates sheet: a candidate can come from the Excel template without a resume file, with the
// current and expected CTC (in lakhs), the notice period and a link to the resume.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->string('path')->nullable()->change();
            $table->string('original_name')->nullable()->change();
            $table->string('file_type', 10)->nullable()->change();
            $table->char('file_hash', 64)->nullable()->change();
            $table->decimal('current_ctc', 8, 2)->nullable()->after('designation');
            $table->decimal('expected_ctc', 8, 2)->nullable()->after('current_ctc');
            $table->string('notice_period', 60)->nullable()->after('expected_ctc');
            $table->string('resume_link', 500)->nullable()->after('notice_period');
        });
    }

    public function down(): void
    {
        Schema::table('resumes', function (Blueprint $table) {
            $table->dropColumn(['current_ctc', 'expected_ctc', 'notice_period', 'resume_link']);
        });
    }
};
