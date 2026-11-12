<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollSetting;
use App\Models\Position;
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
        $sonu = Employee::factory()->for($company)->create(['employee_code' => 'SS1742', 'pay_frequency' => 'monthly', 'follows_company_basis' => true]);
        $ashok = Employee::factory()->for($company)->create(['employee_code' => 'SS1743', 'pay_frequency' => 'monthly', 'follows_company_basis' => true]);
        $wtp = Employee::factory()->for($company)->create(['employee_code' => 'SS1900', 'pay_frequency' => 'monthly', 'follows_company_basis' => true]);

        $path = tempnam(sys_get_temp_dir(), 'structure').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('OCT 26(STP)');
        $writer->addRow(Row::fromValues(['Form 17 Register of Wages']));
        $writer->addRow(Row::fromValues(['CONTRACTOR NAME :', '', 'Srympex Staffing PVT LTD']));
        $writer->addRow(Row::fromValues(['Site Name:', '', 'Thermax Ltd C/O Tata Consultancy Services Ltd(STP)', '', '', '', 'Salary Structure']));
        $writer->addRow(Row::fromValues(['Sr. No.', 'Emp Code', 'Employee Name', 'Department', 'Designation', 'D.O.J', 'Basic Per Day', 'HRA Per Day', 'Other Allowance', 'Conveyance', 'Bonus', 'Leave', 'Gross per day']));
        $writer->addRow(Row::fromValues([1, 'SS1742', 'Sonu Kumar Singh', 'STP', 'Incharge', '2026-07-01', 860.53846153846, 516.30769230769, 0, 240.96622115385, 0, 33.1, '=SUM(G5:K5)']));
        $writer->addRow(Row::fromValues([2, 'SS1743', 'Parmar Ashokbhai Alabhai', 'STP', 'Operator', '2026-07-01', 524.5, 212.80769230769, 0, -0.0023076923077427, 43.692307692308, 0, '=SUM(G6:K6)']));
        $writer->addRow(Row::fromValues(['', '', 'Total', '', '', '', '=SUM(G5:G6)', '=', '', '=', '=', '', '=']));
        $writer->addNewSheetAndMakeItCurrent()->setName('OCT 26(WTP)');
        $writer->addRow(Row::fromValues(['Sr. No.', 'Emp Code', 'Employee Name', 'Basic Per Day', 'HRA Per Day']));
        $writer->addRow(Row::fromValues([1, 'SS1900', 'Wtp Operator', 500, 100]));
        $writer->close();

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'Salary_Structure_TCS.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Salary structure saved for 3 employees. Read as a daily wage sheet: '.$company->establishment_name.' is now paid daily.');

        $this->assertSame(['basic' => [860.5385, 22374.0], 'conveyance' => [240.9662, 6265.12], 'hra' => [516.3077, 13424.0], 'leave' => [33.1, 860.6]], $this->amounts($sonu));
        // The bonus is an amount per day, as in the sheet; the -0.0023 conveyance is nothing.
        $this->assertSame(['basic' => [524.5, 13637.0], 'bonus_amount' => [43.6923, 1136.0], 'hra' => [212.8077, 5533.0]], $this->amounts($ashok));
        $this->assertSame(['basic' => [500.0, 13000.0], 'hra' => [100.0, 2600.0]], $this->amounts($wtp));
        $this->assertSame(['daily', 'daily', 'daily'], [$sonu->fresh()->pay_frequency, $ashok->fresh()->pay_frequency, $wtp->fresh()->pay_frequency]);
        $this->assertSame('daily', PayrollSetting::basisFor($company->id));
        $this->get(route('payroll.structure', ['company' => $company->uuid]))->assertOk()
            ->assertSeeInOrder(['Basic', 'HRA', 'Other Allowance', 'Conveyance', 'Bonus', 'Leave', 'Total Gross', 'SS1742', '860.54', '516.31', '-', '240.97', '-', '33.10', '1,650.91']);
    }

    /** Amneal's register: "Days in a month" makes it monthly; the structure is per day; the advance bonus is an amount and replaces a bonus %. */
    public function test_a_monthly_wage_sheet_is_known_and_read(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        PayrollSetting::create(['company_id' => $company->id, 'salary_basis' => 'daily']);
        $fitter = Position::query()->forceCreate(['company_id' => $company->id, 'name' => 'Fitter', 'details' => 'Fitter']);
        $mahesh = Employee::factory()->for($company)->create(['employee_code' => 'SS0431', 'pay_frequency' => 'daily', 'follows_company_basis' => false, 'position_id' => $fitter->id]);
        $mahesh->salaryElements()->create(['element' => 'bonus', 'monthly' => 8.33, 'yearly' => 0]);
        $other = Employee::factory()->for($company)->create(['employee_code' => 'SS0999', 'pay_frequency' => 'daily', 'follows_company_basis' => true]);

        $path = tempnam(sys_get_temp_dir(), 'register').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Sept 26');
        $writer->addRow(Row::fromValues(['From-17,Register Of Wages']));
        $writer->addRow(Row::fromValues(['WAGE MONTH :', '', '', '', '2026-09-01']));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', '', '', '', 'Salary Structure', '', '', '', '', '', '', 'Earnings']));
        $writer->addRow(Row::fromValues(['Sr No', 'Names ', 'Emp Code', 'Designation', 'DOJ', 'Total Attendance', 'Week off days', 'Payable Days', 'Days in a month', 'Minimum Wages',
            'Basic Salary (New)', 'HRA', 'Conveyance', 'Advance Bonus', 'Gross Salary Per Day', 'Gross per month', 'Basic Salary', 'HRA', 'Conveyance', 'Advance Bonus']));
        $writer->addRow(Row::fromValues([1, 'Mahesh Shantibhai Thakor', 'SS0431', 'Fitter', '2022-04-18', 26, 4, 30, 30, 522.5,
            664.80769230769, 398.88210576923, 153.16638461538, 43.52425, 1216.85, 31638, 17285, 10370.93, 3982.33, 1131.63]));
        $writer->addRow(Row::fromValues(['Total Amount', '', '', '', '', 26, 4, 30, 30, 522.5, 664.8, 398.9, 153.2, 43.5]));
        $writer->addRow(Row::fromValues(['', 'Employers PF Contribution', '', 1950]));
        $writer->addRow(Row::fromValues(['', 'Service Charges', 0.085, 2700]));
        $writer->close();

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'Amneal Wage sheet.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Salary structure saved for 1 employee. Read as a monthly wage sheet: '.$company->establishment_name.' is now paid monthly. 1 employee was not in the sheet and keeps their salary.');

        // Per day × 26 a month, from the structure columns, not the month's earnings.
        $this->assertSame([
            'basic' => [664.8077, 17285.0], 'bonus_amount' => [43.5243, 1131.63], 'conveyance' => [153.1664, 3982.33], 'hra' => [398.8821, 10370.93],
        ], $this->amounts($mahesh));
        $this->assertSame(['monthly', true], [$mahesh->fresh()->pay_frequency, $mahesh->fresh()->follows_company_basis]);
        $this->assertSame('monthly', $other->fresh()->pay_frequency);
        $this->assertSame('monthly', PayrollSetting::basisFor($company->id));
        $this->assertEquals(522.5, $fitter->fresh()->minimum_wage);
    }

    /** A Thermax-site register: attendance columns but no "Days in a month", so daily; Basic Per Day comes before the earned Basic. */
    public function test_a_daily_wage_sheet_is_known_and_read(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $mathew = Employee::factory()->for($company)->create(['employee_code' => 'SS1703', 'pay_frequency' => 'monthly', 'follows_company_basis' => true]);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Sr. No.,Emp Code,Employee Name,Present Days,PH Taken,EL,Payable Day,Basic Per Day,HRA Per Day,Conveyance,Bonus,Gross per day,Basic,HRA,Conveyance,Gross Salary,Bonus',
            '1,SS1703,Mathew Thomas,26,0,0,26,524.5,320.96153846154,-0.0010576923,43.692307692308,889.15,13637,8345,0,21982,1136',
        )])->assertSessionHas('status', 'Salary structure saved for 1 employee. Read as a daily wage sheet: '.$company->establishment_name.' is now paid daily.');

        $this->assertSame(['basic' => [524.5, 13637.0], 'bonus_amount' => [43.6923, 1136.0], 'hra' => [320.9615, 8345.0]], $this->amounts($mathew));
        $this->assertSame('daily', $mathew->fresh()->pay_frequency);
        $this->assertSame('daily', PayrollSetting::basisFor($company->id));
    }

    /** The template has the six parts and the Total Gross, and goes back up as it is (Total Gross is not read). */
    public function test_the_template_has_the_total_gross_and_uploads_back(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $employee = Employee::factory()->for($company)->create(['employee_code' => 'SS1742', 'pay_frequency' => 'daily']);
        $employee->salaryElements()->create(['element' => 'basic', 'daily' => 860.5385]);
        $employee->salaryElements()->create(['element' => 'hra', 'daily' => 516.3077]);
        $employee->salaryElements()->create(['element' => 'bonus_amount', 'daily' => 43.6923]);

        $path = tempnam(sys_get_temp_dir(), 'template').'.xlsx';
        file_put_contents($path, $this->get(route('payroll.structure.template', $company))->assertOk()->streamedContent());
        $reader = SheetImport::reader();
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        $this->assertSame(['Employee Code *', 'Name', 'Salary Type', 'Basic', 'HRA', 'Other Allowance', 'Conveyance', 'Bonus', 'Leave', 'Total Gross'], $rows[0]);
        $this->assertEquals(['SS1742', $employee->full_name, 'Per day', 860.5385, 516.3077, '', '', 43.6923, '', 1420.54], $rows[1]);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'template.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Salary structure saved for 1 employee. Every employee in the sheet is paid daily: '.$company->establishment_name.' is now paid daily.');
        $this->assertSame(['basic' => [860.5385, 22374.0], 'bonus_amount' => [43.6923, 1136.0], 'hra' => [516.3077, 13424.0]], $this->amounts($employee));
    }

    public function test_rates_per_day_in_the_template_are_read_per_day_whatever_the_salary_type_says(): void
    {
        // Agrwal Metal: the template, downloaded while its staff were on monthly pay, says "Per month";
        // the rates filled in are per day.
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'Agrwal Metal - WWSS']);
        $satish = Employee::factory()->for($company)->create(['employee_code' => 'SS1766', 'pay_frequency' => 'monthly']);
        $office = Employee::factory()->for($company)->create(['employee_code' => 'SS1770', 'pay_frequency' => 'monthly']);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Employee Code *,Name,Salary Type,Basic,HRA,Other Allowance,Conveyance,Bonus,Leave,Total Gross',
            'SS1766,Thakor SatishKumar,Per month,548.69,329.23,,109.06,44.54,,1031.52',
            'SS1770,Office,Per day,513.50,254.50,,,,,768',
        )])->assertSessionHas('status', 'Salary structure saved for 2 employees. Basic under ₹2,000 is a rate per day, so read per day for: SS1766. Every employee in the sheet is paid daily: Agrwal Metal - WWSS is now paid daily.');

        $this->assertEquals(['basic' => [548.69, 14265.94], 'bonus_amount' => [44.54, 1158.04], 'conveyance' => [109.06, 2835.56], 'hra' => [329.23, 8559.98]], $this->amounts($satish));
        $this->assertSame(['daily', 'daily'], [$satish->fresh()->pay_frequency, $office->fresh()->pay_frequency]);
        $this->assertSame('daily', PayrollSetting::basisFor($company->id));

        // "Per month" with a monthly Basic stays monthly.
        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Employee Code *,Salary Type,Basic',
            'SS1770,Per month,15000',
        )])->assertSessionHas('status', 'Salary structure saved for 1 employee. 1 employee was not in the sheet and keeps their salary.');
        $this->assertSame('monthly', $office->fresh()->pay_frequency);
        $this->assertEquals([round(15000 / 26, 4), 15000.0], $this->amounts($office)['basic']);
    }

    public function test_deleting_the_latest_upload_puts_the_salaries_back(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $haresh = Employee::factory()->for($company)->create(['employee_code' => 'SS1165', 'pay_frequency' => 'monthly']);
        $upload = fn (string ...$lines) => $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(...$lines)]);
        $upload('Employee Code,Basic per month,HRA per month', 'SS1165,15000,3000')->assertSessionHas('status');
        $first = SalaryStructureUpload::latest('id')->first();
        $before = $this->amounts($haresh);
        // The wrong sheet: per-day rates that make the company daily and add a DA.
        $upload('Employee Code,Salary Type,Basic,DA', 'SS1165,Per day,462,72.5')->assertSessionHas('status');
        $wrong = SalaryStructureUpload::latest('id')->first();
        $this->assertSame(['daily', 'daily'], [$haresh->fresh()->pay_frequency, PayrollSetting::basisFor($company->id)]);

        $this->get(route('payroll.structure', ['company' => $company->uuid]))->tap(fn ($r) => file_put_contents('C:/Users/Administrator/AppData/Local/Temp/claude/dbg.html', $r->getContent()))->assertSee('Delete &amp; undo', false)
            ->assertSee('action="'.route('payroll.structure.destroy', $wrong).'"', false)->assertDontSee('action="'.route('payroll.structure.destroy', $first).'"', false);
        $this->delete(route('payroll.structure.destroy', $first))->assertSessionHas('error', 'Delete the later uploads first: only the latest upload can be undone.');

        $this->delete(route('payroll.structure.destroy', $wrong))
            ->assertSessionHas('status', 'Deleted structure.csv: the salary of 1 employee is back as it was before it.');
        $this->assertEquals($before, $this->amounts($haresh));
        $this->assertSame('monthly', $haresh->fresh()->pay_frequency);
        $this->assertModelMissing($wrong);
        Storage::disk('local')->assertMissing($wrong->path);

        // An upload from before the salaries were kept can't be undone.
        $first->forceFill(['salaries_before' => null])->save();
        $this->delete(route('payroll.structure.destroy', $first))->assertSessionHas('error');
        $this->assertModelExists($first);

        // Users cannot delete.
        $this->actingAs(User::factory()->user([$company])->create());
        $first->forceFill(['salaries_before' => ['basis' => null, 'employees' => []]])->save();
        $this->delete(route('payroll.structure.destroy', $first));
        $this->assertModelExists($first);
    }

    public function test_a_basic_without_a_da_column_is_basic_and_da(): void
    {
        // Rallis C44: the wage sheet had Basic 462 + DA 72.50; the structure template has Basic 534.50 and no DA.
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $haresh = Employee::factory()->for($company)->create(['employee_code' => 'SS1165', 'pay_frequency' => 'daily']);
        $other = Employee::factory()->for($company)->create(['employee_code' => 'SS1816', 'pay_frequency' => 'daily']);
        $upload = fn (string ...$lines) => $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(...$lines)]);

        $upload('Employee Code,Basic per day,DA per day', 'SS1165,462,72.5', 'SS1816,462,72.5')->assertSessionHas('status');
        $upload('Employee Code,Salary Type,Basic,HRA', 'SS1165,Per day,534.5,320.7')
            ->assertSessionHas('status', 'Salary structure saved for 1 employee. No DA column, so Basic is taken as Basic + DA and the DA saved before is removed for: SS1165. 1 employee was not in the sheet and keeps their salary.');

        $this->assertSame(['basic', 'hra'], array_keys($this->amounts($haresh)));
        $this->assertEquals(534.5, $this->amounts($haresh)['basic'][0]);
        $this->assertArrayHasKey('da', $this->amounts($other), 'an employee not in the sheet keeps their DA');

        // A sheet with only another element (no Basic) leaves the DA alone.
        $upload('Employee Code,HRA per day', 'SS1816,300')->assertSessionHas('status');
        $this->assertArrayHasKey('da', $this->amounts($other));
    }

    public function test_a_monthly_structure_for_a_daily_company_is_read_per_month(): void
    {
        // Thermax Savli: paid daily, its structure sheet has monthly amounts and no Salary Type.
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        PayrollSetting::create(['company_id' => $company->id, 'salary_basis' => 'daily']);
        $employee = Employee::factory()->for($company)->create(['employee_code' => 'SS1748', 'pay_frequency' => 'daily']);

        $this->post(route('payroll.structure.store'), ['company_id' => $company->id, 'file' => $this->csv(
            'Sr No,EMP Code,Names,Minimum Wages,Basic+DA,HRA,Conveyance,Gross Salary,Bonus (8.33%),Leave(5%)',
            '1,SS1748,Jadav Vikrambhai,13585,13585,3001.30,0,16586.30,1131.63,0',
        )])->assertSessionHas('status', 'Salary structure saved for 1 employee.');

        $this->assertEquals(['basic' => [522.5, 13585.0], 'bonus_amount' => [round(1131.63 / 26, 4), 1131.63], 'hra' => [round(3001.30 / 26, 4), 3001.3]], $this->amounts($employee));
        $this->assertSame('daily', $employee->fresh()->pay_frequency);
        $this->assertSame('daily', PayrollSetting::basisFor($company->id));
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
            'a1,Asha,100,',
            ',Total,100,',
            'B2,Under the total,abc,',
        )])->assertSessionHas('import_errors', [
            'Row 2: Basic "abc" is not an amount.',
            'Row 2: Bonus % "120" must be a percentage of basic (up to 100).',
            'Row 3: the employee code is required.',
            'Row 4: employee code a1 is in the sheet twice.',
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
