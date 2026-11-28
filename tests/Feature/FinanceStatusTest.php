<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\User;
use App\Services\Finance\MasterInvoice;
use App\Support\SheetImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

/**
 * Finance › Status Invoice: the bill tracker made from the invoices, with what was received.
 */
class FinanceStatusTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $no, array $values, array $extra = []): FinanceInvoice
    {
        return FinanceInvoice::create($extra + ['invoice_no' => $no, 'invoice_date' => '2026-05-05', 'customer' => $values['bill_name'] ?? 'X', 'total' => 1,
            'values' => MasterInvoice::normalize($values)]);
    }

    public function test_the_tracker_rows_come_from_the_invoices_and_payments_are_saved(): void
    {
        $this->actingAs(User::factory()->create());
        $daramic = Company::factory()->create(['establishment_name' => 'Daramic', 'contract' => 'Direct']);
        $inv = $this->invoice('26/27-024', ['bill_name' => 'Daramic Battery', 'bill_gst' => '24AACCD8229R1Z5', 'tax_mode' => 'igst', 'tax_rate' => 18,
            'items' => [['description' => 'Manpower Service Fees April 26', 'amount' => '48969']]], ['company_id' => $daramic->id]);
        $this->invoice('26/27-025', ['bill_name' => 'Trustin', 'tax_mode' => 'cgst_sgst', 'tax_rate' => 18, 'items' => [['description' => 'Manpower', 'amount' => '1000']]]);

        // 48,969 + 18% = 57,783.42; TDS 2% = 979.38; receivable 56,804.04.
        $this->get(route('finance.status'))->assertOk()
            ->assertSeeInOrder(['Status Invoice', 'Base Amount', 'Pending Amount', 'Daramic', 'Direct', '26/27-024', 'Pending', 'May-26', '24AACCD8229R1Z5',
                '48,969.00', '18', '8,814.42', '57,783.42', '2', '979.38', '56,804.04', 'Manpower Service Fees April 26'])
            ->assertSeeInOrder(['26/27-025', '90.00', '90.00', '1,180.00']);

        $this->put(route('finance.status.update', $inv), ['status' => 'Pending', 'tds_rate' => 2, 'received_on' => '2026-05-27', 'received_amount' => 56804.04])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Received', '2026-05-27', '56804.04'], [$inv->fresh()->status, $inv->fresh()->received_on->toDateString(), $inv->fresh()->received_amount]);
        $this->get(route('finance.status', ['status' => 'Received']))->assertSee('26/27-024')->assertDontSee('26/27-025');

        $this->get(route('finance.status.download'))->assertOk()->assertDownload('status-invoice.xlsx');

        // A company picked in the top bar with no invoices, the page set to All companies: the download has every invoice.
        $other = Company::factory()->create(['establishment_name' => 'No Invoices Ltd']);
        $this->get(route('employees.index', ['company' => $other->uuid]));
        $page = $this->get(route('finance.status', ['company' => '']))->assertOk()->assertSee('26/27-024');
        preg_match('~href="([^"]*finance/status/download[^"]*)"~', $page->getContent(), $link);
        $this->assertStringContainsString('company=', $link[1]);
        $sheet = function (string $url) {
            $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
            file_put_contents($path, $this->get($url)->streamedContent());

            return collect(SheetImport::read($path, 'xlsx', ['No', 'Company', 'Invoice No']))->pluck('Invoice No')->filter()->values()->all();
        };
        $this->assertSame(['26/27-024', '26/27-025'], $sheet(html_entity_decode($link[1])));
        // That company alone: no invoices, and the file says so.
        $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
        file_put_contents($path, $this->get(route('finance.status.download', ['company' => $other->uuid]))->streamedContent());
        $this->assertStringContainsString('No invoices for the company', collect(SheetImport::read($path, 'xlsx', ['No', 'Company']))->pluck('Company')->implode(' '));

        // In the bill tracker's format: title, totals above the headings, its headings, dates as dates, formulas.
        $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
        file_put_contents($path, $this->get(route('finance.status.download', ['company' => '', 'month' => '2026-05']))->streamedContent());
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('BILL TRACKER 26-27', $zip->getFromName('xl/sharedStrings.xml'));
        $this->assertStringContainsString("'INVOICE-26-27'!\$A\$5:\$W\$7", $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('<c r="I4" s="18"><f>SUM(I6:I7)</f><v>49969</v></c>', $sheetXml);
        $this->assertStringContainsString('<c r="E6" s="30"><v>46147</v></c>', $sheetXml); // 05-05-2026
        $this->assertStringContainsString('<c r="R6" s="34"><f>N6-P6-Q6</f><v>56804.04</v></c>', $sheetXml);
        $this->assertStringContainsString('<autoFilter ref="A5:W7"/>', $sheetXml);
        $this->assertStringContainsString('text="Received"', $sheetXml);
        $rows = collect(SheetImport::read($path, 'xlsx', ['No', 'Company', 'Invoice No', 'Invoice Status', 'Received Amount']))->values();
        $this->assertSame(['26/27-024', 'Received', '56804.04'], [$rows[0]['Invoice No'], $rows[0]['Invoice Status'], $rows[0]['Received Amount']]);

        // And it uploads back as the status sheet.
        $this->post(route('finance.status.import'), ['file' => new UploadedFile($path, 'status.xlsx', null, null, true)])->assertSessionHasNoErrors();
        $this->assertSame('Received', $inv->fresh()->status);
    }

    public function test_the_tracker_sheet_fills_the_status_by_invoice_no(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->invoice('26/27-036', ['bill_name' => 'Jisha', 'items' => [['description' => 'x', 'amount' => '100']]]);
        $b = $this->invoice('26/27-048', ['bill_name' => 'Daramic', 'items' => [['description' => 'x', 'amount' => '100']]]);

        $path = tempnam(sys_get_temp_dir(), 'st').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['BILL TRACKER 26-27']));
        $writer->addRow(Row::fromValues(['No', 'Company', 'Invoice No', 'Invoice Status', 'TDS (%)', 'Credit Note', 'Received Date', 'Received Amount', 'REMARKS']));
        $writer->addRow(Row::fromValues([1, 'Jisha', '26/27-036', 'Cancelled', '0', '', '', '', 'Change Date & Invoice No']));
        $writer->addRow(Row::fromValues([2, 'Daramic', '26/27-048', 'credit note', '2', '56456', '22-06-26', '', 'Revised Invoice']));
        $writer->addRow(Row::fromValues([3, 'Old', '26/27-001', 'Received', '2', '', '24-06-2026', '3880.2', '']));
        $writer->close();

        $this->post(route('finance.status.import'), ['file' => new UploadedFile($path, 'tracker.xlsx', null, null, true)])
            ->assertSessionHas('status', fn ($s) => str_contains($s, '2 invoices updated') && str_contains($s, '26/27-001'));
        $this->assertSame(['Cancelled', '0.00', 'Change Date & Invoice No'], [$a->fresh()->status, $a->fresh()->tds_rate, $a->fresh()->remarks]);
        $this->assertSame(['Credit note', '56456.00', '2026-06-22'], [$b->fresh()->status, $b->fresh()->credit_note, $b->fresh()->received_on->toDateString()]);
    }

    public function test_a_user_needs_access_to_the_tab(): void
    {
        $this->actingAs(User::factory()->user([])->create());
        $this->get(route('finance.status'))->assertForbidden();
    }
}
