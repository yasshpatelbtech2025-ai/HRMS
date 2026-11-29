<?php

namespace Tests\Feature;

use App\Models\BankDetailChange;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Employee;
use App\Models\JoiningForm;
use App\Models\JoiningLink;
use App\Models\User;
use App\Support\PageAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The security audit of 29-Nov-2026, kept as tests: every signed-in page is guarded by a tab or is on a short reviewed
 * list; every record a URL names is limited to the user's companies or reviewed; and each fixed weakness stays fixed.
 */
class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    /** Signed-in pages open to every login whatever its tabs: each one reviewed (its own checks are in its controller). */
    private const OPEN_TO_EVERY_LOGIN = [
        'dashboard', 'search', 'context.companies', 'context.company', 'firm-image', 'site.logout', 'logout',
        'profile.edit', 'profile.update', 'password.update', 'password.confirm',
        'verification.notice', 'verification.verify', 'verification.send',
        'two-factor.setup', 'two-factor.enable', 'two-factor.disable', 'two-factor.recovery-codes',
        'company.office-computer', 'company.office-computer.store',
        'queries.index', 'queries.store', 'queries.show', 'queries.state', 'queries.answer', 'queries.detail', 'queries.retry', 'queries.decide',
    ];

    /** Records a URL can name that are not limited to the user's companies, and why that is right. */
    private const NOT_COMPANY_RECORDS = [
        'BankDetailChange' => 'only the director approves or rejects one (access.director_strict); the list shows only the user\'s companies',
        'BankPayment' => 'one bank file pays several companies; Finance › Bank Transfer is off until the director allows it',
        'DeviceRequest' => 'office computers: the director only (access.director_strict)',
        'EmployeeCodeChange' => 'admins ask, the director approves (access.admin_only)',
        'FinanceAnnexure' => 'Finance is off until the director allows it; show() checks the company',
        'FinanceInvoice' => 'Finance is off until the director allows it',
        'FirmDocument' => "the firm's own documents (Firm tab, off until allowed)",
        'Holiday' => 'one holiday master for every company; changing it is admin only',
        'JoiningForm' => 'not a company\'s yet; JoiningForm::visibleTo decides who sees one',
        'Query' => 'QueryController checks the owner (and the director)',
        'Resume' => "candidates are the firm's own, not a company's: Recruitment is off for users until allowed (access.restricted), the demo login sees only its own (Resume::scopeVisibleTo)",
        'User' => 'User access: the director only',
    ];

    private function userWithNoTabs(array $companies = []): User
    {
        $none = collect(PageAccess::tabs())->flatMap(fn ($tabs) => array_keys($tabs))->mapWithKeys(fn ($tab) => [$tab => PageAccess::NONE])->all();

        return User::factory()->user($companies)->create(['permissions' => $none]);
    }

    public function test_every_signed_in_page_needs_a_tab_or_is_reviewed(): void
    {
        $user = $this->userWithNoTabs();
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('auth', $route->gatherMiddleware(), true) && $route->getName() && ! str_starts_with($route->getName(), 'generated::'))
            ->map->getName()->unique()
            ->filter(fn (string $name) => PageAccess::level($user, $name) !== PageAccess::NONE)
            ->sort()->values()->all();

        $expected = collect(self::OPEN_TO_EVERY_LOGIN)->sort()->values()->all();
        $this->assertSame($expected, $open, 'A signed-in page is open to every login: put it under a tab (config/navigation.php) or review it and add it here.');
    }

    public function test_an_admin_the_director_limits_opens_only_their_tabs(): void
    {
        User::factory()->create(['role' => 'director']);
        $none = collect(PageAccess::tabs())->flatMap(fn ($tabs) => array_keys($tabs))->mapWithKeys(fn ($tab) => [$tab => PageAccess::NONE])->all();
        $admin = User::factory()->create(['permissions' => $none]);
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('auth', $route->gatherMiddleware(), true) && $route->getName() && ! str_starts_with($route->getName(), 'generated::'))
            ->map->getName()->unique()
            ->filter(fn (string $name) => PageAccess::level($admin, $name) !== PageAccess::NONE)
            ->sort()->values()->all();

        $this->assertSame(collect(self::OPEN_TO_EVERY_LOGIN)->sort()->values()->all(), $open,
            'A signed-in page is open to an admin whatever the director has set: put it under a tab (config/navigation.php) or review it.');
    }

    public function test_records_named_in_urls_are_limited_to_the_users_companies_or_reviewed(): void
    {
        $unscoped = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            foreach ($route->signatureParameters(['subClass' => Model::class]) as $parameter) {
                $class = $parameter->getType()->getName();
                if (! in_array(BelongsToCompany::class, class_uses_recursive($class), true)) {
                    $unscoped[class_basename($class)] = true;
                }
            }
        }
        ksort($unscoped);

        $this->assertSame(array_keys(self::NOT_COMPANY_RECORDS), array_keys($unscoped),
            'A URL names a record that is not limited to the user\'s companies (BelongsToCompany): limit it, or review it and add it here.');
    }

    public function test_joining_forms_show_only_to_who_may_see_them_and_full_numbers_only_to_admins(): void
    {
        Storage::fake('local');
        $mine = Company::factory()->create();
        $other = Company::factory()->create();
        $form = fn (string $name, ?Employee $employee) => tap(JoiningForm::create([
            'first_name' => $name, 'last_name' => 'Joiner', 'email' => Str::lower($name).'@example.com', 'phone' => '9000000000',
            'data' => ['first_name' => $name, 'last_name' => 'Joiner', 'aadhar_card_no' => '123456789012', 'pan_card_no' => 'ABCDE1234F', 'account_number' => '00112233445566'],
            'employee_id' => $employee?->id,
        ]), function (JoiningForm $f) {
            Storage::disk('local')->put($f->directory().'/aadhar.jpg', 'scan');
            $f->update(['files' => ['aadhar_attachment' => $f->directory().'/aadhar.jpg']]);
        });
        $pending = $form('Pending', null);
        $added = $form('Added', Employee::factory()->create(['company_id' => $other->id]));
        JoiningLink::renew(null);

        // A user of one company: the forms still waiting, not one added to another company; numbers masked.
        $this->actingAs(User::factory()->user([$mine])->create());
        $this->get(route('employees.joiners'))->assertOk()->assertSee('Pending')->assertDontSee('Added Joiner');
        $this->get(route('employees.joiners.file', [$added, 'aadhar_attachment']))->assertNotFound();
        $this->get(route('employees.joiners.file', [$pending, 'aadhar_attachment']))->assertOk();
        $csv = $this->get(route('employees.joiners.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('XXXXXXXX9012', $csv);
        $this->assertStringNotContainsString('123456789012', $csv);
        $this->assertStringNotContainsString('00112233445566', $csv);
        $this->assertStringNotContainsString('Added', $csv);
        $this->delete(route('employees.joiners.destroy', $added));
        $this->assertNotNull(JoiningForm::find($added->id));

        // The shared demo login: none at all, and it cannot turn the public link off or change it.
        $this->actingAs(User::factory()->user([$mine])->create(['is_demo' => true]));
        $this->get(route('employees.joiners'))->assertOk()->assertDontSee('Pending Joiner');
        $this->get(route('employees.joiners.file', [$pending, 'aadhar_attachment']))->assertNotFound();
        $this->assertStringNotContainsString('Pending', $this->get(route('employees.joiners.export', 'csv'))->streamedContent());
        $this->post(route('employees.joiners.link.disable'))->assertForbidden();
        $this->post(route('employees.joiners.link'))->assertForbidden();
        $this->assertNotNull(JoiningLink::current());

        // An admin: every form, full numbers.
        $this->actingAs(User::factory()->create());
        $csv = $this->get(route('employees.joiners.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('123456789012', $csv);
        $this->assertStringContainsString('Added', $csv);
    }

    public function test_the_site_attendance_app_follows_the_attendance_access_of_office_logins(): void
    {
        $company = Company::factory()->create();
        $mark = ['company_id' => $company->id, 'date' => now()->toDateString(), 'marks' => []];

        $this->actingAs(User::factory()->user([$company])->create(['permissions' => ['attendance.index' => PageAccess::NONE]]));
        $this->get(route('site.attendance'))->assertForbidden();
        $this->post(route('site.attendance.store'), $mark)->assertForbidden();

        $this->actingAs(User::factory()->user([$company])->create(['permissions' => ['attendance.index' => PageAccess::READ]]));
        $this->get(route('site.attendance'))->assertOk();
        $this->post(route('site.attendance.store'), $mark)->assertRedirect()->assertSessionHas('error');

        $this->actingAs(User::factory()->user([$company])->create(['permissions' => ['attendance.index' => PageAccess::WRITE]]));
        $this->post(route('site.attendance.store'), $mark)->assertRedirect(route('site.attendance', ['company' => $company->uuid, 'date' => now()->toDateString()]));

        // Site managers keep their app.
        $this->actingAs(User::factory()->siteManager([$company])->create());
        $this->get(route('site.attendance'))->assertOk();
    }

    public function test_a_changed_password_signs_the_account_out_of_its_other_sessions(): void
    {
        $user = User::factory()->user()->create();
        $opened = Auth::guard('web')->hashPasswordForCookie($user->password);

        // The session opened with the password still in use carries on.
        $this->actingAs($user)->withSession(['password_hash_web' => $opened])->get(route('dashboard'))->assertOk();

        // Changed (here, as by a reset elsewhere): that older session is signed out.
        $user->forceFill(['password' => Hash::make('Another2026pass')])->save();
        $this->actingAs($user)->withSession(['password_hash_web' => $opened])->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_forgot_password_does_not_tell_who_has_a_login(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])->assertSessionHasNoErrors();
        $answer = session('status');
        $this->assertNotEmpty($answer);
        $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $answer);
        // Asked again at once: the same answer, not "please wait" (which only an existing login gets).
        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors()->assertSessionHas('status', $answer);
        Notification::assertSentToTimes($user, \App\Notifications\ResetPasswordQueued::class, 1);
    }

    public function test_search_shows_employees_and_companies_only_to_logins_with_those_pages(): void
    {
        $company = Company::factory()->create(['establishment_name' => 'Searchable Works']);
        Employee::factory()->create(['company_id' => $company->id, 'first_name' => 'Searchable']);

        $this->actingAs($this->userWithNoTabs([$company]));
        $this->getJson(route('search', ['q' => 'searchable']))->assertOk()->assertJsonCount(0, 'employees')->assertJsonCount(0, 'companies');

        $this->actingAs(User::factory()->user([$company])->create());
        $this->getJson(route('search', ['q' => 'searchable']))->assertOk()->assertJsonCount(1, 'employees')->assertJsonCount(1, 'companies');
    }

    public function test_the_stamp_and_signature_only_for_logins_with_a_page_that_uses_them(): void
    {
        $this->actingAs($this->userWithNoTabs());
        foreach (['stamp', 'signature', 'stamp_signature'] as $image) {
            $this->get(route('firm-image', $image))->assertForbidden();
        }
        $this->assertNotSame(403, $this->get(route('firm-image', 'logo'))->status());

        $this->actingAs(User::factory()->user()->create(['permissions' => ['employees.letters' => PageAccess::WRITE]]));
        $this->assertNotSame(403, $this->get(route('firm-image', 'stamp'))->status());
    }

    public function test_a_changed_bank_account_waits_for_the_director(): void
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->create(['company_id' => $company->id, 'bank_name' => 'SBI', 'account_number' => '11112222333344', 'ifsc_code' => 'SBIN0001234']);
        $user = User::factory()->user([$company])->create();

        // Changed on a save (the Edit form, an import - every save goes through the model): the old account stays, a request waits.
        $this->actingAs($user);
        $employee->fresh()->update(['bank_name' => 'HDFC', 'account_number' => '99998888777766', 'ifsc_code' => 'HDFC0000001']);
        $this->assertSame(['SBI', '11112222333344', 'SBIN0001234'], [$employee->fresh()->bank_name, $employee->fresh()->account_number, $employee->fresh()->ifsc_code]);
        $change = BankDetailChange::sole();
        $this->assertSame(['pending', 'HDFC', '99998888777766', 'HDFC0000001', $user->id], [$change->status, $change->new['bank_name'], $change->new['account_number'], $change->new['ifsc_code'], $change->requested_by]);
        $this->assertStringNotContainsString('99998888777766', (string) DB::table('bank_detail_changes')->value('new'), 'stored encrypted');

        // Only the branch, same account: no approval needed.
        $employee->fresh()->update(['branch_address' => 'Ring Road']);
        $this->assertSame('Ring Road', $employee->fresh()->branch_address);
        $this->assertSame(1, BankDetailChange::count());

        // The user sees it waiting, the number masked.
        $this->get(route('employees.bank-changes'))->assertOk()->assertSee('XXXXXXXXXX7766')->assertDontSee('99998888777766')->assertSee('Waiting for the director');
        $this->get(route('employees.show', $employee))->assertOk()->assertSee('is waiting for the director');
        $this->get(route('employees.edit', $employee))->assertOk()->assertSee('is waiting for the director')->assertSee('is used only once the director approves it');
        $this->get(route('employees.index'))->assertSee('Bank changes (1 waiting)');
        $this->put(route('employees.bank-changes.approve', $change))->assertForbidden();

        // Nor an admin: the director alone approves.
        $this->actingAs(User::factory()->create());
        $this->put(route('employees.bank-changes.approve', $change))->assertForbidden();
        $this->put(route('employees.bank-changes.reject', $change))->assertForbidden();
        $this->assertSame('11112222333344', $employee->fresh()->account_number);

        $director = User::factory()->create(['role' => 'director']);
        $this->actingAs($director)->get(route('dashboard'))->assertOk()->assertSee('bank account changes to approve');
        $this->get(route('employees.bank-changes'))->assertSee('99998888777766');
        $this->put(route('employees.bank-changes.approve', $change))->assertSessionHas('status');
        $this->assertSame(['HDFC', '99998888777766', 'HDFC0000001'], [$employee->fresh()->bank_name, $employee->fresh()->account_number, $employee->fresh()->ifsc_code]);
        $this->assertSame([$director->id, 'approved'], [$change->fresh()->decided_by, $change->fresh()->status]);
        $this->put(route('employees.bank-changes.approve', $change))->assertStatus(422);
    }

    public function test_bank_details_the_director_enters_or_an_employees_first_apply_at_once_and_a_rejection_keeps_the_old(): void
    {
        $company = Company::factory()->create();
        $employee = Employee::factory()->create(['company_id' => $company->id, 'account_number' => '11112222333344', 'ifsc_code' => 'SBIN0001234']);
        $user = User::factory()->user([$company])->create();
        $director = User::factory()->create(['role' => 'director']);

        // First bank details (an employee imported without them): like adding an employee, no approval.
        $this->actingAs($user);
        $first = Employee::factory()->create(['company_id' => $company->id]);
        $first->update(['account_number' => '55556666777788', 'ifsc_code' => 'SBIN0004321']);
        $this->assertSame('55556666777788', $first->fresh()->account_number);

        // Asked, then rejected: the old account stays.
        $employee->fresh()->update(['account_number' => '99998888777766']);
        $this->actingAs($director)->put(route('employees.bank-changes.reject', BankDetailChange::sole()))->assertSessionHas('status');
        $this->assertSame('11112222333344', $employee->fresh()->account_number);

        // The director's own change applies at once.
        $employee->fresh()->update(['account_number' => '12121212121212']);
        $this->assertSame('12121212121212', $employee->fresh()->account_number);
        $this->assertSame(1, BankDetailChange::count());

        // A request asked from an account that has changed since is refused, not applied over the newer one.
        $this->actingAs($user);
        $employee->fresh()->update(['account_number' => '34343434343434']);
        $stale = BankDetailChange::pending()->sole();
        $this->actingAs($director);
        $employee->fresh()->update(['account_number' => '56565656565656']);
        $this->from(route('employees.bank-changes'))->put(route('employees.bank-changes.approve', $stale))->assertSessionHasErrors('change');
        $this->assertSame('56565656565656', $employee->fresh()->account_number);
    }

    public function test_bank_changes_are_listed_only_for_the_users_companies(): void
    {
        [$mine, $other] = [Company::factory()->create(), Company::factory()->create()];
        $a = Employee::factory()->create(['company_id' => $mine->id, 'first_name' => 'Mine', 'account_number' => '11112222333344', 'ifsc_code' => 'SBIN0001234']);
        $b = Employee::factory()->create(['company_id' => $other->id, 'first_name' => 'Elsewhere', 'account_number' => '11112222333355', 'ifsc_code' => 'SBIN0001234']);
        $this->actingAs(User::factory()->create());
        $a->update(['account_number' => '99990000111122']);
        $b->update(['account_number' => '99990000111133']);
        $this->assertSame(2, BankDetailChange::count());

        $this->actingAs(User::factory()->user([$mine])->create());
        $this->get(route('employees.bank-changes'))->assertOk()->assertSee('Mine')->assertDontSee('Elsewhere');
    }

    public function test_salary_and_bonus_are_approved_and_unapproved_by_the_director_only(): void
    {
        foreach (['payroll.approve', 'payroll.unapprove', 'payroll.bonus.approve', 'payroll.bonus.unapprove'] as $route) {
            $this->assertTrue(PageAccess::adminMay(User::factory()->make(['role' => 'director']), $route), $route);
            $this->assertFalse(PageAccess::adminMay(User::factory()->make(['role' => 'admin']), $route), $route);
            $this->assertSame(PageAccess::NONE, PageAccess::level(User::factory()->user()->make(['permissions' => ['payroll.index' => PageAccess::WRITE, 'payroll.bonus' => PageAccess::WRITE]]), $route), $route);
        }
    }

    public function test_the_demo_login_sees_only_demo_data_and_sends_no_email(): void
    {
        Storage::fake('local');
        $demoCompany = Company::factory()->create();
        $employee = Employee::factory()->create(['company_id' => $demoCompany->id]);
        Storage::disk('local')->put('firm/stamp.png', 'REAL-STAMP-BYTES');
        $firm = \App\Models\Firm::create(['establishment_name' => 'Srympex Staffing Pvt Ltd']);
        $firm->forceFill(['stamp_path' => 'firm/stamp.png'])->save();
        $joiner = JoiningForm::create(['first_name' => 'Real', 'last_name' => 'Joiner', 'email' => 'real@example.com', 'phone' => '9000000000', 'data' => ['first_name' => 'Real']]);
        User::factory()->create(['name' => 'Office Staff Member']);
        $demo = User::factory()->user([$demoCompany])->create(['is_demo' => true, 'name' => 'Demo Viewer']);
        $letter = ['letter' => 'offer', 'language' => 'en', 'employee' => $employee->uuid, 'v' => \App\Support\Letters::defaults($employee, 'offer'), 'stamp' => 1];

        // A real login: the stamp is on the letter and the image opens.
        $this->actingAs(User::factory()->user([$demoCompany])->create());
        $this->assertStringContainsString(base64_encode('REAL-STAMP-BYTES'), $this->post(route('employees.letters.print'), $letter)->assertOk()->getContent());
        $this->get(route('firm-image', 'stamp'))->assertOk();

        $this->actingAs($demo);
        // No email from the firm's real mail accounts.
        \Illuminate\Support\Facades\Queue::fake();
        $this->postJson(route('employees.letters.email'), $letter + ['to' => ['someone@example.com']])->assertForbidden();
        $this->from(route('payroll.salaries'))->post(route('payroll.salaries.email'))->assertSessionHas('error', 'The demo login cannot send emails.');
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        // Not the firm's real stamp and signature, on the page or by URL.
        $this->assertStringNotContainsString(base64_encode('REAL-STAMP-BYTES'), $this->post(route('employees.letters.print'), $letter)->assertOk()->getContent());
        $this->get(route('firm-image', 'stamp'))->assertForbidden();
        // No real joiner: not counted, not opened.
        $this->get(route('dashboard'))->assertOk()->assertViewHas('pendingJoiners', 0);
        $this->get(route('employees.create', ['joining' => $joiner->uuid]))->assertNotFound();
        // No staff names to pick from.
        $this->get(route('documents.index'))->assertOk()->assertDontSee('Office Staff Member')->assertSee('Demo Viewer');
    }

    public function test_pages_carry_a_content_security_policy(): void
    {
        $policy = $this->get(route('login'))->assertOk()->headers->get('Content-Security-Policy');

        foreach (["object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'", "form-action 'self'"] as $rule) {
            $this->assertStringContainsString($rule, (string) $policy);
        }
        $this->assertNull($this->get(route('login'))->headers->get('X-Powered-By'));
    }
}
