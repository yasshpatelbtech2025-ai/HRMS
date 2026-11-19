<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\User;
use App\Support\ProfessionalTax;
use App\Support\SheetImport;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

/**
 * Site rules from 18 Nov 2026: PT by state (Madhya Pradesh slabs, none in Rajasthan), Grasim's overtime on
 * per-day gross with PH present wages on basic, the 23–22 cycle, and Laxmi's sheet with dragged dates.
 */
class SiteRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_professional_tax_follows_the_state(): void
    {
        $oct = CarbonImmutable::parse('2026-10-01');
        $march = CarbonImmutable::parse('2027-03-01');
        // As on the RPSPL / PepsiCo sheets: =IF(R<18750,0,IF(R<25000,125,IF(R<33334,166,208))).
        $this->assertEquals([0, 0, 125, 125, 166, 166, 174, 208, 212], [
            ProfessionalTax::for('Madhya Pradesh', 15000, $oct), ProfessionalTax::for('Madhya Pradesh', 18749, $oct), ProfessionalTax::for('Madhya Pradesh', 18750, $oct),
            ProfessionalTax::for('Madhya Pradesh', 24999, $oct), ProfessionalTax::for('Madhya Pradesh', 25000, $oct),
            ProfessionalTax::for('Madhya Pradesh', 30000, $oct), ProfessionalTax::for('Madhya Pradesh', 30000, $march),
            ProfessionalTax::for('Madhya Pradesh', 40000, $oct), ProfessionalTax::for('Madhya Pradesh', 40000, $march),
        ]);
        $this->assertEquals(0, ProfessionalTax::for('Rajasthan', 50000, $oct));
        $this->assertEquals([200, 0], [ProfessionalTax::for('Gujarat', 12000, $oct), ProfessionalTax::for('Gujarat', 11999, $oct)]);
        // Maharashtra: by gender; ₹300 in February.
        $feb = CarbonImmutable::parse('2027-02-01');
        $this->assertEquals([0, 175, 175, 200, 300, 0, 200, 300], [
            ProfessionalTax::for('Maharashtra', 7500, $oct, 'male'), ProfessionalTax::for('Maharashtra', 7501, $oct, 'male'),
            ProfessionalTax::for('Maharashtra', 10000, $oct), ProfessionalTax::for('Maharashtra', 10001, $oct, 'male'),
            ProfessionalTax::for('Maharashtra', 10001, $feb, 'male'), ProfessionalTax::for('Maharashtra', 25000, $oct, 'female'),
            ProfessionalTax::for('Maharashtra', 25001, $oct, 'female'), ProfessionalTax::for('Maharashtra', 25001, $feb, 'female'),
        ]);
    }

    public function test_salary_uses_the_state_pt_and_the_overtime_basis(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');
        $this->actingAs(User::factory()->create());
        Employee::factory()->count(25)->create(['company_id' => Company::factory()->create()->id]);
        $make = function (string $state, array $setting, array $pay = ['basic' => 15500, 'hra' => 15500]) {
            $company = Company::factory()->create(['state' => $state]);
            PayrollSetting::create(['company_id' => $company->id, 'calculation_method' => 'standard', 'salary_basis' => 'monthly'] + $setting);
            $e = Employee::factory()->create(['company_id' => $company->id, 'date_of_joining' => '2026-01-01', 'pay_frequency' => 'monthly', 'shift_id' => null]);
            foreach ($pay as $element => $amount) {
                $e->salaryElements()->create(['element' => $element, 'monthly' => $amount, 'yearly' => 0]);
            }
            foreach (range(1, 31) as $day) {
                AttendanceDay::create(['company_id' => $company->id, 'employee_id' => $e->id, 'work_date' => sprintf('2026-10-%02d', $day), 'code' => 'P', 'ot_hours' => $day === 5 ? 8 : 0]);
            }
            $this->post(route('payroll.generate'), ['company_id' => $company->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();

            return Payslip::where('employee_id', $e->id)->sole();
        };
        $line = fn (Payslip $p, string $list, string $key) => collect($p->{$list})->firstWhere('key', $key)['amount'] ?? null;

        $mp = $make('Madhya Pradesh', []);
        $this->assertEquals(166, $line($mp, 'deductions', 'pt'), 'gross 31,000: ₹166 in MP');
        // In MP the bonus is left out: 22,057 + 1,303 bonus is still the ₹125 slab (RPSPL, SS1770).
        $bonus = $make('Madhya Pradesh', [], ['basic' => 15644, 'hra' => 6413, 'bonus_amount' => 1303]);
        $this->assertEquals(125, $line($bonus, 'deductions', 'pt'));
        $this->assertNull($line($make('Rajasthan', []), 'deductions', 'pt'));
        // Grasim: overtime on gross (31,000 ÷ 31 days ÷ 8 hrs × 2 × 8 hrs = 2,000) instead of basic (1,000).
        $this->assertEquals(1000, round($line($mp, 'earnings', 'overtime')));
        $this->assertEquals(2000, round($line($make('Gujarat', ['ot_effect_on' => 'gross', 'ph_effect_on' => 'basic']), 'earnings', 'overtime')));
    }

    public function test_grasim_rounds_the_ot_and_ph_rates_as_the_sheet_does(): void
    {
        // Jay Prakash Bharati (SS1685), Grasim Oct 26: OT 128 hrs at =ROUND(1331.81 ÷ 8 × 2, 0) = 333,
        // PH present 16 hrs (two holidays) at =ROUND(732.12 ÷ 8 × 2, 0) = 183.
        Carbon::setTestNow('2026-11-19 12:00:00');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'Grasim - WWS', 'state' => 'Gujarat']);
        $setting = PayrollSetting::create(['company_id' => $company->id, 'calculation_method' => 'standard', 'salary_basis' => 'daily',
            'holiday_work_pay' => 'ot', 'ot_effect_on' => 'gross', 'ph_effect_on' => 'basic']);
        $e = Employee::factory()->create(['company_id' => $company->id, 'date_of_joining' => '2026-07-01', 'pay_frequency' => 'daily', 'shift_id' => null]);
        foreach (['basic' => 732.12, 'hra' => 439.27, 'conveyance' => 160.42] as $element => $daily) {
            $e->salaryElements()->create(['element' => $element, 'daily' => $daily]);
        }
        $worked = 0;
        for ($day = CarbonImmutable::parse('2026-10-01'); $day->month === 10; $day = $day->addDay()) {
            $code = $day->isSunday() ? 'WO' : 'P';
            $ot = $code === 'P' && $worked++ < 16 ? 8 : 0; // 128 hrs
            AttendanceDay::create(['company_id' => $company->id, 'employee_id' => $e->id, 'work_date' => $day->toDateString(), 'code' => $code,
                'holiday_worked' => in_array($day->day, [2, 20], true), 'ot_hours' => in_array($day->day, [2, 20], true) ? 0 : $ot]);
        }
        $generate = function () use ($company) {
            Payslip::query()->delete();
            $this->post(route('payroll.generate'), ['company_id' => $company->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();

            return Payslip::sole();
        };
        $line = fn (Payslip $p, string $key) => collect($p->earnings)->firstWhere('key', $key)['amount'] ?? null;

        $p = $generate();
        $hours = $p->attendance['ot_hours'];
        $this->assertEquals(round($hours * 1331.81 / 4, 2), $line($p, 'overtime'), 'not rounded unless the company says');

        $setting->update(['round_ot_rate' => true]);
        $p = $generate();
        $this->assertEquals($hours * 333, $line($p, 'overtime'));
        $this->assertEquals(2928, $line($p, 'ph_wages'), '2 days × 8 hrs × 183');
    }

    public function test_rpspl_october_matches_the_wage_sheet(): void
    {
        // Rajesh Malviya (SS1770), RPSPL Oct 26: 25 present (2 Oct, a holiday, worked), 1 EL, 8 hrs OT;
        // the holiday worked is one more payable day (27), each earning rounded to the rupee.
        Carbon::setTestNow('2026-11-19 12:00:00');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'RPSPL - WWSS', 'state' => 'Madhya Pradesh']);
        PayrollSetting::create(['company_id' => $company->id, 'calculation_method' => 'standard', 'salary_basis' => 'daily',
            'holiday_work_pay' => 'double', 'round_earnings' => true, 'esi_effect_on' => 'gross']);
        $e = Employee::factory()->create(['company_id' => $company->id, 'date_of_joining' => '2026-07-01', 'pay_frequency' => 'daily', 'shift_id' => null, 'daily_hour' => 8]);
        foreach (['basic' => 601.69, 'hra' => 246.65, 'bonus_amount' => 50.12] as $element => $daily) {
            $e->salaryElements()->create(['element' => $element, 'daily' => $daily]);
        }
        $present = 0;
        for ($day = CarbonImmutable::parse('2026-10-01'); $day->month === 10; $day = $day->addDay()) {
            $code = match (true) { $day->isSunday() => 'WO', $present < 25 => 'P', $present === 25 => 'EL', default => 'A' };
            $present += $code === 'WO' ? 0 : 1;
            AttendanceDay::create(['company_id' => $company->id, 'employee_id' => $e->id, 'work_date' => $day->toDateString(), 'code' => $code,
                'holiday_worked' => $day->day === 2, 'ot_hours' => $day->day === 5 ? 8 : 0]);
        }
        $this->post(route('payroll.generate'), ['company_id' => $company->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();
        $p = Payslip::sole();
        $line = fn (string $list, string $key) => collect($p->{$list})->firstWhere('key', $key)['amount'] ?? null;

        $this->assertEquals(27, $p->attendance['paid_days']);
        $this->assertEquals([16246, 6660, 1353, 1203.38, null], [$line('earnings', 'basic'), $line('earnings', 'hra'), $line('earnings', 'bonus_amount'), $line('earnings', 'overtime'), $line('earnings', 'ph_wages')]);
        $this->assertEquals([1950, 131, 125], [$line('deductions', 'pf'), $line('deductions', 'esi'), $line('deductions', 'pt')]);
        $this->assertEquals(23256.38, (float) $p->net_pay, '23,257.38 on the sheet, less its PF adjustment of -1');
    }

    public function test_laxmis_sheet_with_dragged_dates_imports_on_the_23_to_22_cycle(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');
        $this->actingAs(User::factory()->create());
        $laxmi = Company::factory()->create(['establishment_name' => 'Laxmi Organic Industries Ltd']);
        PayrollSetting::create(['company_id' => $laxmi->id, 'cycle_start_day' => 23, 'salary_basis' => 'monthly']);
        Employee::factory()->create(['company_id' => $laxmi->id, 'employee_code' => 'SS1614', 'date_of_joining' => '2026-01-01']);

        // 23/09/2026, 24/09/2027, 25/09/2028…: Excel ran the year on with the day.
        $headings = collect(range(0, 29))->map(fn ($i) => CarbonImmutable::parse('2026-09-23')->addDays($i)->addYears($i)->format('d/m/Y'))->all();
        $path = tempnam(sys_get_temp_dir(), 'laxmi').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Form 16 Attendence Sheet']));
        $writer->addRow(Row::fromValues(['For the month of - November 2026']));
        $writer->addRow(Row::fromValues(['Sr. No.', 'Employee Name', 'Designation', 'Emp code', 'DOJ', '', ...$headings]));
        $writer->addRow(Row::fromValues([1, 'Zafar Mashhadi', 'Technician', 'SS1614', '', 'Day', 'P', 'P', 'P', 'P', 'w/o', ...array_fill(0, 24, 'P'), 'A']));
        $writer->close();

        $this->post(route('attendance.import'), ['company_id' => $laxmi->id, 'file' => new UploadedFile($path, 'laxmi.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Attendance imported for 1 employee (30 days) for October 2026. Pay cycle: 23rd to 22nd.');
        $this->assertSame(['2026-09-23', '2026-10-22'], [substr(AttendanceDay::min('work_date'), 0, 10), substr(AttendanceDay::max('work_date'), 0, 10)]);
        $this->assertSame('WO', AttendanceDay::whereDate('work_date', '2026-09-27')->value('code'));
    }

    public function test_the_maternity_and_minimum_wages_forms_are_there(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $this->get(route('compliance.forms.show', [$company, 'maternity-form-a', 'month' => '2026-10']))->assertOk()->assertSee('Muster Roll ( Maternity Benefit Act 1961)')->assertSee('NO CASE INVOLVED')->assertSee('Oct-26');
        $this->get(route('compliance.forms.show', [$company, 'maternity-form-10-nil', 'month' => '2026-10']))->assertOk()->assertSee('Maternity Benefit Register')->assertSee('Month - October-2026');
        $this->get(route('compliance.forms.show', [$company, 'abstract-minimum-wages']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
