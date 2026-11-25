<?php

namespace Tests\Feature;

use App\Actions\SaveEmployee;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Services\Payroll\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Configs › Payroll › Salary basis: a company pays monthly or daily and its
 * employees follow it unless they have a pay frequency of their own. On the
 * wage register, daily-rate employees are paid as on the daily wage sheets
 * (Marico, GHCL, Micron and the other Thermax sites, October 2026 formulas).
 */
class SalaryBasisTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private PayrollSetting $setting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create(['establishment_name' => 'Thermax Ltd C/O Marico Ltd']);
        $this->setting = PayrollSetting::create([
            'company_id' => $this->company->id, 'calculation_method' => 'wage_register', 'salary_basis' => 'daily',
            'bonus_frequency' => 'monthly', 'esi_effect_on' => 'basic',
        ]);
    }

    /** @param  array<string, float>  $salary  elements per day */
    private function dailyEmployee(array $salary): Employee
    {
        $shift = Shift::factory()->for($this->company)->create([
            'wo_ph_work_pay' => 'ot', 'pay_daily_rate_on_wo_ph' => false,
            'ot_effect_on' => 'basic', 'ot_rate' => 'double', 'ph_ot_effect_on' => 'basic', 'ph_ot_rate' => 'double',
        ]);
        $employee = Employee::factory()->create([
            'company_id' => $this->company->id, 'shift_id' => $shift->id, 'pay_frequency' => 'daily', 'daily_hour' => 8,
            'position_id' => Position::factory()->for($this->company)->create(['name' => 'Helper', 'minimum_wage' => 513.50])->id,
        ]);
        foreach ($salary as $element => $amount) {
            $employee->salaryElements()->create(['element' => $element, 'daily' => $amount]);
        }
        $employee->salaryElements()->create(['element' => 'bonus', 'monthly' => 8.33, 'yearly' => 0]);

        return $employee->fresh(['shift', 'salaryElements', 'position']);
    }

    /** October 2026, Sundays off, the first $present working days present with 8 hours and the given overtime on the 2nd. */
    private function october(int $present, float $ot = 0): array
    {
        $days = [];
        $worked = 0;
        for ($day = CarbonImmutable::parse('2026-10-01'); $day->month === 10; $day = $day->addDay()) {
            $status = $day->isSunday() ? 'WO' : ($worked++ < $present ? 'P' : 'A');
            $days[$day->toDateString()] = [
                'status' => $status, 'leavePaid' => false, 'holiday' => null,
                'hours' => $status === 'P' ? 8.0 : 0.0, 'ot' => $day->day === 2 ? $ot : 0.0,
            ];
        }

        return ['days' => $days, 'totals' => []];
    }

    private function amount(array $lines, string $key): float
    {
        return (float) collect($lines)->firstWhere('key', $key)['amount'];
    }

    public function test_a_daily_rate_employee_is_paid_as_on_the_daily_wage_sheet(): void
    {
        // Helper on ₹513.50 basic and ₹126.65 HRA a day, 25 days present, 10 hours overtime.
        $employee = $this->dailyEmployee(['basic' => 513.50, 'hra' => 126.65]);
        $result = app(PayrollCalculator::class)->calculate($employee, CarbonImmutable::parse('2026-10-01'), $this->october(25, 10), $this->setting, 7);

        $this->assertEquals(25, $result['attendance']['paid_days'], 'week-offs are not paid on the daily sheets');
        $this->assertEquals(12837.50, $this->amount($result['earnings'], 'basic'), '513.50 × 25');
        $this->assertEquals(3166.25, $this->amount($result['earnings'], 'hra'));
        $this->assertEquals(1069.36, $this->amount($result['earnings'], 'bonus'), '8.33% of the ₹513.50 minimum wage × 25');
        $this->assertNull(collect($result['earnings'])->firstWhere('key', 'round_off'), 'daily wages are not rounded');
        $this->assertEquals(1283.75, $this->amount($result['earnings'], 'overtime'), '10 hrs × 513.50 ÷ 8 × 2 = 128.375, not rounded');
        $this->assertEquals(18356.86, $result['gross']);

        $this->assertEquals(1541, $this->amount($result['deductions'], 'pf'), 'ROUNDUP(12% of 12,837.50)');
        $this->assertEquals(106, $this->amount($result['deductions'], 'esi'), 'ROUND(0.75% of 12,837.50 + 1,283.75): basic ₹513.50 a day is under ₹808');
        $this->assertEquals(200, $this->amount($result['deductions'], 'pt'));
        $this->assertEquals(16509.86, $result['net'], 'net pay is not rounded');

        $employerPf = $this->amount($result['employer'], 'employer_eps') + $this->amount($result['employer'], 'employer_epf') + $this->amount($result['employer'], 'employer_pf_admin');
        $this->assertEquals(1669, $employerPf, 'ROUNDUP(13% of 12,837.50)');
        $this->assertEquals(459, $this->amount($result['employer'], 'employer_esi'));
    }

    public function test_holidays_on_the_daily_sheet_are_paid_by_the_day_without_a_shift(): void
    {
        // GHCL, from its Form 16 attendance sheet: no shift; 24 days present, two of them holidays worked (one
        // a half day) with 4 hours overtime that day, one holiday taken, 6 hours overtime on another day.
        $employee = $this->dailyEmployee(['basic' => 512.50]);
        $employee->update(['shift_id' => null, 'daily_hour' => null]);
        $attendance = $this->october(24, 6);
        $attendance['days']['2026-10-02'] = ['status' => 'P', 'holiday' => 'Gandhi Jayanti', 'mark' => 'P', 'ot' => 4.0] + $attendance['days']['2026-10-02'];
        $attendance['days']['2026-10-03'] = ['status' => 'HD', 'holiday' => 'Holiday', 'mark' => 'H', 'ot' => 0.0] + $attendance['days']['2026-10-03'];
        $attendance['days']['2026-10-05'] = ['status' => 'PH', 'holiday' => 'Holiday', 'mark' => 'PH'] + $attendance['days']['2026-10-05'];
        $attendance['days']['2026-10-06']['ot'] = 6.0;

        $result = app(PayrollCalculator::class)->calculate($employee->fresh(['shift', 'salaryElements', 'position']), CarbonImmutable::parse('2026-10-01'), $attendance, $this->setting, 17);

        $this->assertEquals(24, $result['attendance']['paid_days'], '22 present + the holiday worked as a half day (a full paid day) + the holiday taken');
        $this->assertEquals(1.5, $result['attendance']['ph_days']);
        $this->assertEquals(1537.50, $this->amount($result['earnings'], 'ph_wages'), '1.5 days × 2 × 512.50, as on the August sheet');
        $this->assertEquals(1281.25, $this->amount($result['earnings'], 'overtime'), '10 hrs × 512.50 ÷ 8 × 2');
        $this->assertEquals(10, $result['attendance']['ot_hours']);
        $this->assertEquals(ceil(24 * 512.50 * 0.12), $this->amount($result['deductions'], 'pf'), 'PF whatever the company size');
        $this->assertEquals(round((24 * 512.50 + 1537.50 + 1281.25) * 0.0075), $this->amount($result['deductions'], 'esi'), 'on basic + PH wages + overtime');
    }

    public function test_daily_staff_are_paid_as_on_the_daily_sheet_whatever_the_method(): void
    {
        // Agrwal Metal: four employees, the standard method; PF and ESI still apply and holidays worked are paid.
        $this->setting->update(['calculation_method' => 'standard', 'esi_effect_on' => 'gross']);
        $employee = $this->dailyEmployee(['basic' => 548.69, 'hra' => 329.23]);
        $employee->update(['shift_id' => null]);
        $attendance = $this->october(26);
        $attendance['days']['2026-10-02'] = ['status' => 'P', 'holiday' => 'Gandhi Jayanti', 'mark' => 'P'] + $attendance['days']['2026-10-02'];

        $result = app(PayrollCalculator::class)->calculate($employee->fresh(['shift', 'salaryElements', 'position']), CarbonImmutable::parse('2026-10-01'), $attendance, $this->setting, 4);

        $this->assertEquals(26, $result['attendance']['paid_days']);
        $this->assertEquals(1097.38, $this->amount($result['earnings'], 'ph_wages'), '2 × 548.69');
        $this->assertEquals(ceil(26 * 548.69 * 0.12), $this->amount($result['deductions'], 'pf'), 'PF however small the company');
        $this->assertEquals(round((26 * 548.69 + 1097.38) * 0.0075), $this->amount($result['deductions'], 'esi'), 'ESI on basic + PH, though gross is over ₹21,000');
        $this->assertEquals(200, $this->amount($result['deductions'], 'pt'));
    }

    public function test_a_holiday_worked_is_paid_as_two_presents_where_the_company_says(): void
    {
        // Rallis-style rates; 2 Oct worked, 20 Oct taken.
        $employee = $this->dailyEmployee(['basic' => 534.50, 'hra' => 320.70]);
        $employee->update(['shift_id' => null]);
        $attendance = $this->october(24);
        $attendance['days']['2026-10-02'] = ['status' => 'P', 'holiday' => 'Gandhi Jayanti', 'mark' => 'P'] + $attendance['days']['2026-10-02'];
        $attendance['days']['2026-10-20'] = ['status' => 'PH', 'holiday' => 'Dussehra', 'mark' => 'PH', 'ot' => 0.0] + $attendance['days']['2026-10-20'];
        $calculate = fn (array $attendance) => app(PayrollCalculator::class)->calculate($employee->fresh(['shift', 'salaryElements', 'position']), CarbonImmutable::parse('2026-10-01'), $attendance, $this->setting->fresh(), 5);

        // Present + 8 hrs OT (the default): the day, and 2 × basic.
        $ot = $calculate($attendance);
        $this->assertEquals(24, $ot['attendance']['paid_days'], '23 present (2 Oct among them) + the holiday taken');
        $this->assertEquals(1069, $this->amount($ot['earnings'], 'ph_wages'));

        // Two presents: the day counts twice, every element is paid for it, and there is no PH line.
        $this->setting->update(['holiday_work_pay' => 'double']);
        $double = $calculate($attendance);
        $this->assertEquals(25, $double['attendance']['paid_days'], 'the holiday worked twice, the holiday taken once');
        $this->assertNull(collect($double['earnings'])->firstWhere('key', 'ph_wages'));
        $this->assertEquals(25 * 534.50, $this->amount($double['earnings'], 'basic'));
        $this->assertEquals(round(25 * 320.70, 2), $this->amount($double['earnings'], 'hra'));
        $this->assertEquals(ceil(25 * 534.50 * 0.12), $this->amount($double['deductions'], 'pf'));
        $this->assertEquals(round(25 * 534.50 * 0.0075), $this->amount($double['deductions'], 'esi'));

        // A half day worked on the holiday: the holiday is still a full day, and the half day's work is
        // 4 hours' overtime (2 × basic ÷ 2), or half a present more.
        $attendance['days']['2026-10-02']['status'] = 'HD';
        $this->assertEquals(24.5, $calculate($attendance)['attendance']['paid_days'], '22 present + one and a half for the holiday + the holiday taken');
        $this->setting->update(['holiday_work_pay' => 'ot']);
        $half = $calculate($attendance);
        $this->assertEquals(24, $half['attendance']['paid_days'], 'one present');
        $this->assertEquals(534.50, $this->amount($half['earnings'], 'ph_wages'), '4 hrs × 534.50 ÷ 8 × 2');
    }

    public function test_a_holiday_marked_worked_without_hours_is_a_days_ph_present_hours_for_monthly_staff(): void
    {
        // Songwon (TOESL), monthly: Basic + DA ₹20,180.85, the PH OT row marks 2 Oct worked and no hours are typed in.
        // The wage sheet: PH present hours 8 × (776.19 ÷ 8 × 2 = 194.05) = ₹1,552.
        $this->setting->update(['salary_basis' => 'monthly', 'exact_ot' => true]);
        $employee = $this->dailyEmployee([]);
        $employee->update(['pay_frequency' => 'monthly', 'shift_id' => null]);
        $employee->salaryElements()->create(['element' => 'basic', 'monthly' => 20180.85]);
        $attendance = $this->october(27);
        $attendance['days']['2026-10-02'] = ['status' => 'P', 'holiday' => 'Gandhi Jayanti', 'mark' => 'P', 'offDayWork' => true] + $attendance['days']['2026-10-02'];
        $calculate = fn (array $attendance) => app(PayrollCalculator::class)->calculate($employee->fresh(['shift', 'salaryElements', 'position']), CarbonImmutable::parse('2026-10-01'), $attendance, $this->setting->fresh(), 5);

        $result = $calculate($attendance);
        $this->assertEquals(1552, $this->amount($result['earnings'], 'ph_wages'));
        $this->assertNull(collect($result['earnings'])->firstWhere('key', 'overtime'));

        // Rallis C44: the day row says PH and the PH(P) row marks it worked; hours typed in are paid as they are.
        $attendance['days']['2026-10-02']['status'] = 'PH';
        $this->assertEquals(1552, $this->amount($calculate($attendance)['earnings'], 'ph_wages'));
        $attendance['days']['2026-10-02']['ot'] = 4.0;
        $this->assertEquals(776, $this->amount($calculate($attendance)['earnings'], 'ph_wages'));

        // A holiday not marked worked is not PH present work.
        $attendance['days']['2026-10-02'] = ['ot' => 0.0, 'offDayWork' => false, 'mark' => 'PH'] + $attendance['days']['2026-10-02'];
        $this->assertNull(collect($calculate($attendance)['earnings'])->firstWhere('key', 'ph_wages'));
    }

    public function test_esi_stops_when_basic_per_day_is_over_808(): void
    {
        $employee = $this->dailyEmployee(['basic' => 820]);
        $result = app(PayrollCalculator::class)->calculate($employee, CarbonImmutable::parse('2026-10-01'), $this->october(20), $this->setting, 7);

        $this->assertNull(collect($result['deductions'])->firstWhere('key', 'esi'));
        $this->assertEquals(1968, $this->amount($result['deductions'], 'pf'), '12% of ₹16,400');
    }

    public function test_the_pf_wage_ceiling_moved_to_25000_from_october_2026(): void
    {
        $this->assertEquals(15000, PayrollCalculator::pfWageCeiling(CarbonImmutable::parse('2026-09-01')));
        $this->assertEquals(25000, PayrollCalculator::pfWageCeiling(CarbonImmutable::parse('2026-10-01')));

        $employee = $this->dailyEmployee(['basic' => 900]);
        $result = app(PayrollCalculator::class)->calculate($employee, CarbonImmutable::parse('2026-10-01'), $this->october(26), $this->setting, 7);
        $this->assertEquals(2808, $this->amount($result['deductions'], 'pf'), '12% of ₹23,400, under the new ceiling');
    }

    public function test_employees_follow_the_company_basis_unless_they_have_their_own(): void
    {
        $this->actingAs(User::factory()->create());
        $following = Employee::factory()->create(['company_id' => $this->company->id, 'pay_frequency' => 'daily', 'follows_company_basis' => true]);
        $own = Employee::factory()->create(['company_id' => $this->company->id, 'pay_frequency' => 'daily', 'follows_company_basis' => false]);

        $this->put(route('configs.payroll.update', $this->company), [
            'salary_structure' => 'old', 'calculation_method' => 'wage_register', 'salary_basis' => 'monthly', 'bonus_frequency' => 'monthly',
            'tax_deduction' => 0, 'lwf_paid_by_company' => 0, 'pf_effect_on' => 'basic', 'esi_effect_on' => 'basic',
        ])->assertSessionHasNoErrors();

        $this->assertSame('monthly', $this->setting->fresh()->salary_basis);
        $this->assertSame('monthly', $following->fresh()->pay_frequency, 'on "Company default"');
        $this->assertSame('daily', $own->fresh()->pay_frequency, 'the per-employee override is kept');

        $this->put(route('configs.payroll.update', $this->company), ['salary_basis' => 'weekly'] + [
            'salary_structure' => 'old', 'bonus_frequency' => 'monthly', 'tax_deduction' => 0, 'lwf_paid_by_company' => 0, 'pf_effect_on' => 'basic', 'esi_effect_on' => 'basic',
        ])->assertSessionHasErrors('salary_basis');
    }

    public function test_an_employee_saved_without_a_pay_frequency_follows_the_company(): void
    {
        $data = fn (?string $frequency) => ['company_id' => $this->company->id, 'pay_frequency' => $frequency, 'country' => 'India']
            + Employee::factory()->make()->only(['first_name', 'last_name', 'email', 'phone', 'gender', 'date_of_birth', 'date_of_joining', 'country', 'status', 'employment_type']);

        $following = app(SaveEmployee::class)(new Employee, $data(null));
        $this->assertTrue($following->follows_company_basis);
        $this->assertSame('sunday', $following->weekly_leave_day, 'the weekly off defaults to Sunday');
        $this->assertSame('new', $following->fresh()->tax_regime);
        $this->assertSame('daily', $following->pay_frequency, 'the company is on daily');

        $own = app(SaveEmployee::class)(new Employee, $data('monthly'));
        $this->assertFalse($own->follows_company_basis);
        $this->assertSame('monthly', $own->pay_frequency);
    }

    public function test_daily_staff_enter_daily_amounts_and_monthly_staff_monthly_ones(): void
    {
        $data = fn (string $frequency, array $salary) => ['company_id' => $this->company->id, 'pay_frequency' => $frequency, 'country' => 'India', 'salary' => $salary]
            + Employee::factory()->make()->only(['first_name', 'last_name', 'email', 'phone', 'gender', 'date_of_birth', 'date_of_joining', 'status', 'employment_type']);

        // Daily: the day's amount is kept; monthly is × 26 and yearly × 12. Bonus stays a %.
        $daily = app(SaveEmployee::class)(new Employee, $data('daily', [
            'basic' => ['daily' => '513.50', 'monthly' => '1', 'yearly' => '1'], 'bonus' => ['monthly' => '8.33'],
        ]))->salaryElements->keyBy('element');
        $this->assertEquals([513.5, 13351, 160212], [(float) $daily['basic']->daily, (float) $daily['basic']->monthly, (float) $daily['basic']->yearly]);
        $this->assertEquals([0, 8.33], [(float) $daily['bonus']->daily, (float) $daily['bonus']->monthly]);

        // Monthly: the month's amount is kept; daily is ÷ 26.
        $monthly = app(SaveEmployee::class)(new Employee, $data('monthly', [
            'hra' => ['daily' => '999', 'monthly' => '10370.93', 'yearly' => ''],
        ]))->salaryElements->keyBy('element');
        $this->assertEquals([398.8819, 10370.93, 124451.16], [(float) $monthly['hra']->daily, (float) $monthly['hra']->monthly, (float) $monthly['hra']->yearly]);
    }

    public function test_an_employee_moved_from_monthly_to_daily_is_paid_the_daily_amount(): void
    {
        $employee = $this->dailyEmployee([]);
        $employee->salaryElements()->create(['element' => 'basic', 'monthly' => 13351, 'yearly' => 160212]);
        $employee->update(['pay_frequency' => 'daily']);

        $result = app(PayrollCalculator::class)->calculate($employee->fresh(['shift', 'salaryElements', 'position']), CarbonImmutable::parse('2026-10-01'), $this->october(26), $this->setting, 7);
        $this->assertEquals(13351, $this->amount($result['earnings'], 'basic'), '₹13,351 a month is ₹513.50 a day × 26 days');
    }

    public function test_the_salary_info_has_a_daily_column_and_no_calculation_type(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('employees.create'))->assertOk()
            ->assertSeeInOrder(['Salary structure:', 'Daily (value)', 'Monthly (value)', 'Yearly (value)'])
            ->assertSee('salary[basic][daily]', false)
            ->assertDontSee('Monthly salary calculation type')
            ->assertDontSee('Select Deduction Elements')->assertDontSee('salary[vpf]', false);

        foreach (['daily_rate', 'daily_hour', 'tax_regime', 'weekly_leave_day'] as $field) {
            $this->get(route('employees.create'))->assertDontSee("name=\"{$field}\"", false);
        }
    }

    public function test_the_page_offers_the_basis_and_compares_monthly_with_daily(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('configs.payroll', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('Salary basis ?')
            ->assertSeeInOrder(['Wage register (Form 17, as for Amneal) · Monthly', 'Wage register (Form 17, as for Amneal) · Daily'])
            ->assertSee('Each element is a rate per day × paid days.');
    }

    public function test_every_daily_rule_is_a_known_rule(): void
    {
        foreach (config('salary_methods.methods') as $key => $method) {
            $this->assertEmpty(array_diff_key($method['daily_rules'] ?? [], config('salary_methods.rules')), "{$key}'s daily rules");
        }
        $this->assertSame(['monthly', 'daily'], array_keys(config('salary_methods.bases')));
    }

    public function test_a_comp_off_on_the_sheet_or_the_grid_is_a_paid_day(): void
    {
        $this->actingAs(User::factory()->create());
        $employee = $this->dailyEmployee(['basic' => 500]);
        $employee->update(['shift_id' => null, 'daily_hour' => null, 'date_of_joining' => '2026-01-01', 'separation_date' => null]);
        // October 2026 from a sheet: 20 present, 2 comp offs (CO), the rest blank (LOP).
        foreach (range(1, 22) as $day) {
            \App\Models\AttendanceDay::create(['company_id' => $this->company->id, 'employee_id' => $employee->id,
                'work_date' => sprintf('2026-10-%02d', $day), 'code' => $day > 20 ? 'CO' : 'P', 'ot_hours' => 0]);
        }
        // One more comp off given on the grid, with no comp off earned.
        $this->post(route('attendance.monthly.coff'), ['employee' => $employee->uuid, 'date' => '2026-10-23'])->assertSessionHas('status');

        $employee = $employee->fresh(['shift', 'salaryElements', 'position']);
        $attendance = app(\App\Services\Attendance\MonthlyAttendance::class)->forMonth(collect([$employee]), CarbonImmutable::parse('2026-10-01'))[$employee->id];
        $this->assertSame(3.0, (float) $attendance['totals']['COFF']);

        $result = app(PayrollCalculator::class)->calculate($employee, CarbonImmutable::parse('2026-10-01'), $attendance, $this->setting, 17);
        $this->assertEquals(23, $result['attendance']['paid_days'], '20 present + 3 comp offs');
        $this->assertEquals(3, $result['attendance']['comp_offs']);
        $this->assertEquals(23 * 500, $this->amount($result['earnings'], 'basic'));
    }

    public function test_the_sheet_reads_co_as_a_comp_off(): void
    {
        $this->assertSame('COFF', (new \App\Models\AttendanceDay(['code' => 'CO']))->status());
        $this->assertArrayHasKey('CO', \App\Http\Controllers\SiteAttendanceController::CODES);
    }
}
