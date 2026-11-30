<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class WageSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_month_downloads_as_the_form_17_wage_sheet(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'Rallis C44 - Direct', 'address_line_1' => 'Plot No. C - 44', 'district' => 'Bharuch']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        foreach ([['Haresh', 'SS1165', 13897, 1668, '123456789012'], ['Dharmesh', 'SS1879', 13362.5, 1604, null]] as [$name, $code, $basic, $pf, $aadhar]) {
            $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => $name, 'last_name' => 'P', 'employee_code' => $code, 'pay_frequency' => 'daily', 'aadhar_card_no' => $aadhar]);
            $employee->salaryElements()->create(['element' => 'basic', 'daily' => 534.5, 'monthly' => 13897, 'yearly' => 0]);
            $employee->salaryElements()->create(['element' => 'hra', 'daily' => 320.7, 'monthly' => 8338, 'yearly' => 0]);
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'daily',
                'attendance' => ['days_in_month' => 31, 'paid_days' => 26, 'present' => 24, 'half_days' => 0, 'week_offs' => 4, 'holidays' => 2, 'lop' => 1, 'unpaid_leave' => 0, 'ot_hours' => 0],
                'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => $basic]], 'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => $pf]],
                'employer' => [['key' => 'employer_epf', 'label' => 'Employer EPF (3.67%)', 'amount' => 500]],
                'gross_earnings' => $basic, 'total_deductions' => $pf, 'net_pay' => $basic - $pf,
            ]);
        }

        // Haresh worked the 2 Oct holiday: the sheet marks it PH with 8 hours in the OT row, which the payslip counted as overtime.
        $haresh = Employee::where('employee_code', 'SS1165')->first();
        AttendanceDay::create(['company_id' => $company->id, 'employee_id' => $haresh->id, 'work_date' => '2026-10-02', 'code' => 'PH', 'ot_hours' => 8]);
        $slip = Payslip::where('employee_id', $haresh->id)->first();
        $slip->update(['attendance' => ['ot_hours' => 10] + $slip->attendance]);

        $this->get(route('payroll.chart', $sheet))->assertSee('Wage sheet (Excel)');
        $this->get(route('payroll.index'))->assertSee('Wage sheet');
        $response = $this->get(route('payroll.wage-sheet', $sheet))->assertOk();
        $this->assertStringContainsString('wage-sheet-2026-10-rallis-c44-direct.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        // Laid out as the Agrawal Metal 26-27 wage sheet.
        $this->assertSame('Form 17 Register of Wages', $rows[0][0]);
        $this->assertSame('CONTRACTOR NAME :', $rows[1][0]);
        $this->assertSame('October 2026', $rows[3][2]);
        $this->assertSame('Site Name:', $rows[4][0]);
        $this->assertStringStartsWith('Rallis C44 - Direct, Plot No. C - 44', $rows[4][2]);
        $this->assertContains('Salary Structure', $rows[4]);
        $this->assertContains('Bank Details', $rows[4]);
        $at = collect($rows)->search(fn ($row) => ($row[0] ?? null) === 'Sr. No.');
        $headings = $rows[$at];
        $this->assertSame(['Sr. No.', 'Emp Code', 'Employee Name', 'Department', 'Designation', 'D.O.J', 'Present Days', 'PH Taken', 'EL', 'Payable Day',
            'Basic Per Day', 'HRA Per Day', 'Conveyance Per Day', 'Bonus Per Day', 'Gross Per Day'], array_slice($headings, 0, 15));
        $haresh = array_combine($headings, $rows[$at + 1]);
        $this->assertSame('SS1165', $haresh['Emp Code']);
        $this->assertEquals(24, $haresh['Present Days']);
        $this->assertEquals(2, $haresh['PH Taken']);
        $this->assertEquals(26, $haresh['Payable Day']);
        $this->assertEquals(534.5, $haresh['Basic Per Day']);
        $this->assertEquals(320.7, $haresh['HRA Per Day']);
        $this->assertEquals(855.2, $haresh['Gross Per Day']);
        $this->assertEquals(13897, $haresh['Basic']);
        $this->assertEquals(13897, $haresh['Gross Salary With Advance']);
        $this->assertEquals(133.63, $haresh['OT Per Hours']);
        foreach (['Basic', 'HRA', 'Conveyance', 'Adv Bonus', 'Gross Salary', 'OT Hours', 'OT Earnings', 'PH', 'PH OT', 'PH Wages'] as $column) {
            $this->assertContains($column, $headings);
        }
        $this->assertEquals(2, $haresh['OT Hours']);
        $this->assertEquals(1, $haresh['PH']);
        $this->assertEquals(8, $haresh['PH OT']);
        $this->assertEquals(1668, $haresh['PF']);
        $this->assertEquals(12229, $haresh['Net Payable']);
        $this->assertEquals(500, $haresh['PF 13%']);
        $this->assertEquals(14397, $haresh['CTC']);
        $this->assertSame('HARESH', $haresh['FIRST NAME']);
        $this->assertSame('HARESH P', $haresh['NAME']);

        $total = array_combine($headings, $rows[$at + 3]);
        $this->assertSame('Total', $total['Employee Name']);
        $this->assertEquals(27259.5, $total['Gross Salary']);
        $this->assertEquals(3272, $total['PF']);
        $this->assertEquals(52, $total['Payable Day']);
        $this->assertEmpty($total['Basic Per Day']);
    }

    public function test_daramic_downloads_its_own_wage_sheet(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'Daramic Battery Separator India Pvt Ltd', 'contract' => 'Direct']);
        // On the wage register like the TOESL sites, but not one: its own sheet, not the TOESL one.
        \App\Models\PayrollSetting::create(['company_id' => $company->id, 'calculation_method' => 'wage_register']);
        $fitter = \App\Models\Position::factory()->for($company)->create(['name' => 'Fitter']);
        $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => 'Rahul', 'middle_name' => null, 'last_name' => 'Valand', 'position_id' => $fitter->id,
            'date_of_joining' => '2024-07-01', 'account_number' => '137401513416', 'ifsc_code' => 'ICIC0001374', 'bank_name' => 'ICICI Bank']);
        $employee->forceFill(['employee_code' => 'SS1797'])->save();
        $employee->salaryElements()->create(['element' => 'basic', 'daily' => 534.5, 'monthly' => 13897, 'yearly' => 166764]);
        $employee->salaryElements()->create(['element' => 'hra', 'daily' => 298.57, 'monthly' => 7762.82, 'yearly' => 93153.84]);
        \App\Models\EmployeeCodeChange::create(['employee_id' => $employee->id, 'old_code' => 'SS0882', 'new_code' => 'SS1797', 'status' => 'approved']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        Payslip::create(['salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
            'attendance' => ['paid_days' => 29, 'ot_hours' => 32, 'days_in_month' => 31],
            'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => 13000.42], ['key' => 'hra', 'label' => 'HRA', 'amount' => 7261.99], ['key' => 'bonus_amount', 'label' => 'BONUS', 'amount' => 1082.93], ['key' => 'overtime', 'label' => 'OVERTIME', 'amount' => 4276]],
            'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => 1560], ['key' => 'esi', 'label' => 'ESI', 'amount' => 129.57], ['key' => 'pt', 'label' => 'PT', 'amount' => 200],
                ['key' => 'adjustment:1', 'label' => 'Canteen Deduction', 'amount' => 350], ['key' => 'adjustment:2', 'label' => 'Travelling Deduction', 'amount' => 350]],
            'employer' => [['key' => 'employer_epf', 'amount' => 1690], ['key' => 'employer_esi', 'amount' => 561.48]],
            'gross_earnings' => 25621.34, 'total_deductions' => 2589.57, 'net_pay' => 23032]);

        $path = tempnam(sys_get_temp_dir(), 'dar').'.xlsx';
        file_put_contents($path, $this->get(route('payroll.wage-sheet', $sheet))->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $cell = function (string $ref) use ($xml): string {
            preg_match('~<c r="'.$ref.'"[^>]*?(?:/>|>(.*?)</c>)~s', $xml, $m);

            return html_entity_decode(strip_tags(preg_replace('~<f>.*?</f>~', '', $m[1] ?? '')));
        };

        $this->assertStringContainsString('<sheet name="Oct 26"', $zip->getFromName('xl/workbook.xml'));
        $this->assertSame(['Form 17 Register of wages', '46296', 'Payable   Day', 'Travelling', 'Canteen', 'Billing'], array_map($cell, ['A1', 'E4', 'H5', 'AA5', 'AB5', 'AP5']));
        $this->assertSame(['1', 'SS0882', 'Rahul Valand', 'SS1797', 'Fitter', '29', '534.5', '298.57', '13000.42', '7261.99', '1082.93', '32', '4276'],
            array_map($cell, ['A6', 'B6', 'C6', 'D6', 'F6', 'H6', 'I6', 'J6', 'M6', 'N6', 'Q6', 'U6', 'V6']));
        $this->assertSame(['1560', '200', '129.57', '350', '350', '1690', '561.48', '23032', '31', '137401513416', 'RAHUL VALAND'],
            array_map($cell, ['X6', 'Y6', 'Z6', 'AA6', 'AB6', 'AH6', 'AI6', 'AL6', 'AM6', 'AQ6', 'AZ6']));
        foreach (['<f>SUM(I6:K6)</f>', '<f>M6+V6</f>', '<f>SUM(X6:AD6)</f>', '<f>W6+AH6+AI6+AJ6</f>', '<f>AK6*8.33%</f>', '<f>SUM(AP6:AP6)</f>'] as $formula) {
            $this->assertStringContainsString($formula, $xml);
        }
        $this->assertSame('Total', $cell('C7'));
    }

    public function test_a_salary_adjustment_has_its_own_column_headed_with_its_name(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'GNAL']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        foreach ([['Haresh', 'G001', [['key' => 'adjustment:a', 'label' => 'Uniform Recovery', 'amount' => 300], ['key' => 'adjustment:b', 'label' => 'Canteen Deduction', 'amount' => 450], ['key' => 'loan', 'label' => 'Loan', 'amount' => 1000]]],
            ['Dharmesh', 'G002', [['key' => 'adjustment:c', 'label' => 'canteen deduction ', 'amount' => 200]]]] as [$name, $code, $deductions]) {
            $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => $name, 'last_name' => 'P', 'employee_code' => $code]);
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
                'attendance' => ['paid_days' => 30], 'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => 15000]],
                'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => 1800], ...$deductions], 'employer' => [],
                'gross_earnings' => 15000, 'total_deductions' => 1800 + collect($deductions)->sum('amount'), 'net_pay' => 0,
            ]);
        }

        $table = \App\Services\Payroll\WageSheet::table($sheet);
        // Named as entered in Salary adjustments, one column each (the same name once); a loan stays in Other Deductions.
        $this->assertSame(['PF', 'PT', 'Employee ESIC (0.75%)', 'PF Adjustment', 'LWF', 'Uniform Recovery', 'Canteen Deduction', 'Other Deductions', 'Total Deduction'], $table['groups']['Deductions']);
        $headings = array_merge(...array_values($table['groups']));
        $at = fn (string $heading) => array_search($heading, $headings, true);
        $this->assertSame([300.0, 450.0, 1000.0], [$table['lines'][0][$at('Uniform Recovery')], $table['lines'][0][$at('Canteen Deduction')], $table['lines'][0][$at('Other Deductions')]]);
        $this->assertSame([0.0, 200.0, 0.0], [$table['lines'][1][$at('Uniform Recovery')], $table['lines'][1][$at('Canteen Deduction')], $table['lines'][1][$at('Other Deductions')]]);
        $this->assertEquals(650, $table['totals'][$at('Canteen Deduction')]);
        $this->get(route('payroll.wage-sheet', $sheet))->assertOk();
    }

    public function test_the_salary_generate_sheet_names_each_salary_adjustment_too(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'DCM Shriram - WWSS']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => 'Haresh', 'last_name' => 'P']);
        Payslip::create([
            'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
            'attendance' => ['paid_days' => 30], 'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => 15000]],
            'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => 1800], ['key' => 'adjustment:a', 'label' => 'Uniform Recovery', 'amount' => 300], ['key' => 'loan', 'label' => 'Loan', 'amount' => 1000]],
            'employer' => [], 'gross_earnings' => 15000, 'total_deductions' => 3100, 'net_pay' => 11900,
        ]);

        $statement = \App\Services\Payroll\SalaryStatement::for($sheet);
        $headings = array_column($statement['columns'], 0);
        // After PT: the adjustment by its name, then what is left (the loan) as Other deductions; all in the total.
        $this->assertSame(['PF Ded', 'ESIC Ded', 'PT Ded', 'Uniform Recovery', 'Other deductions', 'Tot Deduction'], array_values(array_filter($headings, fn ($h) => in_array($h, ['PF Ded', 'ESIC Ded', 'PT Ded', 'Uniform Recovery', 'Other deductions', 'Tot Deduction'], true))));
        $this->assertSame('Other deductions', $headings[array_search('Uniform Recovery', $headings, true) + 1]);
        $this->assertEquals([300, 1000], [$statement['rows'][0]['adjustment:uniform recovery'], $statement['rows'][0]['other_deductions']]);
        $this->assertContains('adjustment:uniform recovery', $statement['columns']['total_deductions'][2]);
        $this->get(route('payroll.chart', $sheet))->assertOk()->assertSeeInOrder(['PT Ded', 'Uniform Recovery', 'Other deductions', 'Tot Deduction']);
        $this->get(route('payroll.chart.export', $sheet))->assertOk();
    }
}
