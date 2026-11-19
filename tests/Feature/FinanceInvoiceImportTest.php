<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\User;
use App\Services\Finance\MasterInvoice;
use App\Support\SheetImport;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

/**
 * Finance › Invoice › Import Invoices: many invoices from one sheet, a row per charge.
 */
class FinanceInvoiceImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = ['Invoice No', 'Invoice Date', 'Company', 'Customer Name', 'Customer Address', 'Customer GST No', 'Customer State', 'Ship To', 'PO No',
        'Tax', 'GST Rate %', 'Service Charge %', 'Line Type', 'Description', 'Detail', 'Qty', 'Unit', 'Rate', 'Amount'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-19 12:00:00');
        $this->actingAs(User::factory()->create());
    }

    private function sheet(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(self::HEAD));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_values(array_replace(array_fill_keys(self::HEAD, ''), $row))));
        }
        $writer->close();

        return new UploadedFile($path, 'invoices.xlsx', null, null, true);
    }

    public function test_invoices_are_made_from_the_sheet(): void
    {
        $company = Company::factory()->create(['establishment_name' => 'Grasim - WWS', 'gst_no' => '24AAACG4464B1ZL', 'gst_state_code' => '24', 'state' => 'Gujarat', 'po_no' => '4500012345']);
        $this->get(route('finance.index'))->assertOk()->assertSee('Import Invoices');
        $this->get(route('finance.import.template'))->assertOk()->assertDownload('invoice-import-template.xlsx');

        $this->post(route('finance.import'), ['file' => $this->sheet([
            ['Invoice Date' => '15-11-2026', 'Company' => 'grasim - wws', 'Service Charge %' => '8.5', 'Description' => 'Manpower Supply Charges', 'Detail' => 'October 2026', 'Amount' => '1,00,000'],
            ['Description' => 'Employers PF Contribution @ 13%', 'Amount' => '13000'],
            ['Line Type' => 'Other', 'Description' => 'Food Expense', 'Qty' => '20', 'Unit' => 'Plates', 'Rate' => '85'],
            ['Invoice No' => 'SPL/001', 'Customer Name' => 'Walk-in Client', 'Customer GST No' => '24ABCDE1234F1Z5', 'Tax' => 'None', 'Description' => 'Labour Supply', 'Amount' => '5000'],
        ])])->assertRedirect(route('finance.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', '2 invoices imported: 26/27-365, SPL/001.');

        $grasim = FinanceInvoice::where('invoice_no', '26/27-365')->sole();
        $this->assertSame([$company->id, '2026-11-15', '24AAACG4464B1ZL', '4500012345'], [$grasim->company_id, $grasim->invoice_date->toDateString(), $grasim->values['bill_gst'], $grasim->values['po_no']]);
        $this->assertCount(2, $grasim->values['items']);
        $this->assertSame('Food Expense', $grasim->values['other_items'][0]['description']);
        // 113,000 + 8.5% service (9,605) + other 1,700 = 124,305; + 18% IGST.
        $totals = MasterInvoice::totals($grasim->values);
        $this->assertEquals([113000, 9605, 1700, 124305], [$totals['sub_total'], $totals['service'], $totals['other'], $totals['total']]);
        $this->assertEquals(round(124305 * 1.18, 2), (float) $grasim->total);

        $walkIn = FinanceInvoice::where('invoice_no', 'SPL/001')->sole();
        $this->assertSame(['Walk-in Client', 'none', null], [$walkIn->customer, $walkIn->values['tax_mode'], $walkIn->company_id]);
        $this->assertEquals(5000, (float) $walkIn->total);
    }

    public function test_nothing_is_saved_when_a_row_is_wrong(): void
    {
        FinanceInvoice::create(['invoice_no' => 'A-1', 'invoice_date' => '2026-11-01', 'customer' => 'X', 'total' => 1, 'values' => MasterInvoice::normalize(['bill_name' => 'X'])]);

        $this->post(route('finance.import'), ['file' => $this->sheet([
            ['Customer Name' => 'Fine Client', 'Description' => 'Labour Supply', 'Amount' => '100'],
            ['Company' => 'No Such Company', 'Description' => 'Labour Supply', 'Amount' => '100'],
            ['Invoice No' => 'A-1', 'Customer Name' => 'Y', 'Description' => 'Labour Supply', 'Amount' => 'abc'],
            ['Customer Name' => 'Z', 'Tax' => 'VAT', 'Invoice Date' => '31st Nov', 'Description' => '', 'Amount' => '10'],
        ])])->assertSessionHas('import_errors', fn ($errors) => collect([
            'Row 3: no company named "No Such Company".', 'Row 4: Amount "abc" must be a number.', 'Row 4: invoice number A-1 is already used.',
            'Row 5: Tax "VAT" is not one of', 'Row 5: "31st Nov" is not a date.', 'Row 5: the charge needs a Description.',
        ])->every(fn ($m) => collect($errors)->contains(fn ($e) => str_starts_with($e, $m))));
        $this->assertSame(1, FinanceInvoice::count());
    }
}
