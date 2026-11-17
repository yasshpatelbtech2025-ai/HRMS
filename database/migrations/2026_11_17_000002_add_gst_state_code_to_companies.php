<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Company › GST State Code (e.g. 24 for Gujarat): shown on invoices with the customer's state.
 * Filled in for companies that have a GST No (its first two digits).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('gst_state_code', 2)->nullable()->after('gst_no');
        });

        foreach (DB::table('companies')->whereNotNull('gst_no')->get(['id', 'gst_no']) as $company) {
            if (preg_match('/^(\d{2})/', (string) $company->gst_no, $m)) {
                DB::table('companies')->where('id', $company->id)->update(['gst_state_code' => $m[1]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('gst_state_code');
        });
    }
};
