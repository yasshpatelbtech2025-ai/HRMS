<?php

namespace Tests\Feature;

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

        $this->assertSame('Form 17 Wage Sheet', $rows[0][0]);
        $this->assertSame('Rallis C44 - Direct', $rows[1][6]);
        $this->assertSame('October 2026', $rows[3][2]);
        $at = collect($rows)->search(fn ($row) => ($row[0] ?? null) === 'Sr No');
        $headings = $rows[$at];
        $haresh = array_combine($headings, $rows[$at + 1]);
        $this->assertSame('SS1165', $haresh['Emp. Code']);
        $this->assertEquals(26, $haresh['Paid days']);
        $this->assertSame('Day', $haresh['Rate per']);
        $this->assertEquals(534.5, $haresh['Basic + DA']);
        $this->assertEquals(855.2, $haresh['Gross rate']);
        $this->assertEquals(13897, $haresh['BASIC']);
        $this->assertEquals(12229, $haresh['Net Payable']);
        $this->assertEquals(14397, $haresh['CTC']);
        $this->assertSame('123456789012', $haresh['Aadhar No']);

        $total = array_combine($headings, $rows[$at + 3]);
        $this->assertSame('Total', $total['Name']);
        $this->assertEquals(27259.5, $total['Gross Salary']);
        $this->assertEquals(3272, $total['PF']);
        $this->assertEquals(52, $total['Paid days']);
    }
}
