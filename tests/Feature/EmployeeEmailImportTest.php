<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Support\SheetImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

class EmployeeEmailImportTest extends TestCase
{
    use RefreshDatabase;

    private function sheet(array $head, array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'mail').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($head));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'employees-without-email.xlsx', null, null, true);
    }

    public function test_emails_from_the_list_of_employees_without_an_email_are_saved(): void
    {
        $this->actingAs(User::factory()->create());
        $pi = Company::factory()->create(['establishment_name' => 'PI Industry']);
        $lubi = Company::factory()->create(['establishment_name' => 'Lubi Pumps']);
        $gopal = Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => '0001', 'separation_date' => null, 'first_name' => 'Gopal', 'email' => null]);
        $ramesh = Employee::factory()->create(['company_id' => $lubi->id, 'employee_code' => '0001', 'separation_date' => null, 'first_name' => 'Ramesh', 'email' => null]);
        $has = Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => '0002', 'separation_date' => null, 'email' => 'old@example.com']);
        $blank = Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => '0003', 'separation_date' => null, 'email' => null]);
        Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => '0004', 'separation_date' => null, 'email' => 'taken@example.com']);
        $wants = Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => '0005', 'separation_date' => null, 'email' => null]);

        $file = $this->sheet(['Sr No', 'Company', 'EMP Code', 'Employee Name', 'Mobile', 'Date of Joining', 'Date of Leaving', 'Email'], [
            [1, 'PI Industry', '0001', 'Gopal', '', '', '', 'gopal@example.com'],
            [2, 'lubi pumps', '0001', 'Ramesh', '', '', '', ' ramesh@example.com '],
            [3, 'PI Industry', '0002', 'Has one', '', '', '', 'new@example.com'],
            [4, 'PI Industry', '0003', 'Not yet', '', '', '', ''],
            [5, 'PI Industry', '0005', 'Wants taken', '', '', '', 'taken@example.com'],
            [6, 'PI Industry', '0099', 'Nobody', '', '', '', 'x@example.com'],
            [7, 'PI Industry', '0003', 'Bad', '', '', '', 'not-an-email'],
        ]);

        $this->get(route('employees.index'))->assertOk()->assertSee('Upload emails');
        $this->from(route('employees.index'))->post(route('employees.emails.import'), ['file' => $file])
            ->assertRedirect(route('employees.index'))
            ->assertSessionHas('status', '2 emails saved. 1 row has no email yet.');

        $this->assertSame('gopal@example.com', $gopal->fresh()->email);
        $this->assertSame('ramesh@example.com', $ramesh->fresh()->email);
        $this->assertSame('old@example.com', $has->fresh()->email);
        $this->assertNull($blank->fresh()->email);
        $this->assertNull($wants->fresh()->email);

        $this->followRedirects($this->from(route('employees.index'))->post(route('employees.emails.import'), ['file' => $file]))
            ->assertSee('4 emails from the upload were not saved')
            ->assertSee('already has the email old@example.com')
            ->assertSee('taken@example.com is already the email of 0004')
            ->assertSee('Row 7 (0099 Nobody): no such employee.')
            ->assertSee('not-an-email is not an email address.');
    }

    public function test_the_missing_details_download_works_too_and_a_shared_code_needs_the_company(): void
    {
        $this->actingAs(User::factory()->create());
        $pi = Company::factory()->create();
        $lubi = Company::factory()->create();
        $only = Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => 'A7', 'separation_date' => null, 'email' => null]);
        Employee::factory()->create(['company_id' => $pi->id, 'employee_code' => 'S1', 'separation_date' => null, 'email' => null]);
        Employee::factory()->create(['company_id' => $lubi->id, 'employee_code' => 'S1', 'separation_date' => null, 'email' => null]);

        $this->post(route('employees.emails.import'), ['file' => $this->sheet(['Employee id', 'Name', 'Mobile no', 'Email', 'Joining date', 'Missing'], [
            ['A7', 'Only', '', 'only@example.com', '', 'Email'],
            ['S1', 'Shared', '', 's1@example.com', '', 'Email'],
        ])])->assertSessionHas('status', '1 email saved.')
            ->assertSessionHas('emailUploadProblems', fn ($p) => str_contains($p[0], 'more than one company'));
        $this->assertSame('only@example.com', $only->fresh()->email);

        $this->post(route('employees.emails.import'), ['file' => $this->sheet(['Name', 'Phone'], [['x', 'y']])])
            ->assertSessionHas('error');
    }
}
