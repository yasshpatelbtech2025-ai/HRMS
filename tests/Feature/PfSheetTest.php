<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Money › PF: a company's PF sheet for a month, its Excel / PDF and the EPFO ECR file.
 */
class PfSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pf_sheet_and_ecr_file_for_a_company_and_month(): void
    {
        $company = Company::factory()->create(['establishment_name' => 'Grasim - WWS']);
        $other = Company::factory()->create(['establishment_name' => 'Abbott']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        $payslip = fn (array $employee, array $attributes) => Payslip::create($attributes + [
            'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
            'employee_id' => Employee::factory()->create(['company_id' => $company->id] + $employee)->id, 'total_deductions' => 0, 'net_pay' => 0, 'employer' => [],
        ]);
        $payslip(['employee_code' => 'SS0001', 'first_name' => 'Gopal', 'last_name' => 'Bhat', 'uan_code' => '101209880378'], [
            'attendance' => ['lop' => 2], 'gross_earnings' => 18000.4, 'earnings' => [['key' => 'basic', 'amount' => 12000]],
            'deductions' => [['key' => 'pf', 'amount' => 1440]],
            'employer' => [['key' => 'employer_eps', 'amount' => 999.6], ['key' => 'employer_epf', 'amount' => 440.4]],
        ]);
        $payslip(['employee_code' => 'SS0002', 'first_name' => 'Ravi', 'last_name' => 'Shah', 'uan_code' => null], [
            'attendance' => [], 'gross_earnings' => 9000, 'earnings' => [['key' => 'basic', 'amount' => 9000]], 'deductions' => [['key' => 'pf', 'amount' => 1080]],
        ]);
        $payslip(['employee_code' => 'SS0003', 'first_name' => 'No', 'last_name' => 'Pf', 'uan_code' => '101209880999'], [
            'attendance' => [], 'gross_earnings' => 30000, 'earnings' => [['key' => 'basic', 'amount' => 30000]], 'deductions' => [],
        ]);

        $this->actingAs(User::factory()->create());
        $this->get(route('pf.index'))->assertOk()->assertSee('Choose a company')->assertSee('Grasim - WWS')->assertDontSee('PF Contribution Statement');
        $this->get(route('pf.index', ['company' => $company->uuid, 'month' => '2026-10']))->assertOk()
            ->assertSeeInOrder(['PF Contribution Statement', 'October 2026', 'SS0001', 'Gopal Bhat', '101209880378', '12,000.00', 'TOTAL PF'])
            ->assertSee('no 12-digit UAN')->assertSee('SS0002 Ravi Shah')->assertSee('ECR file');
        $this->get(route('pf.index', ['company' => $other->uuid, 'month' => '2026-10']))->assertOk()->assertSee('No salary has been generated for Abbott for October 2026');

        $ecr = $this->get(route('pf.download', [$company, 'ecr', 'month' => '2026-10']))->assertOk()->streamedContent();
        $this->assertSame("101209880378#~#GOPAL BHAT#~#18000#~#12000#~#12000#~#12000#~#1440#~#1000#~#440#~#2#~#0\n", $ecr);
        $this->assertStringContainsString('spreadsheetml', $this->get(route('pf.download', [$company, 'xlsx', 'month' => '2026-10']))->assertOk()->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $this->get(route('pf.download', [$company, 'pdf', 'month' => '2026-10']))->assertOk()->streamedContent());
        $this->get(route('pf.download', [$other, 'ecr', 'month' => '2026-10']))->assertNotFound();
    }

    public function test_users_need_access_to_pf(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));
        $this->get(route('pf.index'))->assertForbidden();
    }
}
