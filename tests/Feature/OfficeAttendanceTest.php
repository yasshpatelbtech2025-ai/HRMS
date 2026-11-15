<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\DeviceRequest;
use App\Models\OfficeAttendance;
use App\Models\User;
use App\Models\UserDevice;
use App\Support\OfficeComputer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OfficeAttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $officeComputers = true;

    private User $director;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Carbon::setTestNow('2026-11-16 09:12:00');
        $this->director = User::factory()->create(['email' => 'director@example.com', 'password' => 'secret-pass-123']);
        $this->director->forceFill(['role' => 'director'])->save();
        $this->staff = User::factory()->user([Company::factory()->create()])->create(['name' => 'Kinjal', 'email' => 'kinjal@example.com', 'password' => 'secret-pass-123']);
    }

    /** A browser: its office-computer cookie key. */
    private function browser(string $letter): string
    {
        return str_repeat($letter, 64);
    }

    private function signIn(string $email, ?string $key)
    {
        $request = $key ? $this->withCookie(OfficeComputer::COOKIE, $key) : $this;

        return $request->post(route('login'), ['email' => $email, 'password' => 'secret-pass-123']);
    }

    private function giveComputer(User $user, string $key): void
    {
        UserDevice::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $key), 'name' => 'Chrome on Windows']);
    }

    public function test_first_sign_in_sets_the_office_computer_and_then_it_is_locked(): void
    {
        $this->signIn('kinjal@example.com', $this->browser('a'))->assertSessionHasNoErrors();
        // Nothing else opens until the computer is set.
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->get('/dashboard')->assertRedirect(route('company.office-computer'));
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->get(route('company.office-computer'))->assertOk()->assertSee('Make this my office computer');
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->post(route('company.office-computer.store'))->assertSessionHas('status');
        $this->assertSame(hash('sha256', $this->browser('a')), $this->staff->fresh()->device->token_hash);

        $this->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->get('/dashboard')->assertOk();
        // Setting it again is refused.
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->post(route('company.office-computer.store'))->assertForbidden();
        // The same session from another computer is signed out.
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('b'))->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_another_computer_is_refused_and_asks_the_director(): void
    {
        $this->giveComputer($this->staff, $this->browser('a'));

        $this->signIn('kinjal@example.com', $this->browser('b'))->assertSessionHasErrors(['email' => 'This is not your office computer. The director has been asked to approve this computer; once they do, sign in here again.']);
        $this->assertGuest();
        $ask = DeviceRequest::sole();
        $this->assertSame([$this->staff->id, 'pending', hash('sha256', $this->browser('b'))], [$ask->user_id, $ask->status, $ask->token_hash]);
        // A wrong password asks nothing.
        $this->post(route('login'), ['email' => 'kinjal@example.com', 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertSame(1, DeviceRequest::count());

        // The director approves: the new computer works, the old one no longer does.
        $this->actingAs($this->director)->get(route('firm.office-attendance'))->assertOk()->assertSee('Requests to change office computer')->assertSee('Kinjal');
        $this->put(route('firm.office-attendance.approve', $ask))->assertSessionHas('status');
        auth()->logout();
        $this->signIn('kinjal@example.com', $this->browser('a'))->assertSessionHasErrors('email');
        $this->signIn('kinjal@example.com', $this->browser('b'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->staff);
    }

    public function test_the_director_refuses_a_change(): void
    {
        $this->giveComputer($this->staff, $this->browser('a'));
        $this->signIn('kinjal@example.com', $this->browser('b'));
        $this->actingAs($this->director)->put(route('firm.office-attendance.reject', DeviceRequest::sole()))->assertSessionHas('status');
        $this->assertSame('rejected', DeviceRequest::sole()->status);
        $this->assertSame(hash('sha256', $this->browser('a')), $this->staff->fresh()->device->token_hash);
    }

    public function test_admins_are_held_to_their_computer_too_but_not_the_director(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com', 'password' => 'secret-pass-123']);
        $this->giveComputer($admin, $this->browser('a'));
        $this->signIn('admin@example.com', $this->browser('z'))->assertSessionHasErrors('email');

        $this->signIn('director@example.com', $this->browser('z'))->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->director);
        $this->get('/dashboard')->assertOk();
        // The director has no office computer page; admins and users have no office attendance.
        $this->get(route('company.office-computer'))->assertForbidden();
        $this->actingAs($admin)->withCookie(OfficeComputer::COOKIE, $this->browser('a'))->get(route('firm.office-attendance'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('firm.office-attendance'))->assertForbidden();
        $this->assertSame(0, OfficeAttendance::where('user_id', $this->director->id)->count());
    }

    public function test_sign_in_and_sign_out_are_the_attendance(): void
    {
        $key = $this->browser('a');
        $this->giveComputer($this->staff, $key);

        $this->signIn('kinjal@example.com', $key);
        Carbon::setTestNow('2026-11-16 13:00:00');
        $this->withCookie(OfficeComputer::COOKIE, $key)->post(route('logout'));
        Carbon::setTestNow('2026-11-16 14:00:00');
        $this->signIn('kinjal@example.com', $key);
        Carbon::setTestNow('2026-11-16 18:31:00');
        $this->withCookie(OfficeComputer::COOKIE, $key)->post(route('logout'));

        $day = OfficeAttendance::sole();
        $this->assertSame(['09:12', '18:31', true], [$day->signed_in_at->format('H:i'), $day->last_seen_at->format('H:i'), $day->signed_out]);

        // Next day: no sign-out, so the last activity is the out time.
        Carbon::setTestNow('2026-11-17 09:30:00');
        $this->signIn('kinjal@example.com', $key);
        Carbon::setTestNow('2026-11-17 17:45:00');
        \Illuminate\Support\Facades\Cache::flush();
        $this->withCookie(OfficeComputer::COOKIE, $key)->get('/dashboard')->assertOk();
        $next = OfficeAttendance::whereDate('date', '2026-11-17')->sole();
        $this->assertSame(['09:30', '17:45', false], [$next->signed_in_at->format('H:i'), $next->last_seen_at->format('H:i'), $next->signed_out]);

        $this->actingAs($this->director)->get(route('firm.office-attendance', ['month' => '2026-11']))->assertOk()
            ->assertSeeInOrder(['Kinjal', '16 Mon', '09:12', '18:31', '9h 19m', '17 Tue', '09:30', '17:45', '*']);
    }

    public function test_being_signed_out_on_another_computer_does_not_count_as_leaving(): void
    {
        $this->giveComputer($this->staff, $this->browser('a'));
        $this->signIn('kinjal@example.com', $this->browser('a'));
        Carbon::setTestNow('2026-11-16 11:00:00');
        $this->withCookie(OfficeComputer::COOKIE, $this->browser('b'))->get('/dashboard')->assertRedirect(route('login'));
        $this->assertFalse(OfficeAttendance::sole()->signed_out);
        $this->assertSame('09:12', OfficeAttendance::sole()->last_seen_at->format('H:i'));
    }

    public function test_the_director_clears_a_computer(): void
    {
        $this->giveComputer($this->staff, $this->browser('a'));
        $this->actingAs($this->director)->delete(route('firm.office-attendance.reset', $this->staff))->assertSessionHas('status');
        $this->assertNull($this->staff->fresh()->device);
    }
}
