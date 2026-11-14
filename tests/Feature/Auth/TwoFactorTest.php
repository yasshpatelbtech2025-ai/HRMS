<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private function now(string $secret): string
    {
        return Totp::code($secret, intdiv(time(), 30));
    }

    public function test_codes_match_the_rfc_6238_examples(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
        $this->assertTrue(Totp::verify($secret, '005924', time: 1234567890 + 30));
        $this->assertTrue(Totp::verify($secret, '005924', time: 1234567890 - 60), 'a server a minute behind');
        $this->assertFalse(Totp::verify($secret, '005924', time: 1234567890 + 120));
    }

    public function test_setting_it_up_with_the_first_code_from_the_app(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('two-factor.setup'))->assertOk()->assertSee('Set up two-step sign-in')->assertSee('qrcode-generator-1.4.4.js');
        $secret = session('two_factor.pending');
        $this->assertSame(32, strlen($secret));

        $this->post(route('two-factor.enable'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('two-factor.enable'), ['code' => $this->now($secret)])->assertRedirect(route('two-factor.setup'));

        $user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertNotSame($secret, \DB::table('users')->where('id', $user->id)->value('two_factor_secret'), 'stored encrypted');
        $this->get(route('two-factor.setup'))->assertSee('Two-step sign-in is on')->assertSee($user->two_factor_recovery_codes[0]);
        $this->get(route('profile.edit'))->assertSee('On: signing in asks for a code');
    }

    public function test_signing_in_asks_for_the_code_after_the_password(): void
    {
        $secret = Totp::secret();
        $user = User::factory()->create(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => ['AAAAA-BBBBB'], 'two_factor_confirmed_at' => now()]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->get(route('two-factor.login'))->assertOk()->assertSee('Enter your code');

        $this->post(route('two-factor.verify'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = $this->now($secret);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // The same code cannot be used again.
        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->create(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => ['AAAAA-BBBBB', 'CCCCC-DDDDD'], 'two_factor_confirmed_at' => now()]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => 'aaaaa-bbbbb'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['CCCCC-DDDDD'], $user->refresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.verify'), ['code' => 'AAAAA-BBBBB'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_too_many_wrong_codes_go_back_to_the_password(): void
    {
        $user = User::factory()->create(['two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        foreach (range(1, 4) as $i) {
            $this->post(route('two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('two-factor.verify'), ['code' => '000000'])->assertRedirect(route('login'));
        $this->get(route('two-factor.login'))->assertRedirect(route('login'));
    }

    public function test_without_it_a_wrong_or_right_password_works_as_before(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->refresh()->last_login_at);
    }

    public function test_admins_and_users_must_set_it_up_site_managers_need_not(): void
    {
        config(['auth.two_factor.roles' => ['admin', 'user']]);
        $admin = User::factory()->create();
        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Your account must use two-step sign-in');

        $admin->forceFill(['two_factor_secret' => Totp::secret(), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin->refresh())->get(route('dashboard'))->assertOk();

        // Users too; site managers (the attendance app, mobile and PIN) do not.
        $user = User::factory()->user([])->create();
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('two-factor.setup'));
        $this->assertFalse(User::factory()->siteManager([])->create()->mustUseTwoFactor());

        config(['auth.two_factor.roles' => []]);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_switching_it_off_needs_the_password(): void
    {
        $user = User::factory()->create(['two_factor_secret' => Totp::secret(), 'two_factor_recovery_codes' => ['AAAAA-BBBBB'], 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->delete(route('two-factor.disable'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue($user->refresh()->hasTwoFactor());
        $this->delete(route('two-factor.disable'), ['current_password' => 'password'])->assertRedirect(route('two-factor.setup'));
        $this->assertFalse($user->refresh()->hasTwoFactor());
    }

    public function test_new_passwords_must_be_stronger(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->from(route('profile.edit'))->put(route('password.update'), ['current_password' => 'password', 'password' => 'short1', 'password_confirmation' => 'short1'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'onlyletterslong', 'password_confirmation' => 'onlyletterslong'])
            ->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->put(route('password.update'), ['current_password' => 'password', 'password' => 'Srympex2026hr', 'password_confirmation' => 'Srympex2026hr'])
            ->assertSessionHasNoErrors();
    }

    public function test_forgot_password_says_when_the_mail_account_is_not_working(): void
    {
        $user = User::factory()->create();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 2]]);
        $this->post(route('password.email'), ['email' => $user->email])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Mail setup', session('errors')->first('email'));
    }
}
