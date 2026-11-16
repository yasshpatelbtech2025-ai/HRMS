<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Finance › Invoice takes Srympex's SAC, HSN, LUT, MSME and service category from Firm details,
     * and the customer's GST and PO number from the company. The firm starts with the values the
     * invoices used so far.
     */
    public function up(): void
    {
        Schema::table('firms', function (Blueprint $table) {
            $table->string('sac_code', 20)->nullable();
            $table->string('hsn_code', 20)->nullable();
            $table->string('lut_no', 50)->nullable();
            $table->string('msme_no', 50)->nullable();
            $table->string('service_category', 100)->nullable();
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->string('po_no', 50)->nullable()->after('gst_no');
        });

        DB::table('firms')->update([
            'sac_code' => '998519', 'lut_no' => 'AD270326115647Y', 'msme_no' => 'MH180010372', 'service_category' => 'Manpower Supplier',
        ]);
    }

    public function down(): void
    {
        Schema::table('firms', fn (Blueprint $table) => $table->dropColumn(['sac_code', 'hsn_code', 'lut_no', 'msme_no', 'service_category']));
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn('po_no'));
    }
};
