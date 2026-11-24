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

    public function test_a_client_format_is_chosen_before_uploading(): void
    {
        $laxmi = Company::factory()->create(['establishment_name' => 'Laxmi Organic Industries Ltd']);
        $other = Company::factory()->create(['establishment_name' => 'GNAL']);
        $this->get(route('finance.index'))->assertOk()->assertSeeInOrder(['1. How are you uploading?', 'Client invoice format', 'Bulk upload (template)', '2. Which invoice format?', '3. Laxmi Organic – Skilled', '11. WWSS – Guest House', '3. Choose the file(s) and upload']);

        // A format must be chosen.
        $this->post(route('finance.import'), ['mode' => 'format', 'files' => [$this->printed('26/27-309', [[1, 'Labour Supply', '', '', 1000]])]])->assertSessionHasErrors('format');

        // The format brings its company; a company chosen on the form wins.
        $this->post(route('finance.import'), ['mode' => 'format', 'format' => 'laxmi-skilled', 'files' => [$this->printed('26/27-309', [[1, 'Labour Supply', '', '', 1000]])]])
            ->assertRedirect(route('finance.index'))->assertSessionHas('status', '1 invoice imported: 26/27-309.');
        $this->post(route('finance.import'), ['mode' => 'format', 'format' => 'laxmi-skilled', 'company' => $other->uuid, 'files' => [$this->printed('26/27-310', [[1, 'Labour Supply', '', '', 1000]])]])
            ->assertSessionHas('status', '1 invoice imported: 26/27-310.');
        $this->assertSame(['laxmi-skilled', $laxmi->id], [FinanceInvoice::where('invoice_no', '26/27-309')->value('format'), FinanceInvoice::where('invoice_no', '26/27-309')->value('company_id')]);
        $this->assertSame($other->id, FinanceInvoice::where('invoice_no', '26/27-310')->value('company_id'));

        // Bulk upload is the template; several files belong to a client format.
        $this->post(route('finance.import'), ['mode' => 'bulk', 'files' => [$this->printed('26/27-311', []), $this->printed('26/27-312', [])]])->assertSessionHasErrors('file');
    }
    /** A sheet laid out like the printed client invoices (TOESL format): header box, table, totals. */
    private function printed(string $number, array $rows, string $name = 'invoice.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pinv').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        foreach ([
            ['TAX INVOICE'], [],
            ['Customer Name', '', '', 'Invoice No :', $number],
            ['Thermax Onsite Energy Solutions Limited', '', '', 'Date :', 46328],
            ['Rallis India Limited', '', '', 'GST No :', '27ABACS5355A1ZM'],
            ['Plot No. Z - 110, Dahej SEZ II', '', '', 'BANK :', 'HDFC Bank'],
            ['GST No:- 24AADCT2702L1ZI'],
            ['State Code:- 27', '', '', 'State Code', '27'],
            ['PO NO : 4300024826'],
            ['No', 'Description', '', '', 'Total Amount'],
            ...$rows,
            ['For Srympex Staffing Pvt Ltd'],
        ] as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_printed_client_invoices_are_read_as_they_are(): void
    {
        $toesl = $this->printed('26/27-325', [
            [1, 'Manpower Supply Charges Oct26', '', '', 726888],
            [2, 'Employers PF Contribution @ 13%', '', '', 56122],
            ['', 'Sub Total', '', '', 783010],
            ['', 'Service Charges @8.5%', '', '', 66555.85],
            [3, 'Food Expense', '', '', 18660],
            ['', 'Total', '', '', 868225.85],
            ['', 'IGST @ 18%', '', '', 156280.65],
            ['', 'Grand Total', '', '', 1024506.5],
        ], 'tosel.xlsx');
        $godrej = $this->printed('26/27-243', [
            [1, 'Labour Supply', '', '', 1000],
            ['', 'CGST @ 9%', '', '', 90], ['', 'SGST @ 9%', '', '', 90],
            ['', 'Grand Total', '', '', 1180],
        ], 'godrej.xlsx');

        $this->post(route('finance.import'), ['files' => [$toesl, $godrej]])->assertRedirect(route('finance.index'))
            ->assertSessionHas('status', '2 invoices imported: 26/27-325, 26/27-243.');

        $invoice = FinanceInvoice::where('invoice_no', '26/27-325')->sole();
        $v = $invoice->values;
        $this->assertSame(['Thermax Onsite Energy Solutions Limited', '24AADCT2702L1ZI', 'Gujarat (24)', '4300024826', '2026-11-02'],
            [$v['bill_name'], $v['bill_gst'], $v['bill_state'], $v['po_no'], $invoice->invoice_date->toDateString()]);
        $this->assertStringStartsWith('Rallis India Limited, Plot No. Z - 110', $v['bill_address']);
        $this->assertSame(['Manpower Supply Charges Oct26', 'Employers PF Contribution @ 13%'], array_column($v['items'], 'description'));
        $this->assertSame(['Food Expense'], array_column($v['other_items'], 'description'));
        $this->assertEquals([8.5, 'igst', 18.0], [$v['service_rate'], $v['tax_mode'], $v['tax_rate']]);
        $this->assertEquals(1024506.5, (float) $invoice->total);
        $this->assertSame(['cgst_sgst', 18.0], [FinanceInvoice::where('invoice_no', '26/27-243')->sole()->values['tax_mode'], (float) FinanceInvoice::where('invoice_no', '26/27-243')->sole()->values['tax_rate']]);

        // Again: a number already used is refused, and nothing else was sent, so nothing is imported.
        $this->post(route('finance.import'), ['files' => [$this->printed('26/27-325', [[1, 'Labour Supply', '', '', 1000], ['', 'Grand Total', '', '', 1180]], 'again.xlsx')]])
            ->assertSessionHas('import_errors', ['again.xlsx: invoice number 26/27-325 is already used.']);
        $this->assertSame(2, FinanceInvoice::count());

        // A good invoice, one whose total doesn't add up (imported, to be checked) and a taken number (listed).
        $this->post(route('finance.import'), ['files' => [$this->printed('26/27-401', [[1, 'Labour Supply', '', '', 1000], ['', 'IGST @ 18%', '', '', 180], ['', 'Grand Total', '', '', 1180]], 'good.xlsx'),
            $this->printed('26/27-402', [[1, 'Labour Supply', '', '', 1000], ['', 'IGST @ 18%', '', '', 180], ['', 'Grand Total', '', '', 1500]], 'lechler.xlsx'),
            $this->printed('26/27-243', [[1, 'Labour Supply', '', '', 1000]], 'taken.xlsx')]])
            ->assertRedirect(route('finance.index'))->assertSessionHas('status', '2 invoices imported: 26/27-401, 26/27-402.')
            ->assertSessionHas('import_partial', ['taken.xlsx: invoice number 26/27-243 is already used.'])
            ->assertSessionHas('import_check', fn ($e) => count($e) === 1 && str_starts_with($e[0], 'lechler.xlsx: imported as 26/27-402, but its charges and tax come to 1,180.00 while the sheet\'s grand total is 1,500.00'));
        $this->assertSame(['26/27-243', '26/27-325', '26/27-401', '26/27-402'], FinanceInvoice::orderBy('invoice_no')->pluck('invoice_no')->all());
        $this->get(route('finance.index'))->assertOk()->assertSee('Imported, but please check these:')->assertSee('These were not imported');
        $this->get(route('finance.index'))->assertOk();
    }
}
