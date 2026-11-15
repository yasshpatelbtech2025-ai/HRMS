<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeSalaryElement;
use App\Models\FullFinalSettlement;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use App\Support\FullAndFinal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FullAndFinalTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create(['establishment_name' => 'Amneal Pharmaceuticals']);
        $this->employee = Employee::factory()->create([
            'company_id' => $this->company->id, 'employee_code' => 'SS1001', 'first_name' => 'Ravi', 'middle_name' => null, 'last_name' => 'Patel',
            'date_of_joining' => '2019-01-10', 'separation_date' => '2026-10-20', 'uan_code' => '101234567890',
        ]);
        foreach (['basic' => 15600, 'hra' => 6240, 'conveyance' => 1600] as $element => $monthly) {
            $this->employee->salaryElements()->create(['element' => $element, 'monthly' => $monthly, 'yearly' => $monthly * 12]);
        }
        $this->payslip('2026-09-01', 30, [['basic', 'BASIC', 15600], ['hra', 'House Rent Allowance (HRA)', 6240], ['conveyance', 'CONVEYANCE', 1600], ['overtime', 'OVERTIME (8 hrs)', 1200]], [['pf', 'PF', 1800], ['pt', 'PROF TAX', 200]]);
        $this->payslip('2026-10-01', 20, [['basic', 'BASIC', 10064.52], ['hra', 'House Rent Allowance (HRA)', 4025.81], ['conveyance', 'CONVEYANCE', 1032.26]], [['pf', 'PF', 1208], ['pt', 'PROF TAX', 200]]);
        $this->actingAs(User::factory()->create());
    }

    private function payslip(string $month, float $paidDays, array $earnings, array $deductions): void
    {
        $sheet = SalarySheet::create(['company_id' => $this->company->id, 'month' => $month, 'generated_at' => now(), 'status' => 'approved']);
        $line = fn ($rows) => array_map(fn ($r) => ['key' => $r[0], 'label' => $r[1], 'amount' => $r[2]], $rows);
        Payslip::create([
            'salary_sheet_id' => $sheet->id, 'company_id' => $this->company->id, 'employee_id' => $this->employee->id, 'month' => $month, 'pay_frequency' => 'monthly',
            'attendance' => ['paid_days' => $paidDays], 'earnings' => $line($earnings), 'deductions' => $line($deductions), 'employer' => [],
            'gross_earnings' => 0, 'total_deductions' => 0, 'net_pay' => 0,
        ]);
    }

    public function test_the_sheet_is_filled_from_the_record_and_the_last_two_payslips(): void
    {
        $v = FullAndFinal::defaults($this->employee);

        $this->assertSame(['Ravi Patel', 'SS1001', '2019-01-10', '2026-10-20', 20.0, '2026-09', '2026-10'], [$v['name'], $v['code'], $v['joining'], $v['relieving'], $v['paid_days'], $v['previous_month'], $v['last_month']]);
        $this->assertSame(['Basic', 'HRA', 'Conveyance', 'Overtime'], array_column($v['earnings'], 'label'));
        $this->assertEquals(['label' => 'Basic', 'standard' => 15600, 'previous' => 15600, 'last' => 10064.52], $v['earnings'][0]);
        $this->assertEquals(['label' => 'Overtime', 'standard' => 0, 'previous' => 1200, 'last' => 0], $v['earnings'][3]);
        $this->assertSame(['P.F.', 'P.Tax', 'Notice Days Short', 'Canteen'], array_column($v['deductions'], 'label'));
        $this->assertEquals(3008, $v['deductions'][0]['amount']);
        $this->assertSame('UAN 101234567890', $v['pf']);

        $v['pl_days'] = 10;
        $t = FullAndFinal::totals($v);
        $this->assertEqualsWithDelta(39762.59, $t['total_a'], 0.001);
        $this->assertEqualsWithDelta(6000, $t['pl'], 0.001); // 15600 × 10 ÷ 26
        $this->assertEquals(3408, $t['deductions']);
        $this->assertEquals(round(39762.59 + 6000 - 3408), $t['net']);
        $this->assertSame(7.8, $t['service']);
        $this->assertSame([8, 72000.0], [$t['gratuity_years'], $t['gratuity']]); // 7 yrs 9 months → 8; 15600 × 15 ÷ 26 × 8
    }

    public function test_no_gratuity_before_five_years(): void
    {
        $this->assertSame([null, null], FullAndFinal::gratuity(['joining' => '2022-01-01', 'relieving' => '2026-10-20', 'basic_da' => 15000]));
        $this->assertSame([5, 43269.0], FullAndFinal::gratuity(['joining' => '2021-04-01', 'relieving' => '2026-03-31', 'basic_da' => 15000]));
    }

    public function test_the_page_opens_saves_changes_and_downloads_the_excel(): void
    {
        $this->get(route('employees.full-final', ['employee' => $this->employee->uuid]))->assertOk()
            ->assertSee('Full &amp; Final Settlement', false)->assertSee('Ravi Patel');

        $v = FullAndFinal::defaults($this->employee);
        $v['earnings'][] = ['label' => '', 'standard' => '', 'previous' => '', 'last' => '']; // an empty row from the page
        $v['deductions'][2]['amount'] = 1200;
        $v['notice_days'] = 2;
        $this->post(route('employees.full-final.save', $this->employee), $v + ['action' => 'save'])->assertRedirect()->assertSessionHas('status');
        $saved = FullFinalSettlement::where('employee_id', $this->employee->id)->first();
        $this->assertCount(4, $saved->values['earnings']);
        $this->assertEquals(1200, $saved->values['deductions'][2]['amount']);
        $this->assertEquals(round(39762.59 - 3408 - 1200), $saved->net_payable);

        // Reopening shows the saved sheet.
        $this->get(route('employees.full-final', ['employee' => $this->employee->uuid]))->assertViewHas('values', fn ($values) => $values['notice_days'] == 2);

        $response = $this->post(route('employees.full-final.save', $this->employee), $v + ['action' => 'download']);
        $response->assertOk()->assertDownload('FnF-ss1001-ravi-patel.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $template = new \ZipArchive;
        $template->open(resource_path('templates/full-and-final.xlsx'));
        // The firm's styles untouched, and every part still well-formed.
        $this->assertSame($template->getFromName('xl/styles.xml'), $zip->getFromName('xl/styles.xml'));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(@simplexml_load_string($zip->getFromIndex($i)), "$name is not well-formed");
            }
        }
        $this->assertStringContainsString('<c r="B5" s="74" t="inlineStr"><is><t xml:space="preserve">Ravi Patel</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="B8" s="3"><v>43475</v></c>', $sheet); // 10-Jan-2019
        $this->assertStringContainsString('<c r="D12" s="58"><v>46266</v></c>', $sheet); // Sep-2026
        $this->assertStringContainsString('<c r="A13" s="43" t="inlineStr"><is><t xml:space="preserve">Basic</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="E13" s="59"><v>10064.52</v></c>', $sheet);
        $this->assertStringContainsString('<c r="F13" s="59"><f>D13+E13</f><v>25664.52</v></c>', $sheet);
        $this->assertStringContainsString('<c r="H15" s="80"><v>1200</v></c>', $sheet);
        $this->assertStringContainsString('<c r="B34" s="20"><f>ROUND(B32-B33,0)</f><v>35155</v></c>', $sheet);
        $this->assertStringContainsString('<c r="B38" s="2"><v>8</v></c>', $sheet);
        $this->assertStringContainsString('<c r="A17" s="44"/>', $sheet); // unused earning rows are empty
        $zip->close();
    }

    public function test_employees_of_other_companies_are_out_of_reach(): void
    {
        $other = Company::factory()->create();
        $this->actingAs(User::factory()->user([$other])->create());
        $this->post(route('employees.full-final.save', $this->employee), ['action' => 'save'])->assertNotFound();
    }
}
