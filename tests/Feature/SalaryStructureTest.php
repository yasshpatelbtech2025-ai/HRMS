<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\SalaryStructureUpload;
use App\Models\User;
use App\Support\SheetImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

class SalaryStructureTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string ...$lines): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('structure.csv', implode("\n", $lines));
    }

    private function amounts(Employee $employee): array
    {
        return $employee->salaryElements()->get()->mapWithKeys(fn ($e) => [$e->element => [(float) $e->daily, (float) $e->monthly]])->sortKeys()->all();
    }

    public function test_a_company_salary_structure_is_uploaded_by_employee_code(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $monthly = Employee::factory()->for($company)->create(['employee_code' => '0007', 'pay_frequency' => 'monthly']);
        $daily = Employee::factory()->for($company)->create(['employee_code' => 'D12', 'pay_frequency' => 'daily']);
        $untouched = Employee::factory()->for($company)->create(['employee_code' => '0009']);
        $monthly->salaryElements()->create(['element' => 'conveyance', 'monthly' => 1600, 'yearly' => 19200]);
        $monthly->salaryElements()->create(['element' => 'hra', 'monthly' => 900, 'yearly' => 10800]);
        $untouched->salaryElements()->create(['element' => 'basic', 'monthly' => 5000, 'yearly' => 60000]);

        $this->get(route('payroll.structure', ['company' => $company->uuid]))->assertOk()->assertSee('Upload Salary Structure');
        $this->get(route('payroll.structure.template', $company))->assertOk()->assertDownload();

        // Excel dropped the leading zeros of 0007; "Spl Allowance" and "VDA" are other names; HRA blank removes it.
        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Sr No,Emp Code,Name,Basic,VDA,HRA,Spl Allowance,Bonus %',
            '1,7,Asha,"12,000",2600,,500,8.33',
            '2,d12,Ravi,500,100,50,,',
            '3,X99,Stranger,1,1,1,1,1',
        )])->assertRedirect(route('payroll.structure', ['company' => $company->uuid]))
            ->assertSessionHas('status', 'Salary structure saved for 2 employees. Not employees of '.$company->establishment_name.', so left out: X99. 1 employee was not in the sheet and keeps their salary.');

        $this->assertSame([
            'basic' => [round(12000 / 26, 4), 12000.0], 'bonus' => [0.0, 8.33], 'conveyance' => [round(1600 / 26, 4), 1600.0],
            'da' => [100.0, 2600.0], 'special_allowance' => [round(500 / 26, 4), 500.0],
        ], $this->amounts($monthly));
        // A daily-rate employee's amounts are per day.
        $this->assertSame(['basic' => [500.0, 13000.0], 'da' => [100.0, 2600.0], 'hra' => [50.0, 1300.0]], $this->amounts($daily));
        $this->assertSame(['basic' => [round(5000 / 26, 4), 5000.0]], $this->amounts($untouched));

        $upload = SalaryStructureUpload::sole();
        $this->assertSame(['basic', 'da', 'hra', 'special_allowance', 'bonus'], $upload->elements);
        Storage::disk('local')->assertExists($upload->path);
        $this->get(route('payroll.structure.download', $upload))->assertOk()->assertDownload('structure.csv');
        $this->get(route('payroll.structure', ['company' => $company->uuid]))->assertOk()->assertSee(['structure.csv', 'Special Allowance', '8.33%', '12,000.00']);
    }

    /** The layout of the client sheets: a Form 17 title block, per-day amounts, a "Bonus" amount and a Total row. */
    public function test_the_client_wage_register_layout_is_read(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $sonu = Employee::factory()->for($company)->create(['employee_code' => 'SS1742', 'pay_frequency' => 'daily']);
        $ashok = Employee::factory()->for($company)->create(['employee_code' => 'SS1743', 'pay_frequency' => 'daily']);
        $wtp = Employee::factory()->for($company)->create(['employee_code' => 'SS1900', 'pay_frequency' => 'daily']);

        $path = tempnam(sys_get_temp_dir(), 'structure').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('OCT 26(STP)');
        $writer->addRow(Row::fromValues(['Form 17 Register of Wages']));
        $writer->addRow(Row::fromValues(['CONTRACTOR NAME :', '', 'Srympex Staffing PVT LTD']));
        $writer->addRow(Row::fromValues(['Site Name:', '', 'Thermax Ltd C/O Tata Consultancy Services Ltd(STP)', '', '', '', 'Salary Structure']));
        $writer->addRow(Row::fromValues(['Sr. No.', 'Emp Code', 'Employee Name', 'Department', 'Designation', 'D.O.J', 'Basic Per Day', 'HRA Per Day', 'Other Allowance', 'Conveyance', 'Bonus', 'Leave', 'Gross per day']));
        $writer->addRow(Row::fromValues([1, 'SS1742', 'Sonu Kumar Singh', 'STP', 'Incharge', '2026-07-01', 860.53846153846, 516.30769230769, 0, 240.96622115385, 0, 0, '=SUM(G5:K5)']));
        $writer->addRow(Row::fromValues([2, 'SS1743', 'Parmar Ashokbhai Alabhai', 'STP', 'Operator', '2026-07-01', 524.5, 212.80769230769, 0, -0.0023076923077427, 43.692307692308, 0, '=SUM(G6:K6)']));
        $writer->addRow(Row::fromValues(['', '', 'Total', '', '', '', '=SUM(G5:G6)', '=', '', '=', '=', '', '=']));
        $writer->addNewSheetAndMakeItCurrent()->setName('OCT 26(WTP)');
        $writer->addRow(Row::fromValues(['Sr. No.', 'Emp Code', 'Employee Name', 'Basic Per Day', 'HRA Per Day']));
        $writer->addRow(Row::fromValues([1, 'SS1900', 'Wtp Operator', 500, 100]));
        $writer->close();

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'Salary_Structure_TCS.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Salary structure saved for 3 employees.');

        $this->assertSame(['basic' => [860.5385, 22374.0], 'conveyance' => [240.9662, 6265.12], 'hra' => [516.3077, 13424.0]], $this->amounts($sonu));
        // The bonus amount is 8.33% of the basic; the -0.0023 conveyance is nothing.
        $this->assertSame(['basic' => [524.5, 13637.0], 'bonus' => [0.0, 8.33], 'hra' => [212.8077, 5533.0]], $this->amounts($ashok));
        $this->assertSame(['basic' => [500.0, 13000.0], 'hra' => [100.0, 2600.0]], $this->amounts($wtp));
    }

    public function test_the_heading_can_say_the_amount_is_per_day_or_per_month(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create(['employee_code' => 'A1', 'pay_frequency' => 'daily']);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Employee Code,Basic per month,HRA/day',
            'A1,13000,40',
        )])->assertSessionHas('status');

        $this->assertSame(['basic' => [500.0, 13000.0], 'hra' => [40.0, 1040.0]], $this->amounts($employee));
    }

    public function test_nothing_is_saved_when_a_row_is_wrong(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create(['employee_code' => 'A1']);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Employee Code,Name,Basic,Bonus %',
            'A1,Asha,abc,120',
            ',Ravi,100,',
            ',Total,100,',
            'a1,Asha,100,',
        )])->assertSessionHas('import_errors', [
            'Row 2: Basic "abc" is not an amount.',
            'Row 2: Bonus % "120" must be a percentage of basic (up to 100).',
            'Row 3: the employee code is required.',
            'Row 5: employee code a1 is in the sheet twice.',
        ]);

        $this->assertSame([], $this->amounts($employee));
        $this->assertSame(0, SalaryStructureUpload::count());

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv('Employee Code,Name', 'A1,Asha')])
            ->assertSessionHasErrors('file');
    }

    public function test_a_user_only_uploads_for_their_companies(): void
    {
        Storage::fake('local');
        $theirs = Company::factory()->create();
        $other = Company::factory()->create();
        $employee = Employee::factory()->for($other)->create(['employee_code' => 'A1']);
        $this->actingAs(User::factory()->user([$theirs])->create());

        $this->post(route('payroll.structure.store'), ['company_id' => $other->id, 'file' => $this->csv('Employee Code,Basic', 'A1,100')])
            ->assertSessionHasErrors('company_id');
        $this->get(route('payroll.structure.template', $other))->assertNotFound();
        $this->assertSame([], $this->amounts($employee));
    }
}
