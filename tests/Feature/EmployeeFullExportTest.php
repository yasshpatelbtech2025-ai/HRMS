<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class EmployeeFullExportTest extends TestCase
{
    use RefreshDatabase;

    private Company $rallis;

    private Company $asian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rallis = Company::factory()->create(['establishment_name' => 'Rallis C44 Direct']);
        $this->asian = Company::factory()->create(['establishment_name' => 'Asian Paints - WWSS']);

        $employee = Employee::factory()->create([
            'company_id' => $this->rallis->id, 'first_name' => 'Dharmesh', 'last_name' => 'Patel', 'employee_code' => 'R001',
            'aadhar_card_no' => '123456789012', 'pan_card_no' => 'ABCDE1234F', 'account_number' => '50100508853226', 'ifsc_code' => 'HDFC0001234',
            'uan_code' => '101343874947', 'ip_number' => '3811498246', 'pay_frequency' => 'daily',
        ]);
        $employee->familyMembers()->create(['relation' => 'father', 'full_name' => 'Ranjitsinh Patel', 'aadhar_card_no' => '999988887777']);
        $employee->addresses()->create(['type' => 'present', 'address_line_1' => 'Plot 4, GIDC', 'district' => 'Bharuch', 'state' => 'Gujarat']);
        $employee->salaryElements()->create(['element' => 'basic', 'daily' => 534.5, 'monthly' => 13897, 'yearly' => 166764]);
        Employee::factory()->create(['company_id' => $this->asian->id, 'first_name' => 'Nagendra', 'employee_code' => 'SS1883']);
    }

    /** @return array<string, list<list<mixed>>> sheet name => rows */
    private function sheets(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);
        $reader = new Reader;
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        return $sheets;
    }

    public function test_admins_download_every_detail_with_numbers_in_full_a_sheet_per_company(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('employees.index'))->assertSee('Full data (Excel)')->assertSee('Export full data (Excel)');
        $response = $this->get(route('employees.export-full'))->assertOk();
        $sheets = $this->sheets($response->streamedContent());

        $this->assertSame(['Asian Paints - WWSS', 'Rallis C44 Direct'], array_keys($sheets));
        $row = array_combine($sheets['Rallis C44 Direct'][0], $sheets['Rallis C44 Direct'][1]);
        $this->assertSame('123456789012', $row['Aadhar no']);
        $this->assertSame('ABCDE1234F', $row['PAN no']);
        $this->assertSame('50100508853226', $row['Account number']);
        $this->assertSame('101343874947', $row['UAN']);
        $this->assertSame('Ranjitsinh Patel', $row['Father name']);
        $this->assertSame('999988887777', $row['Father Aadhar no']);
        $this->assertSame('Plot 4, GIDC, Bharuch, Gujarat', $row['Present address']);
        $this->assertEquals(534.5, $row['BASIC per day']);
        $this->assertSame('Daily', $row['Pay frequency']);
        $this->assertSame('Nagendra', $sheets['Asian Paints - WWSS'][1][4]);
    }

    public function test_the_company_filter_gives_that_company_only(): void
    {
        $this->actingAs(User::factory()->create());

        $response = $this->get(route('employees.export-full', ['company_id' => $this->asian->id]))->assertOk();

        $this->assertStringContainsString('employees-full-data-asian-paints-wwss-', $response->headers->get('Content-Disposition'));
        $this->assertSame(['Asian Paints - WWSS'], array_keys($this->sheets($response->streamedContent())));
    }

    public function test_the_category_is_next_to_the_designation_in_the_export_the_list_and_the_details(): void
    {
        $this->actingAs(User::factory()->create());
        $fitter = \App\Models\Position::factory()->for($this->rallis)->create(['name' => 'Fitter']);
        $helper = \App\Models\Position::factory()->for($this->rallis)->create(['name' => 'Helper', 'skill_category' => 'USK']);
        $dharmesh = Employee::where('employee_code', 'R001')->first();
        $dharmesh->update(['position_id' => $fitter->id, 'skill_category' => 'SSK']);
        $other = Employee::factory()->create(['company_id' => $this->rallis->id, 'first_name' => 'Mohan', 'employee_code' => 'R002', 'position_id' => $helper->id]);

        // Full data: "Category (SK/SSK/USK)" right after Designation, the rows in words; none of their own: their designation's.
        $sheet = $this->sheets($this->get(route('employees.export-full', ['company_id' => $this->rallis->id]))->assertOk()->streamedContent())['Rallis C44 Direct'];
        $at = array_search('Designation', $sheet[0], true);
        $this->assertSame('Category (SK/SSK/USK)', $sheet[0][$at + 1]);
        $this->assertSame(['Fitter', 'Semi-Skilled'], array_slice(array_values(array_filter(array_slice($sheet, 1), fn ($r) => in_array('R001', $r, true)))[0], $at, 2));
        $this->assertSame(['Helper', 'Unskilled'], array_slice(array_values(array_filter(array_slice($sheet, 1), fn ($r) => in_array('R002', $r, true)))[0], $at, 2));

        // The list (a column next to Designation) and the employee's details.
        $this->get(route('employees.index', ['company_id' => $this->rallis->id]))->assertOk()
            ->assertSeeInOrder(['Designation', 'Category (SK/SSK/USK)'])->assertSeeInOrder(['Fitter', 'Semi-Skilled']);
        $this->get(route('employees.show', $dharmesh))->assertOk()->assertSeeInOrder(['Designation', 'Fitter', 'Category', 'Semi-Skilled']);
        $this->get(route('employees.edit', $dharmesh))->assertOk()->assertSee('name="skill_category"', false)->assertSee('Semi-Skilled');

        // The import reads it as typed.
        $this->assertSame(['SK', 'SSK', 'USK', 'USK', null, null], array_map([\App\Support\EmployeeImport::class, 'skillCategory'], ['Skilled', 'Semi Skilled', 'USK', 'un-skilled', '', 'Manager']));
    }

    public function test_users_cannot_download_full_data(): void
    {
        $this->actingAs(User::factory()->user([$this->rallis])->create());

        $this->get(route('employees.index'))->assertOk()->assertDontSee('Full data (Excel)');
        $this->get(route('employees.export-full'))->assertForbidden();
    }
}
