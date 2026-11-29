<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\PageAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $director;

    private User $admin;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->create();
        $this->director = User::factory()->create();
        $this->director->forceFill(['role' => 'director'])->save();
        $this->user = User::factory()->user([$this->company])->create(['name' => 'Jyoti']);
    }

    public function test_only_the_director_manages_user_access_once_there_is_one(): void
    {
        $this->actingAs($this->admin)->get(route('company.user-access'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('company.user-access.pages', $this->user))->assertForbidden();
        $this->actingAs($this->director)->get(route('company.user-access'))->assertOk()->assertSee('Page access');

        // Without a director, an admin can open it to make one.
        $this->director->forceFill(['role' => 'admin'])->save();
        $this->actingAs($this->admin)->get(route('company.user-access'))->assertOk();
        $this->assertTrue($this->admin->fresh()->isAdmin() && ! $this->admin->fresh()->isDirector());
    }

    public function test_two_directors_and_the_director_keeps_their_role(): void
    {
        User::factory()->create()->forceFill(['role' => 'director'])->save();
        $this->actingAs($this->director);
        $this->post(route('company.user-access.store'), [
            'name' => 'Second', 'email' => 'second@example.com', 'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
            'role' => 'director', 'is_active' => '1',
        ])->assertSessionHasErrors(['role' => 'All 2 director seats are taken. Deactivate a login first.']);

        $this->put(route('company.user-access.update', $this->director), [
            'name' => $this->director->name, 'email' => $this->director->email, 'role' => 'admin', 'is_active' => '1',
        ])->assertSessionHasErrors('role');
        $this->assertTrue($this->director->fresh()->isDirector());
    }

    public function test_the_director_sets_no_access_read_only_and_read_write_per_tab(): void
    {
        $this->actingAs($this->director)->get(route('company.user-access.pages', $this->user))->assertOk()
            ->assertSeeInOrder(['Page access: Jyoti', 'All pages', 'Firm', 'Whole section', 'Firm details', 'Payroll', 'Whole section', 'Loan'])->assertDontSee('levels[firm.office-attendance]', false);

        $levels = collect(PageAccess::tabs())->flatMap(fn ($t) => $t)->map(fn ($l, $tab) => PageAccess::default($tab))->all();
        $levels['payroll.loans'] = 'read';
        $levels['employees.departments'] = 'none';
        $levels['firm.index'] = 'read';
        $this->put(route('company.user-access.pages.update', $this->user), ['levels' => $levels])->assertRedirect(route('company.user-access'));
        // Only what differs from the defaults is kept.
        $this->assertEquals(['employees.departments' => 'none', 'payroll.loans' => 'read', 'firm.index' => 'read'], $this->user->fresh()->permissions);

        $this->actingAs($this->user->fresh());
        // Read only: the page opens, saving is refused.
        $this->get(route('payroll.loans'))->assertOk()->assertSee('Read only: you can look and print here');
        $this->from(route('payroll.loans'))->post(route('payroll.loans.store'), [])->assertRedirect(route('payroll.loans'))
            ->assertSessionHas('error', 'You can only view this page, not change it. Ask the director for write access.');
        // No access: refused and off the menu.
        $this->get(route('employees.departments'))->assertForbidden();
        $this->post(route('employees.departments.store'), [])->assertForbidden();
        $this->get(route('employees.index'))->assertOk()->assertDontSee(route('employees.departments'));
        // Firm: the details (read); office attendance is the director's alone.
        $this->get(route('firm.index'))->assertOk();
        $this->get(route('firm.office-attendance'))->assertForbidden();
        // Everything else keeps its default.
        $this->get(route('payroll.revisions'))->assertOk()->assertDontSee('Read only: you can look');
    }

    public function test_users_get_no_firm_invoice_or_bank_file_by_default(): void
    {
        $this->actingAs($this->user);
        $this->get(route('firm.index'))->assertForbidden();
        $this->get(route('firm.office-attendance'))->assertForbidden();
        $this->get(route('finance.index'))->assertForbidden();
        $this->get(route('finance.bank'))->assertForbidden();
        $this->get(route('company.user-access'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('firm.index'));

        $this->actingAs($this->admin)->get(route('firm.index'))->assertOk();
        $this->actingAs($this->director)->get(route('firm.office-attendance'))->assertOk();
        $this->actingAs($this->admin)->get(route('firm.office-attendance'))->assertForbidden();
    }

    public function test_the_director_sets_an_admins_page_access_too(): void
    {
        $employee = \App\Models\Employee::factory()->create(['company_id' => $this->company->id]);

        // Until the director limits them, an admin has every tab.
        $this->actingAs($this->director)->get(route('company.user-access'))->assertOk()->assertSee(route('company.user-access.pages', $this->admin));
        $this->get(route('company.user-access.pages', $this->admin))->assertOk()->assertSee('as an admin they have every page until you limit them here');
        $levels = collect(PageAccess::tabs())->flatMap(fn ($t) => $t)->map(fn ($l, $tab) => PageAccess::levelOnTab($this->admin, $tab))->all();
        $this->assertSame([], array_filter($levels, fn ($level) => $level !== PageAccess::WRITE));

        $levels['payroll.index'] = 'none';
        $levels['employees.index'] = 'read';
        $this->put(route('company.user-access.pages.update', $this->admin), ['levels' => $levels])->assertRedirect(route('company.user-access'));
        // Only what differs from an admin's defaults is kept.
        $this->assertEquals(['payroll.index' => 'none', 'employees.index' => 'read'], $this->admin->fresh()->permissions);

        $this->actingAs($this->admin->fresh());
        // No access: refused and off the menu.
        $this->get(route('payroll.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('href="'.route('payroll.index').'"', false);
        // Read only: the page opens without its Delete buttons; deleting and saving are refused.
        $this->get(route('employees.index'))->assertOk()->assertSee('Read only: you can look and print here')
            ->assertSee($employee->employee_code)->assertDontSee('Delete employee');
        $this->from(route('employees.index'))->delete(route('employees.destroy', $employee))
            ->assertSessionHas('error', 'You can only view this page, not change it. Ask the director for write access.');
        $this->assertNotSoftDeleted($employee);
        // The rest as before: every company, every other tab.
        $this->get(route('attendance.index'))->assertOk();
        $this->get(route('firm.index'))->assertOk()->assertDontSee('Read only: you can look');
        $this->get(route('firm.office-attendance'))->assertForbidden();

        // The director keeps every page, and the Delete buttons.
        $this->actingAs($this->director)->get(route('dashboard'))->assertSee('href="'.route('payroll.index').'"', false);
        $this->get(route('employees.index'))->assertSee('Delete employee');
    }

    public function test_only_the_director_sets_an_admins_page_access(): void
    {
        // With no director, an admin manages access (to make one) and users' page access, but not an admin's.
        $this->director->forceFill(['role' => 'admin'])->save();
        $other = User::factory()->create();
        $this->actingAs($this->admin)->get(route('company.user-access.pages', $this->user))->assertOk();
        $this->get(route('company.user-access'))->assertOk()->assertDontSee(route('company.user-access.pages', $other));
        $this->get(route('company.user-access.pages', $other))->assertNotFound();
        $this->get(route('company.user-access.pages', $this->admin))->assertNotFound();
        $this->put(route('company.user-access.pages.update', $other), ['levels' => ['payroll.index' => 'none']])->assertNotFound();
        $this->assertNull($other->fresh()->permissions);
    }

    public function test_a_new_role_starts_from_its_own_page_access(): void
    {
        $this->user->forceFill(['permissions' => ['payroll.loans' => 'read']])->save();
        $this->actingAs($this->director)->put(route('company.user-access.update', $this->user), [
            'name' => $this->user->name, 'email' => $this->user->email, 'role' => 'admin', 'is_active' => '1',
        ])->assertSessionHas('status', 'Access updated for Jyoti. Their page access is back to the new role\'s defaults; set it again under Page access if needed.');
        $this->assertNull($this->user->fresh()->permissions);
        $this->assertSame(PageAccess::WRITE, PageAccess::levelOnTab($this->user->fresh(), 'payroll.loans'));
    }

    public function test_the_old_firm_address_moves_to_the_firm_section(): void
    {
        $this->actingAs($this->admin)->get('/company/firm')->assertRedirect('/firm');
    }
    public function test_only_the_director_deletes_a_login(): void
    {
        \App\Models\OfficeAttendance::create(['user_id' => $this->user->id, 'date' => '2026-11-16', 'signed_in_at' => now(), 'last_seen_at' => now()]);
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $this->user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($this->admin)->delete(route('company.user-access.destroy', $this->user))->assertForbidden();
        $this->actingAs($this->director)->get(route('company.user-access'))
            ->assertSee('Delete the login for Jyoti', false)->assertDontSee('Delete the login for '.$this->director->name, false);
        $this->actingAs($this->admin)->get(route('company.user-access'))->assertForbidden();

        $this->actingAs($this->director)->delete(route('company.user-access.destroy', $this->director))->assertSessionHas('error');
        $this->assertNotNull($this->director->fresh());

        $this->delete(route('company.user-access.destroy', $this->user))->assertSessionHas('status', 'Login for Jyoti deleted.');
        $this->assertNull(User::find($this->user->id));
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $this->user->id)->count());
        $this->assertSame(0, \App\Models\OfficeAttendance::count());
        $this->assertDatabaseHas('activity_log', ['event' => 'user-deleted']);
    }
}