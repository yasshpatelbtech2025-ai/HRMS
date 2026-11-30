<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\FinanceInvoice;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Finance\MasterInvoice;
use App\Services\Payroll\OtDetails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Payroll › OT details: the TOESL sites' five monthly sheets, from the salary, attendance and invoices. */
class OtDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Company $songwon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->songwon = Company::factory()->create(['establishment_name' => 'Songwon - TOESL', 'contract' => 'Tosel', 'state' => 'Gujarat', 'org_code' => 'S01']);
        Company::factory()->create(['establishment_name' => 'Daramic', 'contract' => 'Direct']); // not a TOESL site
        $fitter = Position::factory()->for($this->songwon)->create(['name' => 'Fitter']);
        $ketan = Employee::factory()->create(['company_id' => $this->songwon->id, 'employee_code' => 'S001', 'first_name' => 'Ketan', 'middle_name' => null, 'last_name' => 'Patel', 'position_id' => $fitter->id, 'date_of_joining' => '2026-04-01']);
        $ravi = Employee::factory()->create(['company_id' => $this->songwon->id, 'employee_code' => 'S002', 'first_name' => 'Ravi', 'middle_name' => null, 'last_name' => 'Kumar', 'position_id' => $fitter->id, 'date_of_joining' => '2026-10-05']);
        $ravi->addresses()->create(['type' => 'permanent', 'state' => 'Bihar']);
        $this->payslip($ketan, '2026-09-01', 12, 1567.5, 5000);
        $this->payslip($ketan, '2026-10-01', 15, 2004.38, 5200);
        $this->payslip($ravi, '2026-10-01', 0, 0, 4000);
        $invoice = fn (string $no, string $date, string $text, float $amount) => FinanceInvoice::create(['invoice_no' => $no, 'invoice_date' => $date, 'customer' => 'Thermax', 'total' => round($amount * 1.18, 2), 'company_id' => $this->songwon->id,
            'values' => MasterInvoice::normalize(['bill_name' => 'Thermax', 'tax_mode' => 'igst', 'tax_rate' => 18, 'items' => [['description' => $text, 'amount' => (string) $amount]]])]);
        $invoice('26/27-321', '2026-11-02', 'Manpower Supply Charges Oct 26', 552175);
        $invoice('26/27-322', '2026-11-02', 'Reimbursement of travelling expense Oct 26', 1569);
    }

    private function payslip(Employee $e, string $month, float $otHours, float $ot, float $basic): void
    {
        $sheet = SalarySheet::where('company_id', $e->company_id)->whereDate('month', $month)->first()
            ?? SalarySheet::create(['company_id' => $e->company_id, 'month' => $month, 'generated_at' => now()]);
        Payslip::create(['salary_sheet_id' => $sheet->id, 'company_id' => $e->company_id, 'employee_id' => $e->id, 'month' => $month, 'pay_frequency' => 'monthly',
            'attendance' => ['present' => 26, 'half_days' => 0, 'week_offs' => 4, 'lop' => 1, 'unpaid_leave' => 0, 'ot_hours' => $otHours, 'paid_days' => 30],
            'earnings' => [['key' => 'basic', 'amount' => $basic], ['key' => 'overtime', 'amount' => $ot], ['key' => 'ph_wages', 'amount' => 100]],
            'deductions' => [['key' => 'pf', 'amount' => 600], ['key' => 'pt', 'amount' => 200]],
            'employer' => [['key' => 'employer_epf', 'amount' => 650], ['key' => 'employer_esi', 'amount' => 50]],
            'gross_earnings' => $basic + $ot + 100, 'total_deductions' => 800, 'net_pay' => $basic + $ot + 100 - 800]);
    }

    /** @return array{0: \ZipArchive, 1: callable(string, string=): string} the workbook, and a cell's text on a sheet */
    private function workbook(TestResponse $response): array
    {
        $path = tempnam(sys_get_temp_dir(), 'ot').'.xlsx';
        file_put_contents($path, $response->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        foreach (range(0, $zip->numFiles - 1) as $i) {
            $this->assertNotFalse((new \DOMDocument)->loadXML($zip->getFromIndex($i)), $zip->getNameIndex($i).' is well-formed');
        }

        return [$zip, function (string $ref, string $sheet = 'sheet1') use ($zip): string {
            preg_match('~<c r="'.$ref.'"[^>]*?(?:/>|>(.*?)</c>)~s', $zip->getFromName("xl/worksheets/{$sheet}.xml"), $m);

            return html_entity_decode(strip_tags(preg_replace('~<f>.*?</f>~', '', $m[1] ?? '')));
        }];
    }

    private function download(string $report): TestResponse
    {
        return $this->get(route('payroll.ot-details.download', ['report' => $report, 'month' => '2026-10']));
    }

    public function test_the_page_lists_the_five_sheets_and_the_sites(): void
    {
        $this->get(route('payroll.ot-details', ['month' => '2026-10']))->assertOk()
            ->assertSeeInOrder(['OT details', 'October 2026', '1. Invoice count and amt Details TOESL', '2. Headcount and OT data', '3. Wages Summary', '4. Worker wise OT', '5. Invoice and OT details', 'Songwon'])
            ->assertDontSee('Daramic');
        $this->get(route('payroll.ot-details.download', ['report' => 'nope']))->assertNotFound();
    }

    public function test_invoice_count_lists_the_months_invoices_with_their_type(): void
    {
        [$zip, $cell] = $this->workbook($this->download('invoice-count'));
        $this->assertSame('Invoice Number', $cell('B2'));
        $this->assertSame(['1', '26-27-321', 'Songwon', '651566.5', 'Manpower'], [$cell('A3'), $cell('B3'), $cell('E3'), $cell('F3'), $cell('G3')]);
        $this->assertSame(['2', '26-27-322', 'Expense'], [$cell('A4'), $cell('B4'), $cell('G4')]);
        $this->assertStringContainsString('<sheet name="Oct 26"', $zip->getFromName('xl/workbook.xml'));
    }

    public function test_headcount_has_a_tab_per_month_latest_first(): void
    {
        [$zip, $cell] = $this->workbook($this->download('headcount'));
        $this->assertMatchesRegularExpression('~<sheet name="Oct 26".*<sheet name="Sept 26"~', $zip->getFromName('xl/workbook.xml'));
        // October: 2 workers, 1 joined, 52 present days, 8 week offs, 2 absent, 15 OT hours by 1 worker.
        $this->assertSame(['S01', 'Songwon', 'Gujarat', '2', '1', '0', '52', '8', '2', '15', '2004.38', '1'],
            array_map($cell, ['B2', 'C2', 'D2', 'G2', 'H2', 'I2', 'J2', 'K2', 'L2', 'M2', 'N2', 'O2']));
        $this->assertSame('42', $cell('A43')); // numbered and ruled to 42, as the sheet is
        $this->assertSame(['1', '12'], [$cell('G2', 'sheet2'), $cell('M2', 'sheet2')]);
    }

    public function test_wages_summary_has_a_column_group_per_month_with_the_earlier_ones_hidden(): void
    {
        [$zip, $cell] = $this->workbook($this->download('wages-summary'));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        // September (D–Q, hidden) and October (R–AE).
        $this->assertSame(['Total Headcounts', 'CTC', 'Total Headcounts', 'PF Adjustment 13%', 'CTC'], [$cell('D2'), $cell('Q2'), $cell('R2'), $cell('AD2'), $cell('AE2')]);
        $this->assertStringContainsString('<mergeCell ref="D1:Q1"/><mergeCell ref="R1:AE1"/>', $sheet);
        $this->assertStringContainsString('<col min="4" max="4" width="12.71" hidden="1"', $sheet);
        $this->assertStringNotContainsString('<col min="18" max="18" width="12.71" hidden="1"', $sheet);
        $this->assertSame(['Songwon', '1', '2', '9200', '2004.38', '9200', '1200', '400', '1300', '100', '10600'],
            array_map($cell, ['B3', 'D3', 'R3', 'S3', 'T3', 'U3', 'V3', 'X3', 'AA3', 'AB3', 'AE3']));
    }

    public function test_worker_wise_ot_has_a_tab_per_site_with_the_months_and_quarters(): void
    {
        [$zip, $cell] = $this->workbook($this->download('worker-ot'));
        $this->assertStringContainsString('<sheet name="Songwon"', $zip->getFromName('xl/workbook.xml'));
        $this->assertSame(['46113', 'Q1 Total', '46296'], [$cell('E1'), $cell('K1'), $cell('U1')]); // April 2026, October 2026
        $this->assertSame(['Ketan Patel', 'Fitter', '12', '1567.5', '15', '2004.38'], array_map($cell, ['B3', 'D3', 'Q3', 'R3', 'U3', 'V3']));
        $this->assertSame('', $cell('E3')); // no salary in April: blank
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('<f>M3+O3+Q3</f>', $sheet);
        $this->assertStringContainsString('<f>SUM(V3:V4)</f>', $sheet);
        $this->assertSame('Total', $cell('B5'));
    }

    public function test_invoice_and_ot_details_has_a_row_per_site(): void
    {
        [, $cell] = $this->workbook($this->download('invoice-ot'));
        $this->assertSame('46296', $cell('C5'));
        $this->assertSame([' Songwon', '2', '1', '552175 + 1569 (Exp)', '200', '15', '2004'], array_map($cell, ['B8', 'C8', 'D8', 'E8', 'F8', 'G8', 'H8']));
    }

    public function test_the_invoice_type_is_read_from_its_lines(): void
    {
        $type = fn (string $text) => OtDetails::invoiceType(new FinanceInvoice(['values' => ['items' => [['description' => $text]]]]));
        $this->assertSame('Bonus and Leave', $type('Bonus and Leave wages FY 25-26'));
        $this->assertSame('WC', $type('WC Policy premium'));
        $this->assertSame('Medical', $type('Mediclaim for workers'));
        $this->assertSame('Manpower', $type('Manpower Supply Charges Oct 26'));
    }

    public function test_users_need_access(): void
    {
        $this->actingAs(User::factory()->user()->create(['permissions' => ['payroll.ot-details' => 'none']]))
            ->get(route('payroll.ot-details'))->assertForbidden();
    }
}
