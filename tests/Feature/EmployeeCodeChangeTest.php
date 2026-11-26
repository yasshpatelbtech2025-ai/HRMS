<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeCodeChange;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Employee code changes: an admin asks, the director approves, then the code changes. */
class EmployeeCodeChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admins_change_waits_for_the_director_then_applies(): void
    {
        [$micron, $gopin] = Company::factory()->count(2)->create();
        $micron->update(['establishment_name' => 'Micron - WWSS']);
        Employee::factory()->create(['company_id' => $micron->id, 'employee_code' => 'SS1827', 'first_name' => 'Nikunj', 'last_name' => 'Prajapati']);
        $ram = Employee::factory()->create(['company_id' => $gopin->id, 'employee_code' => 'SS1827', 'first_name' => 'Ramlakhan', 'last_name' => 'Singh']);
        $admin = User::factory()->create(['role' => 'admin']);
        $director = User::factory()->create(['role' => 'director']);

        $this->actingAs($admin)->get(route('employees.show', $ram))->assertOk()->assertSee('Change code');

        $this->actingAs($admin)->post(route('employees.code-changes.store', $ram), ['new_code' => 'SS 1999'])->assertSessionHasErrors(['new_code']);
        $this->assertSame(0, EmployeeCodeChange::count());
        $this->actingAs($director)->get(route('employees.show', $ram))->assertSee('As the director, your change applies at once.');
    }

    public function test_the_flow(): void
    {
        [$micron, $gopin] = Company::factory()->count(2)->create();
        $micron->update(['establishment_name' => 'Micron - WWSS']);
        $nikunj = Employee::factory()->create(['company_id' => $micron->id, 'employee_code' => 'SS1827', 'first_name' => 'Nikunj', 'last_name' => 'Prajapati']);
        $ram = Employee::factory()->create(['company_id' => $gopin->id, 'employee_code' => 'SS1827', 'first_name' => 'Ramlakhan', 'last_name' => 'Singh']);
        $admin = User::factory()->create(['role' => 'admin']);
        $director = User::factory()->create(['role' => 'director']);

        $this->actingAs($admin)->post(route('employees.code-changes.store', $ram), ['new_code' => 'ss1827 '])
            ->assertSessionHasErrors(['new_code' => "That is already Ramlakhan Singh's code."]);
        $this->actingAs($admin)->post(route('employees.code-changes.store', Employee::factory()->create(['company_id' => $gopin->id, 'employee_code' => '0001'])), ['new_code' => 'SS1827'])
            ->assertSessionHasErrors(['new_code']);
        $this->actingAs($admin)->post(route('employees.code-changes.store', $nikunj), ['new_code' => '0001'])
            ->assertSessionHasErrors(['new_code' => 'EMP code 0001 is already used for '.Employee::where('employee_code', '0001')->sole()->full_name.' at '.$gopin->establishment_name.'.']);

        $this->actingAs($admin)->post(route('employees.code-changes.store', $ram), ['new_code' => 'SS1999', 'reason' => 'Duplicate of Micron'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Code change SS1827 → SS1999 sent to the director for approval.');
        $this->assertSame('SS1827', $ram->fresh()->employee_code);
        $change = EmployeeCodeChange::sole();

        // Another request for the same code waits its turn; the admin can't approve.
        $this->actingAs($admin)->post(route('employees.code-changes.store', $nikunj), ['new_code' => 'SS1999'])
            ->assertSessionHasErrors(['new_code' => 'SS1999 is already asked for Ramlakhan Singh, waiting for approval.']);
        $this->actingAs($admin)->put(route('employees.code-changes.approve', $change))->assertForbidden();
        $this->actingAs($admin)->get(route('employees.show', $ram))->assertSee('Code change to SS1999 awaiting approval');
        $this->actingAs($admin)->get(route('employees.index'))->assertSee('Code changes (1 waiting)');

        $this->actingAs($director)->get(route('employees.code-changes'))->assertOk()
            ->assertSeeInOrder(['Ramlakhan Singh', 'SS1827', 'SS1999', 'Duplicate of Micron', 'Approve', 'Reject']);
        $this->actingAs($director)->put(route('employees.code-changes.approve', $change))->assertSessionHas('status', 'Approved: Ramlakhan Singh is now SS1999.');
        $this->assertSame('SS1999', $ram->fresh()->employee_code);
        $this->assertSame(['approved', $director->id], [$change->fresh()->status, $change->fresh()->decided_by]);

        // Rejected: the code stays.
        $this->actingAs($admin)->post(route('employees.code-changes.store', $nikunj), ['new_code' => 'SS2000']);
        $this->actingAs($director)->put(route('employees.code-changes.reject', EmployeeCodeChange::where('new_code', 'SS2000')->sole()));
        $this->assertSame('SS1827', $nikunj->fresh()->employee_code);

        // The director's own change applies at once.
        $this->actingAs($director)->post(route('employees.code-changes.store', $nikunj), ['new_code' => 'SS2001'])
            ->assertSessionHas('status', 'Employee code changed from SS1827 to SS2001.');
        $this->assertSame('SS2001', $nikunj->fresh()->employee_code);
    }

    public function test_a_user_cannot_ask(): void
    {
        $company = Company::factory()->create();
        $e = Employee::factory()->create(['company_id' => $company->id]);
        $this->actingAs(User::factory()->user([$company])->create());

        $this->post(route('employees.code-changes.store', $e), ['new_code' => 'X1'])->assertForbidden();
        $this->get(route('employees.code-changes'))->assertForbidden();
        $this->get(route('employees.show', $e))->assertOk()->assertDontSee('Change code');
    }
}
