<?php

namespace Tests\Feature;

use App\Jobs\SendPayslip;
use App\Mail\PayslipMail;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use ZipArchive;

class PayslipDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private SalarySheet $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->company = Company::factory()->create(['establishment_name' => 'Asian Paints']);
        $this->sheet = SalarySheet::create(['company_id' => $this->company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
    }

    private function payslip(array $employee = [], ?SalarySheet $sheet = null): Payslip
    {
        $sheet ??= $this->sheet;

        return Payslip::create([
            'salary_sheet_id' => $sheet->id, 'company_id' => $sheet->company_id, 'month' => $sheet->month,
            'employee_id' => Employee::factory()->create(['company_id' => $sheet->company_id] + $employee)->id,
            'pay_frequency' => 'daily', 'attendance' => ['days_in_month' => 31, 'paid_days' => 26, 'present' => 24, 'half_days' => 0, 'lop' => 0, 'unpaid_leave' => 0, 'week_offs' => 4, 'holidays' => 2, 'ot_hours' => 8],
            'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => 13585]], 'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => 1630]], 'employer' => [],
            'gross_earnings' => 13585, 'total_deductions' => 1630, 'net_pay' => 11955,
        ]);
    }

    private function approve(): void
    {
        $this->sheet->update(['status' => 'approved', 'approved_at' => now()]);
    }

    public function test_a_payslip_downloads_as_a_pdf(): void
    {
        $payslip = $this->payslip(['first_name' => 'Nagendra', 'last_name' => 'Kumar', 'employee_code' => 'SS1883']);

        $response = $this->get(route('payroll.payslips.pdf', $payslip))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('payslip-2026-10-ss1883-nagendra-kumar.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_a_months_payslips_download_together_as_a_zip(): void
    {
        $this->payslip(['first_name' => 'Nagendra', 'employee_code' => 'SS1883']);
        $this->payslip(['first_name' => 'Durgesh', 'employee_code' => 'SS1884']);
        $other = Company::factory()->create();
        $this->payslip(['employee_code' => 'X1'], SalarySheet::create(['company_id' => $other->id, 'month' => '2026-10-01', 'generated_at' => now()]));

        $response = $this->get(route('payroll.salaries.download', ['salary_month' => '2026-10', 'company' => $this->company->uuid]))->assertOk();

        $zip = new ZipArchive;
        $zip->open($response->getFile()->getPathname());
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->sort()->values()->all();
        $this->assertCount(2, $names);
        $this->assertStringStartsWith('payslip-2026-10-ss1883', $names[0]);
        $this->assertStringStartsWith('%PDF', $zip->getFromIndex(0));
        $zip->close();
    }

    public function test_bulk_download_and_email_need_a_month(): void
    {
        $this->payslip();

        $this->get(route('payroll.salaries'))->assertOk()->assertDontSee('Download all (ZIP)')->assertSee('Pick a salary month in Filter');
        $this->get(route('payroll.salaries', ['salary_month' => '2026-10']))->assertSee('Download all (ZIP)')->assertSee('Email all');
        $this->from(route('payroll.salaries'))->get(route('payroll.salaries.download'))->assertSessionHas('error', 'Pick a salary month first.');
        $this->from(route('payroll.salaries'))->post(route('payroll.salaries.email'))->assertSessionHas('error', 'Pick a salary month first.');
    }

    public function test_only_approved_payslips_with_an_employee_email_are_emailed(): void
    {
        Queue::fake();
        $this->payslip(['first_name' => 'Nagendra', 'last_name' => 'Kumar', 'email' => 'nagendra@example.com']);
        $gajanan = $this->payslip(['first_name' => 'Gajanan', 'last_name' => 'Patil', 'email' => null]);

        // Each payslip has its Email button; greyed out, with why, until it can go.
        $this->get(route('payroll.payslips.show', $gajanan))->assertSee('Email to employee')->assertSee('Approve the salary of this month first');
        $this->get(route('payroll.salaries', ['salary_month' => '2026-10']))->assertSee('Approve the salary of this month first');

        $this->post(route('payroll.salaries.email', ['salary_month' => '2026-10']))
            ->assertSessionHas('error', '2 not sent: the salary is not approved yet.');
        Queue::assertNothingPushed();

        $this->approve();
        $this->get(route('payroll.payslips.show', $gajanan))->assertSee('No email on the employee: add it on the employee first.');
        $this->post(route('payroll.salaries.email', ['salary_month' => '2026-10']))
            ->assertSessionHas('status','Emailing the payslip to nagendra@example.com. 1 not sent, no email on the employee: Gajanan Patil.');
        Queue::assertPushed(SendPayslip::class, 1);
    }

    public function test_the_job_mails_the_pdf_and_notes_when(): void
    {
        Mail::fake();
        $this->approve();
        $payslip = $this->payslip(['first_name' => 'Nagendra', 'email' => 'nagendra@example.com']);

        $this->post(route('payroll.payslips.email', $payslip))->assertSessionHas('status');

        Mail::assertSent(PayslipMail::class, function (PayslipMail $mail) {
            [$pdf] = $mail->attachments();
            $this->assertStringStartsWith('payslip-2026-10-', $pdf->as);
            $this->assertStringStartsWith('%PDF', $pdf->attachWith(fn () => null, fn ($data) => $data()));

            return $mail->hasTo('nagendra@example.com') && $mail->envelope()->subject === 'Pay slip for October 2026 — Asian Paints';
        });
        $this->assertSame('nagendra@example.com', $payslip->fresh()->emailed_to);
        $this->get(route('payroll.salaries', ['salary_month' => '2026-10']))->assertSee('Emailed '.now()->format('d M Y'))->assertSee('Email again');
    }

    public function test_payslips_go_out_through_the_payslips_account_when_there_is_one(): void
    {
        Mail::fake();
        $this->approve();
        $payslip = $this->payslip(['email' => 'nagendra@example.com']);

        (new SendPayslip($payslip))->handle();
        Mail::assertSent(PayslipMail::class, fn (PayslipMail $mail) => $mail->mailer === null);

        config(['mail.mailers.payslips' => ['transport' => 'array', 'from' => ['address' => 'payslip@example.com', 'name' => 'Srympex']]]);
        (new SendPayslip($payslip))->handle();
        Mail::assertSent(PayslipMail::class, fn (PayslipMail $mail) => $mail->mailer === 'payslips');
    }
}
