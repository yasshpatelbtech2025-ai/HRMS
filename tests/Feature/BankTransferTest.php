<?php

namespace Tests\Feature;

use App\Models\BankPayment;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class BankTransferTest extends TestCase
{
    use RefreshDatabase;

    private Company $hindalco;

    private Company $agrwal;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        $this->actingAs($this->admin);
        $this->hindalco = Company::factory()->create(['establishment_name' => 'Hindalco - WWSS', 'bank_narration_code' => 'HINDALCO']);
        $this->agrwal = Company::factory()->create(['establishment_name' => 'Agrwal Metal - WWSS', 'bank_narration_code' => 'AGRWAL']);
    }

    private function worker(Company $company, string $code, array $attributes = []): Employee
    {
        return Employee::factory()->create($attributes + [
            'company_id' => $company->id, 'employee_code' => $code, 'first_name' => 'Thakor', 'middle_name' => null, 'last_name' => 'SatishKumar',
            'account_number' => '20462608048', 'ifsc_code' => 'SBIN0002670', 'bank_name' => 'State Bank of India', 'email' => strtolower($code).'@example.com',
        ]);
    }

    private function salary(Company $company, array $pay, bool $approved = true): SalarySheet
    {
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-09-01', 'generated_at' => now(), 'status' => $approved ? 'approved' : 'not_approved']);
        foreach ($pay as [$employee, $net]) {
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-09-01', 'pay_frequency' => 'monthly',
                'attendance' => [], 'earnings' => [], 'deductions' => [], 'employer' => [], 'gross_earnings' => $net, 'total_deductions' => 0, 'net_pay' => $net,
            ]);
        }

        return $sheet;
    }

    private function check(array $companies, string $date = '2026-10-05')
    {
        return $this->get(route('finance.bank.check', ['month' => '2026-09', 'date' => $date, 'companies' => array_map(fn ($c) => $c->uuid, $companies)]));
    }

    private function make(array $companies, $response, string $date = '2026-10-05')
    {
        $lines = $response->viewData('check')['lines'];

        return $this->post(route('finance.bank.store'), [
            'month' => '2026-09', 'date' => $date, 'companies' => array_map(fn ($c) => $c->uuid, $companies),
            'payslips' => array_column($lines, 'payslip_id'), 'total' => $response->viewData('check')['total'], 'confirm' => 1,
        ]);
    }

    public function test_the_file_pays_exact_net_pay_in_the_bank_format(): void
    {
        $satish = $this->worker($this->agrwal, 'SS1766');
        $sandip = $this->worker($this->hindalco, 'SS1724', ['first_name' => 'Prajapati', 'middle_name' => 'Sandipkumar', 'last_name' => 'Maganbhai',
            'account_number' => '50100517307813', 'ifsc_code' => ' hdfc0004819', 'bank_name' => "\u{00A0}Hdfc Bank", 'email' => '']);
        $big = $this->worker($this->hindalco, 'SS1720', ['first_name' => 'Dodiya', 'middle_name' => 'Sanjay', 'last_name' => 'Sinh', 'account_number' => '045701511214', 'ifsc_code' => 'ICIC0000457', 'bank_name' => 'ICICI Bank Ltd', 'email' => 'sanjay@example.com']);
        $this->salary($this->agrwal, [[$satish, '26851.53']]);
        $this->salary($this->hindalco, [[$sandip, '27917.00'], [$big, '250000.10']]);

        $this->get(route('finance.bank', ['month' => '2026-09']))->assertOk()->assertSee('Agrwal Metal - WWSS')->assertSee('HINDALCO')->assertSee('Approved');

        $check = $this->check([$this->hindalco, $this->agrwal])->assertOk()
            ->assertSee('Workers paid')->assertSeeText('304,768.63')->assertSee('admin@srympex.com');
        $this->assertSame('304768.63', $check->viewData('check')['total']);
        $this->make([$this->hindalco, $this->agrwal], $check)->assertSessionHasNoErrors()->assertRedirect();

        $payment = BankPayment::sole();
        $this->get(route('finance.bank.show', $payment))->assertOk()->assertSee('BT-20261005-1')->assertSee('Cancel bank file')->assertSee('HINDALCOSALSEP26');
        $this->get(route('finance.bank'))->assertSee('BT-20261005-1')->assertSee('Upload file (.txt)');
        $this->assertSame('BT-20261005-1', $payment->reference);
        $this->assertSame('304768.63', (string) $payment->total);
        $text = $this->get(route('finance.bank.download', [$payment, 'txt']))->assertOk()->getContent();
        $lines = explode("\r\n", trim($text));

        // Ordered by company, then employee code. Every line has 28 fields (27 commas).
        $this->assertSame([
            'N,1,20462608048,26851.53,Thakor SatishKumar,,,,,,,,SATISHKUMAR,AGRWALSALSEP26,AGRWALSALSEP26,AGRWALSALSEP26,,,,,,,05/10/2026,,SBIN0002670,STATE BANK OF INDIA,,ss1766@example.com',
            'R,2,045701511214,250000.1,Dodiya Sanjay Sinh,,,,,,,,SANJAY,HINDALCOSALSEP26,HINDALCOSALSEP26,HINDALCOSALSEP26,,,,,,,05/10/2026,,ICIC0000457,ICICI BANK LTD,,sanjay@example.com',
            'I,3,50100517307813,27917,Prajapati Sandipkumar Maganbhai,,,,,,,,SANDIPKUMAR,HINDALCOSALSEP26,HINDALCOSALSEP26,HINDALCOSALSEP26,,,,,,,05/10/2026,,HDFC0004819,HDFC BANK,,admin@srympex.com',
        ], $lines);
        foreach ($lines as $line) {
            $this->assertSame(27, substr_count($line, ','));
        }

        // The salaries are marked paid on the payment date.
        $this->assertSame('2026-10-05', SalarySheet::where('company_id', $this->hindalco->id)->first()->paid_date->toDateString());
    }

    public function test_excel_keeps_account_numbers_as_text_and_amounts_exact(): void
    {
        $this->salary($this->agrwal, [[$this->worker($this->agrwal, 'SS1767', ['account_number' => '03440100077703']), '19315.05']]);
        $this->make([$this->agrwal], $this->check([$this->agrwal]));
        $response = $this->get(route('finance.bank.download', [BankPayment::sole(), 'xlsx']))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();

        // Every part of the file is well-formed XML (Excel refuses a damaged file), and it is the firm's own layout.
        $zip = new \ZipArchive;
        $zip->open($path);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertTrue((new \DOMDocument)->loadXML($zip->getFromName($name)), "$name is not well-formed");
            }
        }
        $template = new \ZipArchive;
        $template->open(resource_path('templates/hdfc-bank-file.xlsx'));
        $this->assertSame($template->getFromName('xl/styles.xml'), $zip->getFromName('xl/styles.xml'));
        $this->assertStringContainsString('<c r="C6" s="29" t="inlineStr"><is><t xml:space="preserve">03440100077703</t>', $zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('Target="mailto:ss1767@example.com"', $zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels'));
        $this->assertStringContainsString("<sheet name=\"05-10-2026\"", $zip->getFromName('xl/workbook.xml'));
        $zip->close();
        $template->close();

        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->cells);
            }
        }
        $reader->close();

        $this->assertSame('Transaction Type  NEFT/RTGS', $rows[0][0]);
        $this->assertSame('Open Notepad and Copy Below Data', $rows[0][28]);
        $this->assertSame('Mandatory', $rows[3][0]);
        $this->assertSame('03440100077703', $rows[5][2]); // text, leading zero kept
        $this->assertEqualsWithDelta(19315.05, $rows[5][3], 0.0001);
        $this->assertStringStartsWith('=A6&","&B6&","&C6&","&D6&","&E6', (string) $rows[5][28]);
        $this->assertCount(6, $rows); // 5 guide rows and the one payment, no empty rows
    }

    public function test_workers_with_problems_are_left_out_and_listed(): void
    {
        $ok = $this->worker($this->hindalco, 'SS1');
        $noAccount = $this->worker($this->hindalco, 'SS2', ['account_number' => null]);
        $badIfsc = $this->worker($this->hindalco, 'SS3', ['account_number' => '111222333', 'ifsc_code' => 'SBI0002670']);
        $zero = $this->worker($this->hindalco, 'SS4', ['account_number' => '444555666']);
        $twinA = $this->worker($this->hindalco, 'SS5', ['account_number' => '777888999']);
        $twinB = $this->worker($this->hindalco, 'SS6', ['account_number' => '777888999']);
        $this->salary($this->hindalco, [[$ok, '1000.00'], [$noAccount, '1000.00'], [$badIfsc, '1000.00'], [$zero, '0.00'], [$twinA, '1000.00'], [$twinB, '1000.00']]);

        $check = $this->check([$this->hindalco])->assertOk()
            ->assertSee('No bank account number.')->assertSee('is not valid')->assertSee('nothing to pay')->assertSee('also given for another worker');
        $this->assertSame(1, $check->viewData('check')['count']);
        $this->assertCount(5, $check->viewData('check')['left_out']);
        $this->assertSame('1000.00', $check->viewData('check')['total']);
    }

    public function test_only_approved_salaries_with_a_narration_code_can_be_paid(): void
    {
        $this->salary($this->agrwal, [[$this->worker($this->agrwal, 'SS1'), '500.00']], approved: false);
        $this->check([$this->agrwal])->assertSee('not approved yet')->assertDontSee('Make bank file');

        $this->hindalco->update(['bank_narration_code' => null]);
        $this->salary($this->hindalco, [[$this->worker($this->hindalco, 'SS2'), '500.00']]);
        $this->check([$this->hindalco])->assertSee('has no bank narration code')->assertDontSee('Make bank file');
    }

    public function test_a_salary_is_never_paid_twice_and_stays_locked_until_the_file_is_cancelled(): void
    {
        $sheet = $this->salary($this->hindalco, [[$this->worker($this->hindalco, 'SS1'), '1500.59']]);
        $first = $this->check([$this->hindalco]);
        $this->make([$this->hindalco], $first)->assertSessionHasNoErrors();

        // Same check posted again: refused, nothing new made.
        $this->make([$this->hindalco], $first)->assertSessionHasErrors('confirm');
        $again = $this->check([$this->hindalco])->assertSee('Already paid in bank file BT-20261005-1');
        $this->assertSame(0, $again->viewData('check')['count']);
        $this->assertSame(1, BankPayment::count());

        // The approval cannot be undone while the file stands, even by the director (who alone can undo one).
        $this->actingAs(User::factory()->create(['role' => 'director']))->put(route('payroll.unapprove', $sheet))->assertSessionHas('error');
        $this->assertTrue($sheet->fresh()->isApproved());
        $this->actingAs($this->admin);

        $payment = BankPayment::sole();
        $this->put(route('finance.bank.cancel', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->put(route('finance.bank.cancel', $payment), ['reason' => 'Upload rejected'])->assertSessionHas('status');
        $this->assertTrue($payment->fresh()->isCancelled());
        $this->assertNull($sheet->fresh()->paid_date);

        // Free to pay in a new file now.
        $this->make([$this->hindalco], $this->check([$this->hindalco], '2026-10-06'), '2026-10-06')->assertSessionHasNoErrors();
        $this->assertSame(2, BankPayment::count());
    }

    public function test_a_test_file_marks_nothing_paid_and_can_use_unapproved_salary(): void
    {
        $worker = $this->worker($this->hindalco, 'SS1');
        $sheet = $this->salary($this->hindalco, [[$worker, '1500.59']], approved: false);
        $sheet->update(['paid_date' => '2026-10-01']); // a paid date typed in Salary Generate

        $this->check([$this->hindalco])->assertSee('not approved yet');
        $check = $this->get(route('finance.bank.check', ['month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid], 'test' => 1]))
            ->assertOk()->assertSee('TEST FILE')->assertSee('Make TEST file')->assertDontSee('not approved yet');
        $this->post(route('finance.bank.store'), [
            'month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid], 'test' => 1,
            'payslips' => array_column($check->viewData('check')['lines'], 'payslip_id'), 'total' => '1500.59', 'confirm' => 1,
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $payment = BankPayment::sole();
        $this->assertTrue($payment->is_test);
        $this->assertSame('TEST-20261005-1', $payment->reference);
        $this->assertSame('2026-10-01', $sheet->fresh()->paid_date->toDateString()); // untouched
        $this->assertStringContainsString('1500.59', $this->get(route('finance.bank.download', [$payment, 'txt']))->getContent());
        $this->assertStringStartsWith('TEST-HDFC-salary-SEP26-20261005-', $payment->fileName());
        $this->get(route('finance.bank'))->assertSee('TEST')->assertSee('nothing marked paid');

        // Not "already paid": a real file can still pay the worker once approved.
        $sheet->update(['status' => 'approved']);
        $real = $this->check([$this->hindalco], '2026-10-06');
        $this->assertSame(1, $real->viewData('check')['count']);

        // Cancelling the test file leaves the typed paid date alone.
        $this->put(route('finance.bank.cancel', $payment), ['reason' => 'test'])->assertSessionHas('status');
        $this->assertSame('2026-10-01', $sheet->fresh()->paid_date->toDateString());
    }


    public function test_a_salary_in_a_test_file_can_still_be_generated_again_and_deleted(): void
    {
        // Asian Paints, 17 Nov 2026: generating the salary again failed (500) because a test file held its payslips.
        $worker = $this->worker($this->hindalco, 'SS1');
        $sheet = $this->salary($this->hindalco, [[$worker, '1500.59']], approved: false);
        $check = $this->get(route('finance.bank.check', ['month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid], 'test' => 1]));
        $this->post(route('finance.bank.store'), [
            'month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid], 'test' => 1,
            'payslips' => array_column($check->viewData('check')['lines'], 'payslip_id'), 'total' => '1500.59', 'confirm' => 1,
        ])->assertSessionHas('status');
        $line = \App\Models\BankPaymentLine::sole();

        $worker->salaryElements()->create(['element' => 'basic', 'monthly' => 20000, 'yearly' => 240000]);
        $this->post(route('payroll.generate'), ['company_id' => $this->hindalco->id, 'salary_month' => '2026-09'])->assertSessionHasNoErrors();
        $this->assertSame(1, $sheet->payslips()->count());
        // The test file keeps what it paid; only its link to the old payslip goes.
        $this->assertNull($line->fresh()->payslip_id);
        $this->assertSame('1500.59', number_format((float) $line->fresh()->amount, 2, '.', ''));
        $this->assertStringContainsString('1500.59', $this->get(route('finance.bank.download', [BankPayment::sole(), 'txt']))->getContent());

        // And the salary can be deleted.
        $this->delete(route('payroll.destroy', $sheet))->assertSessionHas('status');
        $this->assertNull($line->fresh()->salary_sheet_id);
    }

    public function test_a_change_after_checking_stops_the_file(): void
    {
        $worker = $this->worker($this->hindalco, 'SS1');
        $this->salary($this->hindalco, [[$worker, '1000.00']]);
        $check = $this->check([$this->hindalco]);
        Payslip::where('employee_id', $worker->id)->update(['net_pay' => '1200.00']);

        $this->make([$this->hindalco], $check)->assertSessionHasErrors('confirm');
        $this->assertSame(0, BankPayment::count());
    }

    public function test_the_confirmation_box_must_be_ticked(): void
    {
        $this->salary($this->hindalco, [[$this->worker($this->hindalco, 'SS1'), '1000.00']]);
        $check = $this->check([$this->hindalco]);
        $this->post(route('finance.bank.store'), [
            'month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid],
            'payslips' => array_column($check->viewData('check')['lines'], 'payslip_id'), 'total' => '1000.00',
        ])->assertSessionHasErrors('confirm');
        $this->assertSame(0, BankPayment::count());
    }

    public function test_bank_transfer_is_under_finance_now(): void
    {
        $this->get('/payroll/bank')->assertRedirect('/finance/bank');
        $this->get(route('finance.bank'))->assertOk()->assertSee(route('finance.bank'), false);
        $this->assertSame('/finance/bank', parse_url(route('finance.bank'), PHP_URL_PATH));
        $this->assertSame('finance.bank', \App\Support\PageAccess::tabFor('finance.bank.show'));
    }

    public function test_only_admins_can_use_bank_transfer(): void
    {
        $this->actingAs(User::factory()->user([$this->hindalco])->create());
        $this->get(route('finance.bank'))->assertForbidden();
        $this->get(route('finance.bank.check', ['month' => '2026-09', 'date' => '2026-10-05', 'companies' => [$this->hindalco->uuid]]))->assertForbidden();
    }

    public function test_narration_code_is_saved_on_the_company(): void
    {
        $this->put(route('company.update', $this->agrwal), ['establishment_name' => 'Agrwal Metal - WWSS', 'bank_narration_code' => 'agr wal'])
            ->assertSessionHasNoErrors();
        $this->assertSame('AGRWAL', $this->agrwal->fresh()->bank_narration_code);
        $this->put(route('company.update', $this->agrwal), ['establishment_name' => 'Agrwal Metal - WWSS', 'bank_narration_code' => 'AGR-WAL'])
            ->assertSessionHasErrors('bank_narration_code');
    }
}
