<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $mine;

    private Company $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mine = Company::factory()->create(['establishment_name' => 'Mine Ltd']);
        $this->theirs = Company::factory()->create(['establishment_name' => 'Theirs Ltd']);
    }

    private function actAsUser(): User
    {
        $user = User::factory()->user([$this->mine])->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_a_user_sees_and_opens_only_their_companies_records(): void
    {
        $own = Employee::factory()->create(['company_id' => $this->mine->id, 'first_name' => 'Asha']);
        $other = Employee::factory()->create(['company_id' => $this->theirs->id, 'first_name' => 'Zubin']);
        $this->actAsUser();

        $this->get(route('company.index'))->assertOk()->assertSee('Mine Ltd')->assertDontSee('Theirs Ltd');
        $this->get(route('employees.index'))->assertOk()->assertSee('Asha')->assertDontSee('Zubin');
        $this->get(route('employees.show', $own))->assertOk();
        $this->get(route('employees.show', $other))->assertNotFound();
    }

    public function test_a_user_cannot_write_to_another_companys_records(): void
    {
        $other = Employee::factory()->create(['company_id' => $this->theirs->id]);
        $this->actAsUser();

        $this->post(route('employees.store'), ['company_id' => $this->theirs->id])->assertSessionHasErrors('company_id');
        $this->post(route('employees.bulk'), ['ids' => [$other->uuid], 'action' => 'deactivate']);
        $this->assertSame($other->status, $other->fresh()->status);

        // Even a direct model write is refused.
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        Employee::withoutGlobalScopes()->find($other->id)->update(['first_name' => 'Changed']);
    }

    public function test_users_cannot_delete_and_do_not_see_delete_buttons(): void
    {
        $employee = Employee::factory()->create(['company_id' => $this->mine->id]);
        $this->actAsUser();

        $this->get(route('employees.index'))->assertOk()->assertDontSee('Delete :count selected employee', false);
        $this->delete(route('employees.destroy', $employee))->assertRedirect()->assertSessionHas('error', 'Only admins can delete. Ask an admin if something needs removing.');
        $this->post(route('employees.bulk'), ['ids' => [$employee->uuid], 'action' => 'delete'])->assertSessionHas('error');
        $this->assertNotSoftDeleted($employee);
    }

    public function test_users_can_delete_salary_adjustments_of_their_companies(): void
    {
        $adjust = fn (Company $c) => \App\Models\SalaryAdjustment::create(['company_id' => $c->id, 'title' => 'Other Deduction', 'amount' => 125, 'salary_month' => '2026-10-01', 'type' => 'deduction',
            'employee_id' => Employee::factory()->create(['company_id' => $c->id])->id]);
        $own = $adjust($this->mine);
        $other = $adjust($this->theirs);
        $this->actAsUser();

        $this->get(route('payroll.adjustments'))->assertOk()->assertSee(route('payroll.adjustments.destroy', $own), false);
        $this->delete(route('payroll.adjustments.destroy', $own))->assertRedirect()->assertSessionHas('status', 'Salary adjustment deleted.');
        $this->assertSoftDeleted($own);
        $this->delete(route('payroll.adjustments.destroy', $other))->assertNotFound();
        $this->assertNotSoftDeleted($other);
    }
    public function test_users_cannot_open_admin_only_pages_and_do_not_see_their_tabs(): void
    {
        $this->actAsUser();

        $this->get(route('company.user-access'))->assertForbidden();
        $this->get(route('firm.index'))->assertForbidden();
        $this->post(route('company.store'), ['establishment_name' => 'New'])->assertForbidden();
        $this->get(route('company.index'))->assertDontSee('User access')->assertDontSee('ID Card Formats')->assertDontSee('Add company');
    }

    public function test_finance_is_admin_only_and_hidden_from_users_sidebar(): void
    {
        $this->actAsUser();

        $this->get(route('finance.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertSee('Payroll')->assertDontSee('Finance');
    }

    public function test_admins_see_and_open_finance(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('dashboard'))->assertSeeInOrder(['Payroll', 'Finance', 'Invoice', 'Bank Transfer', 'Reports']);
        $this->get(route('finance.index'))->assertOk()->assertSee('New invoice');
    }

    public function test_inactive_accounts_cannot_sign_in_and_are_signed_out(): void
    {
        $user = User::factory()->create(['email' => 'off@example.com']);
        $user->forceFill(['is_active' => false])->save();

        $this->post('/login', ['email' => 'off@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account has been deactivated. Ask an admin.']);
        $this->assertGuest();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sign_in_records_the_last_login(): void
    {
        $user = User::factory()->create(['email' => 'on@example.com']);

        $this->post('/login', ['email' => 'on@example.com', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_admin_adds_a_user_with_companies(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('company.user-access'))->assertOk()->assertSeeInOrder(['Admin seats in use', '1 / 2', '1 left']);

        $this->post(route('company.user-access.store'), [
            'name' => 'Priya', 'email' => 'priya@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'role' => 'user', 'is_active' => '1', 'companies' => [$this->mine->id],
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'priya@example.com')->first();
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertEquals([$this->mine->id], $user->companies->modelKeys());
    }

    public function test_a_user_needs_at_least_one_company(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('company.user-access.store'), [
            'name' => 'Priya', 'email' => 'priya@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'role' => 'user', 'is_active' => '1',
        ])->assertSessionHasErrors('companies');
    }

    public function test_a_user_can_have_no_company(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('company.user-access'))->assertOk()->assertSee('No company');

        // "No company" wins over any company ticked with it.
        $this->post(route('company.user-access.store'), [
            'name' => 'Office', 'email' => 'office@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'role' => 'user', 'is_active' => '1', 'no_company' => '1', 'companies' => [$this->mine->id],
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'office@example.com')->first();
        $this->assertSame([], $user->companies->modelKeys());
        $this->actingAs($user);
        $this->assertSame([], \App\Support\CompanyAccess::restrictedTo(), 'a login with no company sees no company');
    }

    public function test_seat_caps_are_enforced_for_active_accounts(): void
    {
        $admin = User::factory()->create();
        User::factory()->create();
        User::factory()->user([$this->mine])->count(10)->create();
        $this->actingAs($admin);

        $add = fn (string $role, bool $active) => $this->post(route('company.user-access.store'), [
            'name' => 'Extra', 'email' => "extra-{$role}-".(int) $active.'@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'role' => $role, 'is_active' => $active ? '1' : '0', 'companies' => [$this->mine->id],
        ]);

        $add('admin', true)->assertSessionHasErrors(['role' => 'All 2 admin seats are taken. Deactivate a login first.']);
        // An inactive account takes no seat.
        $add('admin', false)->assertSessionHasNoErrors();
        // Users have no limit for now (config access.seats.user = null).
        $add('user', true)->assertSessionHasNoErrors();
        $this->get(route('company.user-access'))->assertOk()->assertSee('No limit');
    }

    public function test_editing_a_login_keeps_the_password_boxes_off_until_asked(): void
    {
        $this->actingAs(User::factory()->create());
        $user = User::factory()->user([$this->mine])->create(['name' => 'Kumkum']);

        $this->get(route('company.user-access'))->assertOk()
            ->assertSee('Change password')
            ->assertSee('id="edit-user-'.$user->id.'-password" name="password" type="password"', false)
            ->assertSee('x-bind:disabled="! changing', false);

        $this->put(route('company.user-access.update', $user), [
            'name' => 'Kumkum Shah', 'email' => $user->email, 'role' => 'user', 'is_active' => '1', 'companies' => [$this->mine->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame('Kumkum Shah', $user->fresh()->name);
    }

    public function test_an_admin_cannot_demote_or_deactivate_themselves(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin);

        $this->put(route('company.user-access.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'user', 'is_active' => '1', 'companies' => [$this->mine->id],
        ])->assertSessionHasErrors('role');
        $this->put(route('company.user-access.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'admin', 'is_active' => '0',
        ])->assertSessionHasErrors('role');

        $this->assertTrue($admin->fresh()->isAdmin());
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_reassigning_companies_changes_what_a_user_sees(): void
    {
        $user = User::factory()->user([$this->mine])->create();
        $this->actingAs(User::factory()->create());

        $this->put(route('company.user-access.update', $user), [
            'name' => $user->name, 'email' => $user->email, 'role' => 'user', 'is_active' => '1', 'companies' => [$this->theirs->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user->fresh());
        \App\Support\CompanyAccess::forget();
        $this->get(route('company.index'))->assertSee('Theirs Ltd')->assertDontSee('Mine Ltd');
    }
}
