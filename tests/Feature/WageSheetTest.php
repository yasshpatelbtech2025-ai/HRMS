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
}
