<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Attendance\MonthlyAttendance;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private Company $site;

    private User $manager;

    private Employee $haresh;

    private Employee $vivek;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-12 10:30:00');
        $this->site = Company::factory()->create(['establishment_name' => 'Rallis C44 - Direct']);
        $this->manager = User::factory()->siteManager([$this->site])->create(['name' => 'Site Manager']);
        $this->haresh = Employee::factory()->for($this->site)->create(['employee_code' => 'SS1165', 'date_of_joining' => '2025-10-06']);
        $this->vivek = Employee::factory()->for($this->site)->create(['employee_code' => 'SS1811', 'date_of_joining' => '2026-07-01']);
    }

    public function test_a_site_manager_marks_the_day_and_the_payroll_reads_it(): void
    {
        $this->actingAs($this->manager);
        $this->get(route('site.attendance'))->assertOk()
            ->assertSee('Rallis C44 - Direct')->assertSee('SS1165')->assertSee('SS1811')->assertSee(route('site.manifest'), false);

        $this->post(route('site.attendance.store'), ['company_id' => $this->site->id, 'date' => '2026-11-12', 'marks' => [
            $this->haresh->uuid => ['code' => 'P', 'ot' => '4', 'holiday_worked' => '0'],
            $this->vivek->uuid => ['code' => 'A', 'ot' => '3', 'holiday_worked' => '1'],
        ]])->assertRedirect(route('site.attendance', ['company' => $this->site->uuid, 'date' => '2026-11-12']))
            ->assertSessionHas('status', 'Saved 2 employees for 12 Nov.');

        $haresh = AttendanceDay::where('employee_id', $this->haresh->id)->sole();
        $this->assertSame(['P', 4.0, false, $this->manager->id], [$haresh->code, $haresh->ot_hours, $haresh->holiday_worked, $haresh->marked_by]);
        // Overtime and a holiday worked only go with a day worked.
        $vivek = AttendanceDay::where('employee_id', $this->vivek->id)->sole();
        $this->assertSame(['A', 0.0, false], [$vivek->code, $vivek->ot_hours, $vivek->holiday_worked]);

        // The office sees it as the payroll does, with who marked it.
        $this->actingAs(User::factory()->create());
        $day = app(MonthlyAttendance::class)->forMonth(collect([$this->haresh->load('shift')]), CarbonImmutable::parse('2026-11-01'))[$this->haresh->id]['days']['2026-11-12'];
        $this->assertSame(['P', 4.0, 'Site Manager, 12 Nov 10:30'], [$day['status'], $day['ot'], $day['markedBy']]);
        $this->get(route('attendance.index', ['company' => $this->site->uuid, 'year' => 2026, 'month' => 11]))->assertSee('Marked by Site Manager, 12 Nov 10:30');
    }

    public function test_a_holiday_worked_and_clearing_a_mark(): void
    {
        $this->actingAs($this->manager);
        $mark = fn (array $marks) => $this->post(route('site.attendance.store'), ['company_id' => $this->site->id, 'date' => '2026-11-10', 'marks' => $marks]);

        $mark([$this->haresh->uuid => ['code' => 'P', 'ot' => '', 'holiday_worked' => '1'], $this->vivek->uuid => ['code' => '', 'ot' => '']])
            ->assertSessionHas('status', 'Saved 1 employee for 10 Nov.');
        $this->assertTrue(AttendanceDay::where('employee_id', $this->haresh->id)->sole()->holiday_worked);
        $this->assertSame(0, AttendanceDay::where('employee_id', $this->vivek->id)->count(), 'an employee left unmarked is not saved');

        // Saving the same again changes nothing; an empty mark clears the day.
        $mark([$this->haresh->uuid => ['code' => 'P', 'ot' => '', 'holiday_worked' => '1']])->assertSessionHas('status', 'Nothing changed.');
        $mark([$this->haresh->uuid => ['code' => '', 'ot' => '']])->assertSessionHas('status', 'Saved 1 employee for 10 Nov.');
        $this->assertSame(0, AttendanceDay::count());
    }

    public function test_a_sheet_code_the_app_does_not_offer_is_kept(): void
    {
        AttendanceDay::create(['company_id' => $this->site->id, 'employee_id' => $this->haresh->id, 'work_date' => '2026-11-11', 'code' => 'SL', 'file_name' => 'form 16.xlsx']);
        $this->actingAs($this->manager);

        $this->post(route('site.attendance.store'), ['company_id' => $this->site->id, 'date' => '2026-11-11', 'marks' => [
            $this->haresh->uuid => ['code' => 'SL', 'ot' => ''],
            $this->vivek->uuid => ['code' => 'P', 'ot' => ''],
        ]])->assertSessionHas('status', 'Saved 1 employee for 11 Nov.');

        $this->assertSame(['SL', null, 'form 16.xlsx'], array_values(AttendanceDay::where('employee_id', $this->haresh->id)->sole()->only(['code', 'marked_by', 'file_name'])));
    }

    public function test_only_today_and_the_last_three_days_and_not_once_the_salary_is_approved(): void
    {
        $this->actingAs($this->manager);
        $mark = fn (string $date) => $this->post(route('site.attendance.store'), ['company_id' => $this->site->id, 'date' => $date, 'marks' => [$this->haresh->uuid => ['code' => 'P']]]);

        $mark('2026-11-08')->assertSessionHasErrors(['date' => 'Attendance can be marked for today and the last 3 days only. Ask the office to change an older day.']);
        $mark('2026-11-13')->assertSessionHasErrors('date');
        $mark('2026-11-09')->assertSessionHas('status');

        SalarySheet::create(['company_id' => $this->site->id, 'month' => '2026-11-01', 'status' => 'approved', 'generated_at' => now()]);
        $mark('2026-11-12')->assertSessionHasErrors(['date' => 'The salary for November 2026 is approved, so its attendance can no longer be changed.']);
        $this->get(route('site.attendance', ['date' => '2026-11-12']))->assertSee('this day can no longer be changed')->assertDontSee('Save attendance');
    }

    public function test_a_site_manager_sees_only_their_sites_and_nothing_else(): void
    {
        $other = Company::factory()->create(['establishment_name' => 'GHCL - WWSS']);
        $stranger = Employee::factory()->for($other)->create();
        $this->actingAs($this->manager);

        $this->get(route('site.attendance'))->assertDontSee('GHCL - WWSS');
        $this->post(route('site.attendance.store'), ['company_id' => $other->id, 'date' => '2026-11-12', 'marks' => [$stranger->uuid => ['code' => 'P']]])
            ->assertSessionHasErrors('company_id');
        // Another site's employee sent for this site is ignored.
        $this->post(route('site.attendance.store'), ['company_id' => $this->site->id, 'date' => '2026-11-12', 'marks' => [$stranger->uuid => ['code' => 'P']]])
            ->assertSessionHas('status', 'Nothing changed.');
        $this->assertSame(0, AttendanceDay::withoutGlobalScopes()->count());

        // Every other page sends them back to the app; other actions are refused.
        $this->get(route('dashboard'))->assertRedirect(route('site.attendance'));
        $this->get(route('attendance.index'))->assertRedirect(route('site.attendance'));
        $this->post(route('attendance.import'), ['company_id' => $this->site->id])->assertForbidden();
    }

    public function test_an_admin_adds_a_site_manager_with_their_sites(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('company.user-access.store'), [
            'name' => 'Rallis Manager', 'email' => 'rallis@srympex.com', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123',
            'role' => 'site', 'is_active' => '1', 'companies' => [$this->site->id],
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'rallis@srympex.com')->sole();
        $this->assertSame(['site', [$this->site->id]], [$user->role, $user->companies->modelKeys()]);
        $this->get(route('company.user-access'))->assertSee('Site manager');
    }

    public function test_the_app_installs_to_the_home_screen(): void
    {
        $this->get(route('site.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('start_url', '/site/attendance')->assertJsonPath('display', 'standalone');
        $this->assertFileExists(public_path('site-sw.js'));
        $this->assertFileExists(public_path('images/site-app/icon-512.png'));
    }
}
