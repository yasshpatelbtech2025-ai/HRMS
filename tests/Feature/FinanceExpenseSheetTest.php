<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\FinanceAnnexure;
use App\Models\FinanceInvoice;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Finance\ExpenseSheet;
use App\Services\Finance\MasterInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finance › Expense Sheet: each client's sales and costs for a month from invoices, annexures and salary, with what
 * is typed, the office expenses, and the firm's Excel sheet.
 */
class FinanceExpenseSheetTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(string $no, string $date, array $items, array $extra = []): FinanceInvoice
    {
        return FinanceInvoice::create($extra + ['invoice_no' => $no, 'invoice_date' => $date, 'customer' => 'X', 'total' => 1,
            'values' => MasterInvoice::normalize(['bill_name' => 'X', 'tax_mode' => 'igst', 'tax_rate' => 18, 'items' => $items])]);
    }

    private function salary(Company $company, float $net, array $deductions, array $employer): void
    {
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        $employee = Employee::factory()->create(['company_id' => $company->id]);
        Payslip::create(['salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
            'attendance' => [], 'gross_earnings' => $net + 500, 'total_deductions' => 500, 'net_pay' => $net, 'earnings' => [],
            'deductions' => collect($deductions)->map(fn ($a, $k) => ['key' => $k, 'amount' => $a])->values()->all(),
            'employer' => collect($employer)->map(fn ($a, $k) => ['key' => $k, 'amount' => $a])->values()->all()]);
    }

    public function test_the_month_an_invoice_is_for(): void
    {
        $at = fn (string $date, string $text, ?string $for = null) => $this->invoice(uniqid(), $date, [['description' => $text, 'amount' => '1']], ['for_month' => $for])->serviceMonth()->format('Y-m');

        $this->assertSame('2026-10', $at('2026-11-19', 'Labour Supply - Oct 26'));                       // raised the month after
        $this->assertSame('2026-10', $at('2026-10-30', 'Guest House Rent for the month of Nov 26'));      // a later month named: its date's
        $this->assertSame('2026-10', $at('2026-10-26', 'Bonus for October 25 to September 26'));          // a year's bonus: its date's
        $this->assertSame('2026-10', $at('2026-10-30', 'Helper, 23-Sep-26 to 22-Oct-26'));                // the later on a tie
        $this->assertSame('2026-10', $at('2026-10-28', 'Supply for Oct 26 / OT for Oct 26 / PF of Sep 26')); // the one named most
        $this->assertSame('2026-11', $at('2026-11-05', 'WC Policy'));                                     // none named
        $this->assertSame('2026-09', $at('2026-11-05', 'Labour Supply - Oct 26', '2026-09-01'));          // as set
    }

    public function test_the_sheet_from_invoices_annexures_and_salary_with_what_is_typed(): void
    {
        $this->actingAs(User::factory()->create());
        $daramic = Company::factory()->create(['establishment_name' => 'Daramic', 'contract' => 'Direct']);
        $micron = Company::factory()->create(['establishment_name' => 'Micron Semiconductor - WWSS', 'contract' => 'WWSS']);
        $songwon = Company::factory()->create(['establishment_name' => 'Songwon - TOESL', 'contract' => 'Tosel']);

        // Daramic: an October invoice raised in November (before GST: 1,000), with a credit note.
        $this->invoice('26/27-1', '2026-11-02', [['description' => 'Manpower - Oct 26', 'amount' => '1000']], ['company_id' => $daramic->id, 'credit_note' => 100]);
        $this->invoice('26/27-2', '2026-10-05', [['description' => 'Manpower - Sep 26', 'amount' => '777']], ['company_id' => $daramic->id]);
        $this->invoice('26/27-3', '2026-11-02', [['description' => 'Cancelled - Oct 26', 'amount' => '999']], ['company_id' => $daramic->id, 'status' => 'Cancelled']);
        $this->salary($daramic, 600, ['pf' => 72, 'esi' => 5, 'pt' => 200], ['employer_eps' => 50, 'employer_epf' => 28, 'employer_pf_admin' => 6, 'employer_esi' => 20]);
        // Micron (WWSS): sales are its annexure's total.
        FinanceAnnexure::create(['company_id' => $micron->id, 'month' => '2026-10-01', 'title' => 'Annexure - 1', 'type' => 'manpower', 'values' => [], 'total' => 5000]);
        $this->salary($micron, 3000, ['pf' => 100, 'esi' => 10, 'pt' => 200], ['employer_eps' => 50, 'employer_epf' => 40, 'employer_pf_admin' => 10, 'employer_esi' => 30]);
        $this->salary($songwon, 2000, [], []);

        $sheet = ExpenseSheet::build(CarbonImmutable::parse('2026-10-01'));
        $rows = collect($sheet['rows'])->keyBy('name');
        $this->assertSame(['Daramic', 'Songwon - TOESL', 'Micron Semiconductor - WWSS'], $rows->keys()->all()); // Contract, Toesl, WWSS
        $this->assertSame(['Contract', 'Toesl', 'WWSS'], $rows->pluck('group')->all());
        $this->assertEquals(['sales' => 1000, 'credit' => 100, 'salary' => 600, 'bonus' => 0, 'esic' => 25, 'pf' => 156, 'pt' => 200], $rows['Daramic']['fetched']);
        $this->assertEquals(['sales' => 5000, 'credit' => 0, 'salary' => 3000, 'bonus' => 0, 'esic' => 40, 'pf' => 200, 'pt' => 200], $rows['Micron Semiconductor - WWSS']['fetched']);
        $this->assertEquals(900 - 981, $rows['Daramic']['amounts']['profit']); // 1000 − 100 − (600 + 25 + 156 + 200)

        $this->get(route('finance.expenses', ['month' => '2026-10']))->assertOk()
            ->assertSee('Expense Sheet')->assertSee('October 2026')->assertSee('Micron Semiconductor - WWSS')->assertSee('Office Salary');

        // Typed: WC and a bonus sum for Micron, its salary changed; a client not in the HRMS; the office expenses.
        $micronKey = 'c'.$micron->id;
        $this->post(route('finance.expenses.save'), ['month' => '2026-10', 'rows' => [
            $micronKey => ['group' => 'WWSS', 'salary' => '2,900', 'wc' => '500', 'bonus' => '100+200', 'pf' => '200'],
            'nx1' => ['name' => 'TOESL PT', 'group' => 'Toesl', 'sales' => '9300', 'pt' => '3600'],
            'nx2' => ['name' => '', 'sales' => ''],
        ], 'office' => [['label' => 'Office Rent', 'amount' => '26000'], ['label' => 'Courier', 'amount' => '1340'], ['label' => '', 'amount' => '']]])
            ->assertRedirect(route('finance.expenses', ['month' => '2026-10']))->assertSessionHasNoErrors();

        $sheet = ExpenseSheet::build(CarbonImmutable::parse('2026-10-01'));
        $rows = collect($sheet['rows'])->keyBy('name');
        $this->assertSame(['salary' => '2,900', 'bonus' => '100+200', 'wc' => '500'], $rows['Micron Semiconductor - WWSS']['typed']); // PF as the HRMS's is no change
        $this->assertEquals(5000 - (2900 + 300 + 500 + 40 + 200 + 200), $rows['Micron Semiconductor - WWSS']['amounts']['profit']);
        $this->assertEquals(9300 - 3600, $rows['TOESL PT']['amounts']['profit']);
        $this->assertSame('Toesl', $rows['TOESL PT']['group']);
        $this->assertEquals(27340, $sheet['office_total']);
        $this->assertEquals(round($sheet['totals']['profit'] - 27340, 2), $sheet['net']);

        // The next month starts from these office expenses.
        $next = ExpenseSheet::build(CarbonImmutable::parse('2026-11-01'));
        $this->assertSame([['label' => 'Office Rent', 'amount' => '26000'], ['label' => 'Courier', 'amount' => '1340']], $next['office']);
        $this->assertSame('October 2026', $next['office_from']);

        $this->post(route('finance.expenses.save'), ['month' => '2026-10', 'rows' => [$micronKey => ['wc' => 'abc']]])->assertSessionHasErrors();

        // The firm's Excel sheet: title, a row per client, typed sums as formulas, totals, office expenses and the net.
        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        file_put_contents($path, $this->get(route('finance.expenses.download', ['month' => '2026-10']))->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('EXP Sheet - Oct 2026', $zip->getFromName('xl/sharedStrings.xml'));
        $this->assertStringContainsString('<sheet name="Oct 26"', $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('<t>Daramic</t>', $xml);
        $this->assertStringContainsString('<f>100+200</f><v>300</v>', $xml);
        $this->assertStringContainsString('<f>D4-E4</f>', $xml);
        $this->assertStringContainsString('<f>SUM(D4:D7)</f>', $xml);
        $this->assertStringContainsString('<t>Office Exp -Oct 26</t>', $xml);
        $this->assertStringContainsString('<t>Office Rent</t>', $xml);
        $this->assertMatchesRegularExpression('~<f>U8-U\d+</f>~', $xml);
    }

    public function test_users_need_access(): void
    {
        $this->actingAs(User::factory()->user()->create());
        $this->get(route('finance.expenses'))->assertForbidden();
    }
}
