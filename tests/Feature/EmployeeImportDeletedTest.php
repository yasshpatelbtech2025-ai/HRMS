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
 * An import with the EMP code of a deleted employee says who it is and where to restore them,
 * not "already used for someone else" (the code is still theirs until removed for good).
 */
class EmployeeImportDeletedTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_employees_code_is_explained(): void
    {
        $this->actingAs($user = User::factory()->create());
        $company = Company::factory()->create();
        $gone = Employee::factory()->create(['company_id' => $company->id, 'employee_code' => 'R020001', 'first_name' => 'Angad', 'last_name' => 'Yadav']);
        $gone->delete();
        Employee::factory()->create(['company_id' => $company->id, 'employee_code' => 'R020002']);

        $run = EmployeeImportRun::create(['company_id' => $company->id, 'user_id' => $user->id, 'original_name' => 'x.xlsx', 'path' => 'imports/x.xlsx']);
        $invalid = (fn (array $rows) => $this->invalidRows($rows))->call(new ImportEmployees($run), [
            2 => ['company_id' => $company->id, 'employee_code' => 'R020001', 'first_name' => 'Angad'],
            3 => ['company_id' => $company->id, 'employee_code' => 'R020002', 'first_name' => 'Ravi'],
        ]);

        $this->assertStringContainsString('EMP code R020001 belongs to Angad Yadav, who was deleted on', $invalid[0]);
        $this->assertStringContainsString('Recently deleted', $invalid[0]);
        $this->assertStringNotContainsString('already used for someone else', $invalid[0]);
        $this->assertStringContainsString('already used for someone else', $invalid[1]);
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

