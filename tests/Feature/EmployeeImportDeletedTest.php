<?php

namespace Tests\Feature;

use App\Jobs\ImportEmployees;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeImportRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An import with the EMP code of a deleted employee brings that person back (same Aadhaar or name),
 * or passes the code on to the new person; a code another client's employee has is refused.
 */
class EmployeeImportDeletedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_employees_code_comes_back_with_them_or_passes_to_someone_new(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create(['establishment_name' => 'Gopin Semicon - WWSS']);
        // Deleted to be uploaded again: the same Aadhaar, with an October payslip that stays theirs.
        $vivek = Employee::factory()->create(['company_id' => $company->id, 'employee_code' => 'SS1821', 'first_name' => 'Vivekkumar', 'last_name' => 'Patel', 'aadhar_card_no' => '490019687210']);
        $vivek->delete();
        // Deleted, and the code is now someone else's.
        $muklesh = Employee::factory()->create(['company_id' => $company->id, 'employee_code' => 'SS1820', 'first_name' => 'Muklesh', 'last_name' => 'Prajapati', 'aadhar_card_no' => '490019685777']);
        $muklesh->delete();

        $headings = ['EMP Code', 'DOJ', 'Name', 'Guardian Name', 'Gender', 'DOB', 'Aadhar No.', 'Permanent Address', 'Designation', 'Parsonal Contact Number', 'PAN', 'UAN', 'ESIC', 'Bank Name', 'Account', 'IFSC'];
        $row = fn (string $code, string $name, string $aadhaar) => implode(',', [$code, '2026-08-01', $name, 'ASHOKBHAI', 'M', '15/06/1995', $aadhaar, 'BHARUCH', 'Helper', '93276959'.substr($aadhaar, -2), 'DHGPM'.substr($aadhaar, -4).'G', '1003050'.substr($aadhaar, -5), '35195'.substr($aadhaar, -5), 'ICICI', '1380015'.substr($aadhaar, -5), 'ICIC0001380']);
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('Gopin master.csv', implode("\n", [implode(',', $headings),
            $row('SS1821', 'Vivekkumar Ashokbhai Patel', '490019687210'), $row('SS1820', 'Rakesh Vasava', '490019681111')]));
        $this->post(route('employees.import'), ['company_id' => $company->id, 'file' => $file]);

        $run = EmployeeImportRun::latest('id')->first();
        $this->assertSame(['status' => 'done', 'imported' => 2], $run->only('status', 'imported'), json_encode($run->errors));
        $notes = implode("\n", $run->errors);
        $this->assertStringContainsString('Vivekkumar Patel (SS1821), deleted on', $notes);
        $this->assertStringContainsString('EMP code SS1820 was Muklesh Prajapati\'s', $notes);

        // The same record back, with the file's details.
        $this->assertFalse($vivek->fresh()->trashed());
        $this->assertSame(['SS1821', 'Ashokbhai'], [$vivek->fresh()->employee_code, $vivek->fresh()->middle_name]);
        $this->assertSame(1, Employee::where('employee_code', 'SS1821')->count());
        // A new employee with the code; the deleted one keeps another in Recently deleted.
        $this->assertSame('Rakesh', Employee::where('employee_code', 'SS1820')->sole()->first_name);
        $this->assertTrue($muklesh->fresh()->trashed());
        $this->assertSame("SS1820-del{$muklesh->id}", $muklesh->fresh()->employee_code);
    }

    public function test_a_code_another_clients_employee_has_is_refused_unless_same_person_or_transferred(): void
    {
        $this->actingAs($user = User::factory()->create());
        [$micron, $gopin, $pepsi] = Company::factory()->count(3)->create();
        $micron->update(['establishment_name' => 'Micron - WWSS']);
        Employee::factory()->create(['company_id' => $micron->id, 'employee_code' => 'SS1827', 'first_name' => 'Nikunj', 'last_name' => 'Prajapati', 'aadhar_card_no' => '1111 2222 3333']);
        Employee::factory()->create(['company_id' => $pepsi->id, 'employee_code' => 'SS1900', 'aadhar_card_no' => '444455556666']);
        Employee::factory()->create(['company_id' => $pepsi->id, 'employee_code' => 'SS1950', 'transferred_to_id' => 1]);

        $run = EmployeeImportRun::create(['company_id' => $gopin->id, 'user_id' => $user->id, 'original_name' => 'x.xlsx', 'path' => 'imports/x.xlsx']);
        $invalid = implode("\n", (fn (array $rows) => $this->invalidRows($rows))->call(new ImportEmployees($run), [
            2 => ['company_id' => $gopin->id, 'employee_code' => 'ss1827 ', 'first_name' => 'Ramlakhan', 'aadhar_card_no' => '999988887777'],
            3 => ['company_id' => $gopin->id, 'employee_code' => 'SS1900', 'first_name' => 'Same', 'aadhar_card_no' => '4444 5555 6666'],
            4 => ['company_id' => $gopin->id, 'employee_code' => 'SS1950', 'first_name' => 'Moved'],
        ]));

        $this->assertStringContainsString('EMP code SS1827 is already used for Nikunj Prajapati at Micron - WWSS.', $invalid);
        $this->assertStringNotContainsString('SS1900 is already', $invalid);
        $this->assertStringNotContainsString('SS1950 is already', $invalid);
    }
}

