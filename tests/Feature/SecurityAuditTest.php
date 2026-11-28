<?php

namespace Tests\Feature;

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
        'BankPayment' => 'one bank file pays several companies; Finance › Bank Transfer is off until the director allows it',
        'DeviceRequest' => 'office computers: the director only (access.director_strict)',
        'EmployeeCodeChange' => 'admins ask, the director approves (access.admin_only)',
        'FinanceAnnexure' => 'Finance is off until the director allows it; show() checks the company',
        'FinanceInvoice' => 'Finance is off until the director allows it',
        'FirmDocument' => "the firm's own documents (Firm tab, off until allowed)",
        'Holiday' => 'one holiday master for every company; changing it is admin only',
        'JoiningForm' => 'not a company\'s yet; JoiningForm::visibleTo decides who sees one',
        'Query' => 'QueryController checks the owner (and the director)',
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

    public function test_pages_carry_a_content_security_policy(): void
    {
        $policy = $this->get(route('login'))->assertOk()->headers->get('Content-Security-Policy');

        foreach (["object-src 'none'", "base-uri 'self'", "frame-ancestors 'self'", "form-action 'self'"] as $rule) {
            $this->assertStringContainsString($rule, (string) $policy);
        }
        $this->assertNull($this->get(route('login'))->headers->get('X-Powered-By'));
    }
}
