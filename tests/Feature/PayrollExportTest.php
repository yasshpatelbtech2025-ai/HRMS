<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_payroll_tab_offers_csv_and_excel_and_manage_salary_also_copy_pdf_print(): void
    {
        Carbon::setTestNow('2026-10-05 12:00:00');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'PI Industry']);
        $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => 'Gopal', 'last_name' => 'Bhat']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-09-01', 'generated_at' => now()]);
        Payslip::create([
            'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-09-01',
            'pay_frequency' => 'monthly', 'attendance' => ['paid_days' => 30, 'lop' => 0, 'unpaid_leave' => 0, 'ot_hours' => 0],
            'earnings' => [['key' => 'basic', 'label' => 'BASIC', 'amount' => 12000]], 'deductions' => [], 'employer' => [],
            'gross_earnings' => 12000, 'total_deductions' => 0, 'net_pay' => 12000,
        ]);

        $pages = [
            'payroll.index' => [],
            'payroll.salaries' => [],
            'payroll.advances' => [],
            'payroll.adjustments' => [],
            'payroll.revisions' => [],
            'payroll.current' => ['company' => $company->uuid],
            'payroll.loans' => [],
        ];
        foreach ($pages as $route => $query) {
            $this->get(route($route, $query))->assertOk()->assertSeeInOrder(['CSV', 'Excel'], false);
        }
        $this->get(route('payroll.salaries'))->assertSeeInOrder(['Copy', 'CSV', 'Excel', 'PDF', 'Print']);
        $this->get(route('payroll.chart', $sheet))->assertSeeInOrder(['CSV', 'Excel', 'Print']);

        $exports = [
            'payroll.export' => ['format' => 'xlsx'],
            'payroll.advances.export' => ['format' => 'xlsx'],
            'payroll.adjustments.export' => ['format' => 'xlsx'],
            'payroll.revisions.export' => ['format' => 'xlsx'],
            'payroll.current.export' => ['format' => 'xlsx', 'company' => $company->uuid],
            'payroll.loans.export' => ['format' => 'xlsx'],
            'payroll.salaries.export' => ['format' => 'xlsx'],
        ];
        foreach ($exports as $route => $params) {
            $this->get(route($route, $params))->assertOk()->assertDownload();
            $this->get(route($route, ['format' => 'csv'] + $params))->assertOk()->assertDownload();
        }

        $csv = $this->get(route('payroll.salaries.export', ['format' => 'csv', 'salary_month' => '2026-09']))->streamedContent();
        $this->assertStringContainsString('Gopal Bhat', $csv);
        $this->assertStringContainsString('12000.00', $csv);

        $pdf = $this->get(route('payroll.salaries.export', ['format' => 'pdf']))->assertOk()->assertDownload('employee-salary.pdf')->streamedContent();
        $this->assertStringStartsWith('%PDF', $pdf);

        $this->get(route('payroll.chart.export', [$sheet, 'format' => 'csv']))->assertOk()->assertDownload();
        $this->get(route('payroll.salaries.export', ['format' => 'docx']))->assertNotFound();
    }

    public function test_the_salary_chart_has_one_overtime_column_and_a_total_under_every_column(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        foreach ([['Mathew', 16, 2153.36, 2, 1745], ['Barad', 64, 8392, 1, 1637]] as [$name, $hours, $ot, $phDays, $pf]) {
            $employee = Employee::factory()->create(['company_id' => $company->id, 'first_name' => $name]);
            $earnings = [
                ['key' => 'basic', 'label' => 'BASIC', 'amount' => 13000],
                ['key' => 'ph_wages', 'label' => "PH PRESENT WAGES ({$phDays} days)", 'amount' => 1000 * $phDays],
                ['key' => 'overtime', 'label' => "OVERTIME ({$hours} hrs)", 'amount' => $ot],
            ];
            $gross = 13000 + 1000 * $phDays + $ot;
            Payslip::create([
                'salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01',
                'pay_frequency' => 'daily', 'attendance' => ['paid_days' => 26, 'lop' => 0, 'unpaid_leave' => 0, 'ot_hours' => $hours],
                'earnings' => $earnings, 'deductions' => [['key' => 'pf', 'label' => 'PF', 'amount' => $pf]], 'employer' => [],
                'gross_earnings' => $gross, 'total_deductions' => $pf, 'net_pay' => $gross - $pf,
            ]);
        }

        // The "Salary Generate" format: fixed columns, overtime and PH wages each in one column.
        $this->get(route('payroll.chart', $sheet))->assertOk()
            ->assertSeeInOrder(['Sl No', 'Employee Name', 'Emp ID', 'Payable Days', 'LOP', 'OT hours', 'PH Present', 'Earnings', 'Deductions', 'Net Salary', 'Employer Contribution',
                'Basic', 'HRA', 'Conveyance', 'Gross(H+I+J)', 'Bonus', 'Leave', 'Overtime wages', 'PH Present Wages', 'Total Earnings(K+L+M+N+O)', 'PF Ded', 'ESIC Ded', 'PT Ded', 'Tot Deduction'])
            ->assertDontSee('OVERTIME (16 hrs)')
            ->assertSeeInOrder(['Total', '52', '0', '80', '0', '26,000.00', '26,000.00', '10,545.36', '3,000.00', '39,545.36', '3,382.00', '3,382.00', '36,163.36']);

        $csv = $this->get(route('payroll.chart.export', [$sheet, 'format' => 'csv']))->streamedContent();
        $this->assertSame(['Sl No', 'Employee Name', 'Emp ID', 'Payable Days', 'LOP', 'OT hours', 'PH Present', 'Basic', 'HRA', 'Conveyance', 'Gross(H+I+J)', 'Bonus', 'Leave', 'Overtime wages', 'PH Present Wages',
            'Total Earnings(K+L+M+N+O)', 'PF Ded', 'ESIC Ded', 'PT Ded', 'Tot Deduction', 'Net Salary', 'Employer EPS (8.33%)', 'Employer EPF (3.67%)', 'Employer PF admin & EDLI (1%)', 'Employer ESI (3.25%)'],
            str_getcsv(strtok($csv, "\n")));
        $this->assertStringContainsString(',Total,,52,0,80,0,26000,0,0,26000,0,0,10545.36,3000,39545.36,3382,0,0,3382,36163.36,0,0,0,0', $csv);

        // The Excel sheet has the format's group headings and its formulas.
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $this->get(route('payroll.chart.export', $sheet))->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        foreach (['<mergeCell ref="H1:P1"/>', '<mergeCell ref="Q1:T1"/>', '<mergeCell ref="V1:Y1"/>', '<f>H3+I3+J3</f>', '<f>K3+L3+M3+N3+O3</f>', '<f>Q3+R3+S3</f>', '<f>P3-T3</f>', '<f>SUM(U3:U4)</f>'] as $part) {
            $this->assertStringContainsString($part, $xml);
        }
    }
}
