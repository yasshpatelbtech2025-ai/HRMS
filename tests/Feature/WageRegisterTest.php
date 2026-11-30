<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\SalarySheet;
use App\Models\Shift;
use App\Models\User;
use App\Services\Invoice\PayrollInvoiceLines;
use App\Services\Payroll\PayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A company on the wage register calculation (Configs › Payroll) is paid as
 * on Srympex's Form 17 wage sheet: rows from the Amneal sheet for September
 * 2026, worked out to the same rupees.
 */
class WageRegisterTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Shift $shift;

    private PayrollSetting $setting;

    private CarbonImmutable $month;

    protected function setUp(): void
    {
        parent::setUp();
        $this->month = CarbonImmutable::parse('2026-09-01');
        $this->company = Company::factory()->create(['establishment_name' => 'Amneal Pharmaceuticals Pvt. Ltd.']);
        $this->setting = PayrollSetting::create([
            'company_id' => $this->company->id, 'calculation_method' => 'wage_register', 'bonus_frequency' => 'monthly', 'esi_effect_on' => 'basic',
        ]);
        // Holiday work is paid as overtime; overtime and PH hours at double rate on basic.
        $this->shift = Shift::factory()->for($this->company)->create([
            'wo_ph_work_pay' => 'ot', 'ot_effect_on' => 'basic', 'ot_rate' => 'double', 'ph_ot_effect_on' => 'basic', 'ph_ot_rate' => 'double',
        ]);
    }

    /** @param  array<string, float>  $salary  monthly elements */
    private function employee(string $position, float $minimumWage, array $salary): Employee
    {
        $employee = Employee::factory()->create([
            'company_id' => $this->company->id, 'shift_id' => $this->shift->id, 'pay_frequency' => 'monthly',
            'monthly_salary_calculation' => 'calendar_month', 'daily_hour' => 8,
            'position_id' => Position::factory()->for($this->company)->create(['name' => $position, 'minimum_wage' => $minimumWage])->id,
        ]);
        foreach ($salary + ['bonus' => 8.33] as $element => $amount) {
            $employee->salaryElements()->create(['element' => $element, 'monthly' => $amount, 'yearly' => $element === 'bonus' ? 0 : $amount * 12]);
        }

        return $employee->fresh(['shift', 'salaryElements', 'position']);
    }

    /**
     * September 2026 with Sundays off and 15 September a holiday worked for
     * 8 hours; the given weekdays absent.
     *
     * @param  list<int>  $absent  days of the month
     */
    private function attendance(array $absent = []): array
    {
        $days = [];
        for ($day = $this->month; $day->month === 9; $day = $day->addDay()) {
            $holiday = $day->day === 15 ? 'Holiday' : null;
            $status = match (true) {
                $day->isSunday() => 'WO',
                in_array($day->day, $absent, true) => 'A',
                default => 'P',
            };
            $days[$day->toDateString()] = [
                'status' => $status, 'leavePaid' => false, 'holiday' => $holiday,
                'hours' => $status === 'P' ? 8.0 : 0.0, 'ot' => $holiday ? 8.0 : 0.0,
            ];
        }

        return ['days' => $days, 'totals' => []];
    }

    private function calculate(Employee $employee, array $attendance): array
    {
        return app(PayrollCalculator::class)->calculate($employee, $this->month, $attendance, $this->setting, 14);
    }

    private function amount(array $lines, string $key): float
    {
        return (float) collect($lines)->firstWhere('key', $key)['amount'];
    }

    public function test_fitter_on_a_full_month_matches_the_wage_sheet(): void
    {
        // Mahesh Shantibhai Thakor, SS0431: basic ₹664.81, HRA ₹398.88, conveyance ₹153.17 a day.
        $employee = $this->employee('Fitter', 522.50, ['basic' => 17285, 'hra' => 10370.93, 'conveyance' => 3982.33]);
        $result = $this->calculate($employee, $this->attendance());

        $this->assertEquals(30, $result['attendance']['paid_days'], '26 present + 4 week-offs');
        $this->assertEquals(8, $result['attendance']['ph_hours']);
        $this->assertEquals(0, $result['attendance']['ot_hours']);

        $this->assertEquals(17285, $this->amount($result['earnings'], 'basic'));
        $this->assertEquals(10370.93, $this->amount($result['earnings'], 'hra'));
        $this->assertEquals(3982.33, $this->amount($result['earnings'], 'conveyance'));
        $this->assertEquals(1131.63, $this->amount($result['earnings'], 'bonus'), '8.33% of ₹522.50 × 26');
        $this->assertEquals(1328, $this->amount($result['earnings'], 'ph_wages'), '8 hrs × round(664.81 ÷ 8 × 2) = 8 × 166');
        $this->assertEquals(34098, $result['gross'], 'wages ₹32,770 (rounded) + PH ₹1,328');

        $this->assertEquals(1800, $this->amount($result['deductions'], 'pf'), '12% of ₹15,000');
        $this->assertEquals(200, $this->amount($result['deductions'], 'pt'));
        $this->assertEquals(139.60, $this->amount($result['deductions'], 'esi'), '0.75% of (17,285 + 1,328): basic is under ₹21,000');
        $this->assertEquals(31958, $result['net']);

        $employerPf = $this->amount($result['employer'], 'employer_eps') + $this->amount($result['employer'], 'employer_epf') + $this->amount($result['employer'], 'employer_pf_admin');
        $this->assertEquals(1950, $employerPf, '13% of ₹15,000');
        $this->assertEquals(604.92, $this->amount($result['employer'], 'employer_esi'));
    }

    public function test_helper_on_part_of_the_month_matches_the_wage_sheet(): void
    {
        // Makvana Tusharbhai, SS0437: basic ₹501.50, HRA ₹153.17 a day; 21 days present + 4 week-offs.
        $employee = $this->employee('Helper', 501.50, ['basic' => 13039, 'hra' => 3982.33]);
        $result = $this->calculate($employee, $this->attendance([2, 3, 4, 5, 7]));

        $this->assertEquals(25, $result['attendance']['paid_days']);
        $this->assertEquals(10865.83, $this->amount($result['earnings'], 'basic'), '13,039 ÷ 30 × 25');
        $this->assertEquals(3318.61, $this->amount($result['earnings'], 'hra'));
        $this->assertEquals(905.12, $this->amount($result['earnings'], 'bonus'));
        $this->assertEquals(0.44, $this->amount($result['earnings'], 'round_off'), 'wages ₹15,089.56 paid as ₹15,090');
        $this->assertEquals(1000, $this->amount($result['earnings'], 'ph_wages'), '8 hrs × ₹125');
        $this->assertEquals(16090, $result['gross']);

        $this->assertEquals(1304, $this->amount($result['deductions'], 'pf'), '12% of ₹10,866');
        $this->assertEquals(200, $this->amount($result['deductions'], 'pt'));
        $this->assertEquals(88.99, $this->amount($result['deductions'], 'esi'));
        $this->assertEquals(1592.99, $result['deduction_total']);
        $this->assertEquals(14497, $result['net']);

        $this->assertEquals(905, $this->amount($result['employer'], 'employer_eps'));
        $this->assertEquals(399, $this->amount($result['employer'], 'employer_epf'));
        $this->assertEquals(108.58, $this->amount($result['employer'], 'employer_pf_admin'), '13% of ₹10,866 less the ₹1,304 above');
        $this->assertEquals(385.64, $this->amount($result['employer'], 'employer_esi'));
    }

    public function test_wages_are_rounded_from_the_exact_amounts_like_the_sheet(): void
    {
        // Rahul Bharatbhai Thakor, SS0859: 13,039 + 2,082.3452 + 1,086.1487 = 16,207.49 → ₹16,207,
        // though the lines shown to the paisa (13,039 + 2,082.35 + 1,086.15) add up to 16,207.50.
        $employee = $this->employee('Helper', 501.50, ['basic' => 13039, 'hra' => 2082.35]);
        $result = $this->calculate($employee, $this->attendance());

        $this->assertEquals(-0.50, $this->amount($result['earnings'], 'round_off'));
        $this->assertEquals(17207, $result['gross'], 'wages ₹16,207 + PH ₹1,000');
        $this->assertEquals(15337, $result['net']);
    }

    public function test_overtime_is_paid_at_double_the_hourly_basic(): void
    {
        $employee = $this->employee('Helper', 501.50, ['basic' => 13039]);
        $attendance = $this->attendance();
        $attendance['days']['2026-09-16']['ot'] = 3.0;

        $result = $this->calculate($employee, $attendance);

        $this->assertEquals(3, $result['attendance']['ot_hours']);
        $this->assertEquals(375, $this->amount($result['earnings'], 'overtime'), '3 hrs × ₹125');
        $this->assertEquals(1000, $this->amount($result['earnings'], 'ph_wages'));
    }

    public function test_overtime_from_the_attendance_is_paid_without_a_shift(): void
    {
        // No shift: the attendance sheet's hours are paid at double the basic rate (₹125 an hour here).
        $employee = $this->employee('Helper', 501.50, ['basic' => 13039]);
        $employee->update(['shift_id' => null]);
        $attendance = $this->attendance();
        $attendance['days']['2026-09-16']['ot'] = 3.0;
        // A day the sheet marks PH with 8 hours in the OT row: worked on the holiday.
        $attendance['days']['2026-09-22'] = ['status' => 'PH', 'leavePaid' => false, 'holiday' => 'Holiday', 'hours' => 0.0, 'ot' => 8.0];

        $result = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $attendance);

        $this->assertEquals(3, $result['attendance']['ot_hours']);
        $this->assertEquals(16, $result['attendance']['ph_hours']);
        $this->assertEquals(375, $this->amount($result['earnings'], 'overtime'), '3 hrs × ₹125');
        $this->assertEquals(2000, $this->amount($result['earnings'], 'ph_wages'), '16 holiday hrs × ₹125');
    }

    public function test_songwon_pays_overtime_at_the_exact_rate(): void
    {
        // Songwon sheet: OT rate = 13,351 ÷ 26 ÷ 8 × 2 = 128.375; 14 hrs = 1,797.25; ESIC 0.75% of basic + PH + OT, in paise.
        $this->setting->update(['exact_ot' => true]);
        $employee = $this->employee('Helper', 513.50, ['basic' => 13351]);
        $employee->update(['shift_id' => null]);
        $attendance = $this->attendance();
        $attendance['days']['2026-09-16']['ot'] = 14.0;
        $attendance['days']['2026-09-15']['ot'] = 3.0; // PH hours: 3 × 128.375 = 385.125, rounded once to 385.

        $result = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $attendance);

        $this->assertEquals(1797.25, $this->amount($result['earnings'], 'overtime'));
        $this->assertEquals(385, $this->amount($result['earnings'], 'ph_wages'));
        $basic = $this->amount($result['earnings'], 'basic');
        $this->assertEqualsWithDelta(($basic + 385 + 1797.25) * 0.0075, $this->amount($result['deductions'], 'esi'), 0.01);
    }

    public function test_wages_and_net_can_keep_paise(): void
    {
        // Daramic sheet: no ROUND OFF line; the wages and net pay stay in paise.
        $employee = $this->employee('Fitter', 0, ['basic' => 13897, 'hra' => 7762.82]);
        $rounded = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $this->attendance([2]));
        $this->assertNotNull(collect($rounded['earnings'])->firstWhere('key', 'round_off'));
        $this->assertEquals(round($rounded['net']), $rounded['net']);

        $this->setting->update(['round_wages' => false]);
        $exact = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $this->attendance([2]));
        $this->assertNull(collect($exact['earnings'])->firstWhere('key', 'round_off'));
        $basic = $this->amount($exact['earnings'], 'basic');
        $this->assertNotEquals(round($basic), $basic, 'basic is pro-rated into paise');
        $this->assertEquals(round($exact['gross'] - $exact['deduction_total'], 2), $exact['net']);
        $this->assertNotEquals(round($exact['net']), $exact['net']);
    }
    public function test_esi_stops_above_21000_basic_and_bonus_falls_back_to_basic(): void
    {
        $employee = $this->employee('Manager', 0, ['basic' => 22000]);
        $employee->position->update(['minimum_wage' => null]);
        $result = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $this->attendance());

        $this->assertNull(collect($result['deductions'])->firstWhere('key', 'esi'));
        $this->assertEquals(1832.6, $this->amount($result['earnings'], 'bonus'), '8.33% of earned basic without a minimum wage');
        $this->assertEquals(1800, $this->amount($result['deductions'], 'pf'));
    }

    public function test_invoice_lines_follow_the_wage_sheet(): void
    {
        $sheet = SalarySheet::create(['company_id' => $this->company->id, 'month' => '2026-09-01', 'generated_at' => now()]);
        foreach ([
            [$this->employee('Fitter', 522.50, ['basic' => 17285, 'hra' => 10370.93, 'conveyance' => 3982.33]), []],
            [$this->employee('Helper', 501.50, ['basic' => 13039, 'hra' => 3982.33]), [2, 3, 4, 5, 7]],
        ] as [$employee, $absent]) {
            $result = $this->calculate($employee, $this->attendance($absent));
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $this->company->id, 'employee_id' => $employee->id, 'month' => '2026-09-01',
                'pay_frequency' => 'monthly', 'attendance' => $result['attendance'], 'earnings' => $result['earnings'], 'deductions' => $result['deductions'],
                'employer' => $result['employer'], 'gross_earnings' => $result['gross'], 'total_deductions' => $result['deduction_total'], 'net_pay' => $result['net'],
            ]);
        }

        $this->assertSame([
            ['description' => 'Manpower Supply Charges Sep 26', 'amount' => 47860.0], // wages ₹32,770 + ₹15,090
            ['description' => 'PH Present Wages Sep 26', 'amount' => 2328.0],
            ['description' => 'Employers PF Contribution @ 13%', 'amount' => 3363.0], // ₹1,950 + ₹1,412.58
            ['description' => 'Employers ESIC @ 3.25%', 'amount' => 991.0], // ₹604.92 + ₹385.64
        ], PayrollInvoiceLines::for($this->company, $this->month)['lines']);
    }

    public function test_the_wage_sheet_download_is_the_toesl_wages_sheet(): void
    {
        $this->actingAs(User::factory()->create());
        $this->company->update(['establishment_name' => 'Amneal Pharma - TOESL']);
        $sheet = SalarySheet::create(['company_id' => $this->company->id, 'month' => '2026-09-01', 'generated_at' => now(), 'paid_date' => '2026-10-04']);
        $fitter = $this->employee('Fitter', 534.50, ['basic' => 17285, 'hra' => 10370.93, 'conveyance' => 3982.33]);
        $helper = $this->employee('Helper', 513.50, ['basic' => 13039, 'hra' => 3982.33]);
        $fitter->position->update(['skill_category' => 'SK']);
        $helper->position->update(['skill_category' => 'USK']);
        $fitter->forceFill(['date_of_joining' => '2026-04-01', 'employee_code' => 'A020002', 'first_name' => 'Mahesh', 'middle_name' => null, 'last_name' => 'Thakor'])->save();
        $helper->forceFill(['date_of_joining' => '2026-04-01', 'employee_code' => 'A020003', 'first_name' => 'Tushar', 'middle_name' => null, 'last_name' => 'Makvana'])->save();
        foreach ([[$fitter, []], [$helper, [2, 3, 4, 5, 7]]] as [$employee, $absent]) {
            $result = $this->calculate($employee->fresh(['shift', 'salaryElements', 'position']), $this->attendance($absent));
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $this->company->id, 'employee_id' => $employee->id, 'month' => '2026-09-01',
                'pay_frequency' => 'monthly', 'attendance' => $result['attendance'], 'earnings' => $result['earnings'], 'deductions' => $result['deductions'],
                'employer' => $result['employer'], 'gross_earnings' => $result['gross'], 'total_deductions' => $result['deduction_total'], 'net_pay' => $result['net'],
            ]);
        }

        $path = tempnam(sys_get_temp_dir(), 'ws').'.xlsx';
        file_put_contents($path, $this->get(route('payroll.wage-sheet', $sheet))->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbook = $zip->getFromName('xl/workbook.xml');
        $cell = function (string $ref) use ($xml): string {
            preg_match('~<c r="'.$ref.'"[^>]*?(?:/>|>(.*?)</c>)~s', $xml, $m);

            return strip_tags($m[1] ?? '');
        };

        // The sheet's own top: title, the half-year's minimum wages by category (from the positions), site, period.
        $this->assertSame('Wages Sheet', $cell('A1'));
        $this->assertSame('Rate of minimum Wage and since the Date- From 01-04-2026  To 30-09-2026', $cell('A2'));
        $this->assertSame('Site Name :Amneal Pharma', $cell('A3'));
        $this->assertSame(['', '13897', '', '13351'], [$cell('O4'), $cell('S4'), $cell('Z4'), $cell('AG4')]);
        $this->assertSame('Wage Period From :- 01 Sep 2026 To 30 Sep 2026', $cell('AC7'));
        $this->assertSame('30', $cell('AM7'));
        $this->assertSame('Employer Share', $cell('AG9'));
        $this->assertSame('PF Adjustment 13%', $cell('AI10'));

        // A row per employee, in code order: category, minimum wage a month, days, PH hours, rates, earnings, formulas, employer share.
        $this->assertSame(['1', '1', 'Mahesh Thakor', 'A020002', 'Fitter', 'SK', '13897', '30', '0', '8'],
            array_map($cell, ['A11', 'B11', 'C11', 'D11', 'E11', 'F11', 'G11', 'H11', 'I11', 'J11']));
        $this->assertSame(['17285', '10370.93', '3982.33', '17285', '1328', '1157.62'], array_map($cell, ['L11', 'M11', 'N11', 'O11', 'S11', 'T11']));
        $this->assertStringContainsString('<f>SUM(O11:U11)</f>', $xml);
        $this->assertStringContainsString('<f>SUM(W11:AD11)</f>', $xml);
        $this->assertStringContainsString('<f>V11-AE11</f>', $xml);
        $this->assertSame(['1800', '139.6', '200', '1950', '604.92', '46299'], array_map($cell, ['W11', 'X11', 'Z11', 'AG11', 'AH11', 'AM11'])); // 04-10-2026
        $this->assertSame(['A020003', 'USK', '13351'], array_map($cell, ['D12', 'F12', 'G12']));
        $this->assertStringNotContainsString('<row r="13"', $xml);

        // Prints as theirs: A4 landscape fitted to the page, headings repeated, page numbers; the headings blue.
        $this->assertStringContainsString('<pageSetup paperSize="9" scale="35" orientation="landscape"/>', $xml);
        $this->assertStringContainsString('<pageSetUpPr fitToPage="1"/>', $xml);
        $this->assertStringContainsString('Page &amp;P of &amp;N', $xml);
        $this->assertStringContainsString("'TOESL Sep 2026'!\$1:\$10", $workbook);
        $this->assertStringContainsString("'TOESL Sep 2026'!\$A\$1:\$AN\$16", $workbook);
        $this->assertStringContainsString('<a:accent5><a:srgbClr val="4BACC6"/>', $zip->getFromName('xl/theme/theme1.xml'));
    }

    public function test_the_method_is_chosen_per_company_in_configs(): void
    {
        $this->actingAs(User::factory()->create());
        $other = Company::factory()->create();

        $this->get(route('configs.payroll', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('Salary Calculation Method ?')->assertSee('Wage register (Form 17, as for Amneal)');

        $this->put(route('configs.payroll.update', $other), [
            'salary_structure' => 'old', 'calculation_method' => 'wage_register', 'bonus_frequency' => 'yearly', 'tax_deduction' => 0,
            'lwf_paid_by_company' => 0, 'pf_effect_on' => 'basic', 'esi_effect_on' => 'gross',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(PayrollSetting::where('company_id', $other->id)->sole()->usesWageRegister());
        $this->assertFalse(PayrollSetting::make()->usesWageRegister(), 'companies stay on the standard calculation unless chosen');

        $this->put(route('configs.payroll.update', $other), ['calculation_method' => 'made_up'] + [
            'salary_structure' => 'old', 'bonus_frequency' => 'yearly', 'tax_deduction' => 0, 'lwf_paid_by_company' => 0, 'pf_effect_on' => 'basic', 'esi_effect_on' => 'gross',
        ])->assertSessionHasErrors('calculation_method');
    }

    public function test_the_page_compares_the_methods_and_who_uses_them(): void
    {
        $this->actingAs(User::factory()->create());
        $plain = Company::factory()->create(['establishment_name' => 'PI Industry']);

        $this->get(route('configs.payroll', ['company' => $plain->uuid]))->assertOk()
            ->assertSee('Compare the methods')
            ->assertSeeInOrder(['Rule', 'Standard', 'Used by: PI Industry', 'Wage register (Form 17, as for Amneal)', 'From Amneal Wage sheet for 26-27.xlsx', 'Used by: Amneal Pharmaceuticals Pvt. Ltd.'])
            // Paid days are worked out alike; the bonus is not.
            ->assertSeeInOrder(['Paid days', 'Present + ½ half days', 'Monthly bonus', 'Differs', 'Bonus % of earned Basic.', 'minimum wage per day × 26'], false);
    }

    public function test_every_method_describes_every_rule(): void
    {
        foreach (config('salary_methods.methods') as $key => $method) {
            $this->assertSame(array_keys(config('salary_methods.rules')), array_keys($method['rules']), "{$key} describes each rule, in order");
            $this->assertNotEmpty($method['label']);
            $this->assertNotEmpty($method['summary']);
        }
    }
}
