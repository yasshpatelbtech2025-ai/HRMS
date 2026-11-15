<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Firm;
use App\Models\User;
use App\Support\OfficeComputer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfficeAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Company $office;

    private Employee $staff;

    private User $staffUser;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-16 09:12:00');
        $this->office = Company::factory()->create(['establishment_name' => 'Srympex Staffing Private Limited']);
        Firm::query()->forceCreate(['establishment_name' => 'Srympex Staffing Private limited']);
        $this->staff = Employee::factory()->create(['company_id' => $this->office->id, 'first_name' => 'Kinjal', 'last_name' => 'Shah']);
        $this->admin = User::factory()->create(['email' => 'boss@example.com']);
        // A plain user with no company access, as office staff usually are.
        $this->staffUser = User::factory()->user([])->create(['email' => 'kinjal@example.com', 'password' => 'secret-pass-123']);
        $this->staffUser->forceFill(['employee_id' => $this->staff->id])->save();
    }

    /** A browser registered as an office computer: its cookie key. */
    private function officeKey(): string
    {
        $token = str_repeat('k', 64);
        DB::table('office_computers')->insert(['name' => 'Reception PC', 'token_hash' => hash('sha256', $token), 'created_at' => now(), 'updated_at' => now()]);

        return $token;
    }

    private function signIn(?string $key)
    {
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        $request = $key ? $this->withCookie(OfficeComputer::COOKIE, $key) : $this;

        return $request->post(route('login'), ['email' => 'kinjal@example.com', 'password' => 'secret-pass-123']);
    }

    public function test_office_staff_cannot_sign_in_from_another_computer(): void
    {
        $this->officeKey();
        $this->signIn(null)->assertSessionHasErrors(['email' => 'You can only sign in from the office computer.']);
        $this->assertGuest();
        $this->assertSame(0, Attendance::withoutGlobalScopes()->count());
    }

    public function test_first_sign_in_is_the_punch_in_and_sign_out_the_punch_out(): void
    {
        $key = $this->officeKey();
        $this->signIn($key)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->staffUser);

        // Signing in again later the same day keeps the first time.
        $this->withCookie(OfficeComputer::COOKIE, $key)->post(route('logout'));
        Carbon::setTestNow('2026-11-16 13:00:00');
        $this->signIn($key);
        Carbon::setTestNow('2026-11-16 18:31:00');
        $this->withCookie(OfficeComputer::COOKIE, $key)->post(route('logout'));

        $punches = Attendance::withoutGlobalScopes()->where('employee_id', $this->staff->id)->orderBy('punched_at')->get();
        $this->assertSame(['in 09:12', 'out 18:31'], $punches->map(fn ($p) => $p->type.' '.$p->punched_at->format('H:i'))->all());
        $this->assertSame(['office'], $punches->pluck('source')->unique()->values()->all());
        $this->assertSame('Reception PC', $punches->first()->device);
    }

    public function test_a_session_away_from_the_office_computer_is_signed_out(): void
    {
        $this->actingAs($this->staffUser)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admins_and_other_users_are_not_limited(): void
    {
        $this->officeKey();
        $this->actingAs($this->admin)->get('/dashboard')->assertOk();
        $other = User::factory()->user([$this->office])->create();
        $this->actingAs($other)->get('/dashboard')->assertOk();
    }

    public function test_admin_registers_computers_and_links_staff(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('company.firm.office-attendance'))->assertOk()
            ->assertSee('Make this browser an office computer')->assertSee('Kinjal Shah')->assertSee('Srympex Staffing Private Limited');

        $this->post(route('company.firm.office-attendance.register'), ['name' => 'Reception PC'])
            ->assertSessionHas('status')->assertCookie(OfficeComputer::COOKIE);
        $this->assertSame(1, DB::table('office_computers')->count());

        $this->put(route('company.firm.office-attendance.link', $this->staff), ['user_id' => null])->assertSessionHas('status');
        $this->assertNull($this->staffUser->fresh()->employee_id);
        $this->put(route('company.firm.office-attendance.link', $this->staff), ['user_id' => $this->staffUser->id]);
        $this->assertSame($this->staff->id, $this->staffUser->fresh()->employee_id);

        $id = DB::table('office_computers')->value('id');
        $this->delete(route('company.firm.office-attendance.forget', $id))->assertSessionHas('status');
        $this->assertSame(0, DB::table('office_computers')->count());
    }

    public function test_the_month_shows_in_and_out_times(): void
    {
        Attendance::withoutGlobalScopes()->create(['company_id' => $this->office->id, 'employee_id' => $this->staff->id, 'punched_at' => '2026-11-03 09:05', 'work_date' => '2026-11-03', 'type' => 'in', 'source' => 'office']);
        Attendance::withoutGlobalScopes()->create(['company_id' => $this->office->id, 'employee_id' => $this->staff->id, 'punched_at' => '2026-11-03 18:40', 'work_date' => '2026-11-03', 'type' => 'out', 'source' => 'office']);
        Attendance::withoutGlobalScopes()->create(['company_id' => $this->office->id, 'employee_id' => $this->staff->id, 'punched_at' => '2026-11-04 09:30', 'work_date' => '2026-11-04', 'type' => 'in', 'source' => 'office']);

        $this->actingAs($this->admin)->get(route('company.firm.office-attendance', ['month' => '2026-11']))
            ->assertOk()->assertSeeInOrder(['09:05', '18:40', '09:30', 'no out']);
    }

    public function test_only_admins_open_office_attendance(): void
    {
        $this->actingAs(User::factory()->user([$this->office])->create());
        $this->get(route('company.firm.office-attendance'))->assertForbidden();
        $this->post(route('company.firm.office-attendance.register'), ['name' => 'x'])->assertForbidden();
    }
}
