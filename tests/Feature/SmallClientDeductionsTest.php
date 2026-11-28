<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Songwon - TOESL, October 2026: 17 workers, no PF or PT on the salary. Srympex is the employer,
 * so PF, ESI, PT and LWF go by Srympex's staff across every client, not one client's; and PF is
 * everyone's, on basic up to the ceiling (₹25,000 from October 2026).
 */
class SmallClientDeductionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_small_client_gets_pf_pt_and_esi_as_srympex_is_the_employer(): void
    {
        Carbon::setTestNow('2026-11-17 12:00:00');
        $this->actingAs(User::factory()->create());
        $songwon = Company::factory()->create(['establishment_name' => 'Songwon - TOESL']);
        PayrollSetting::create(['company_id' => $songwon->id, 'calculation_method' => 'standard', 'salary_basis' => 'monthly', 'pf_effect_on' => 'basic', 'esi_effect_on' => 'basic']);
        // Srympex's other clients: 30 workers elsewhere.
        Employee::factory()->count(30)->create(['company_id' => Company::factory()->create()->id]);

        $worker = fn (string $code, float $basic, float $hra) => tap(Employee::factory()->create(['company_id' => $songwon->id, 'employee_code' => $code,
            'date_of_joining' => '2026-01-01', 'pay_frequency' => 'monthly']), function (Employee $e) use ($basic, $hra) {
                $e->salaryElements()->create(['element' => 'basic', 'monthly' => $basic, 'yearly' => $basic * 12]);
                $e->salaryElements()->create(['element' => 'hra', 'monthly' => $hra, 'yearly' => $hra * 12]);
                foreach (range(1, 31) as $day) {
                    AttendanceDay::create(['company_id' => $e->company_id, 'employee_id' => $e->id, 'work_date' => sprintf('2026-10-%02d', $day), 'code' => 'P', 'ot_hours' => 0]);
                }
            });
        $amesh = $worker('SS0157', 13351, 5018.86);
        $kamlesh = $worker('SS0164', 16359.04, 9815.43);

        $this->post(route('payroll.generate'), ['company_id' => $songwon->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();
        $line = fn (Employee $e, string $list, string $key) => collect(Payslip::where('employee_id', $e->id)->sole()->{$list})->firstWhere('key', $key)['amount'] ?? null;

        // PF 12% of basic (under the ₹25,000 ceiling, so Kamlesh's 16,359 too), PT 200 at 12,000 and over.
        $this->assertEquals([1602, 1963], [$line($amesh, 'deductions', 'pf'), $line($kamlesh, 'deductions', 'pf')]);
        $this->assertEquals([200, 200], [$line($amesh, 'deductions', 'pt'), $line($kamlesh, 'deductions', 'pt')]);
        // ESI on basic (+ PH + OT) for those whose basic is 21,000 or less, however large the gross (Kamlesh: 26,174 gross).
        $this->assertEquals([101, 123], [$line($amesh, 'deductions', 'esi'), $line($kamlesh, 'deductions', 'esi')]);

        // Before October the ceiling was ₹15,000.
        $this->assertSame(15000.0, \App\Services\Payroll\PayrollCalculator::pfWageCeiling(CarbonImmutable::parse('2026-09-01')));
    }
}
