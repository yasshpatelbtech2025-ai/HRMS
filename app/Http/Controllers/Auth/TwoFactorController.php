<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Two-step sign-in with an authenticator app (Google / Microsoft Authenticator):
 * set up and switch off on the Two-step sign-in page, and the code asked for after
 * the password at sign-in. Admins must have it (RequireTwoFactor).
 */
class TwoFactorController extends Controller
{
    /** Wrong codes allowed for one sign-in before starting again from the password. */
    private const ATTEMPTS = 5;

    public function show(Request $request): View
    {
        $user = $request->user();
        // A new secret until the first code confirms it, kept in the session meanwhile.
        if (! $user->hasTwoFactor() && ! $request->session()->has('two_factor.pending')) {
            $request->session()->put('two_factor.pending', Totp::secret());
        }
        $secret = $request->session()->get('two_factor.pending');

        return view('auth.two-factor', [
            'user' => $user,
            'secret' => $user->hasTwoFactor() ? null : $secret,
            'otpauth' => $user->hasTwoFactor() ? null : Totp::url($secret, $user->email, config('app.name', 'HRMS')),
            'recoveryCodes' => session('two_factor.codes'),
            'required' => $user->isAdmin() && config('auth.two_factor.admins'),
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $secret = $request->session()->get('two_factor.pending');
        if (! $secret || ! Totp::verify($secret, $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('That code is not right. Check the phone\'s time is set automatically and try the newest code.')]);
        }

        $codes = Totp::recoveryCodes();
        $request->user()->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => $codes, 'two_factor_confirmed_at' => now()])->save();
        $request->session()->forget('two_factor.pending');
        Activity::record('two-factor-on', userId: $request->user()->id);

        return redirect()->route('two-factor.setup')->with('two_factor.codes', $codes)->with('status', __('Two-step sign-in is on.'));
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $request->user()->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        Activity::record('two-factor-off', userId: $request->user()->id);

        return redirect()->route('two-factor.setup')->with('status', __('Two-step sign-in is off.'));
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $codes = Totp::recoveryCodes();
        $request->user()->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return redirect()->route('two-factor.setup')->with('two_factor.codes', $codes)->with('status', __('New recovery codes made; the old ones no longer work.'));
    }

    /** After the password: the code from the app (or a recovery code). */
    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.two-factor-challenge') : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login');
        }
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $key = 'two-factor:'.$user->id;
        $code = trim((string) $request->input('code'));

        $recovery = collect($user->two_factor_recovery_codes ?? [])->first(fn ($c) => hash_equals(strtoupper($c), strtoupper($code)));
        if (! $recovery && ! Totp::verify($user->two_factor_secret, $code, $user->id)) {
            RateLimiter::hit($key, 300);
            if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
                $request->session()->forget('two_factor.login');
                Activity::record('two-factor-failed', userId: $user->id);

                return redirect()->route('login')->withErrors(['email' => __('Too many wrong codes. Sign in again.')]);
            }
            throw ValidationException::withMessages(['code' => __('That code is not right. Try the newest code in the app.')]);
        }

        if ($recovery) {
            $user->forceFill(['two_factor_recovery_codes' => collect($user->two_factor_recovery_codes)->reject(fn ($c) => $c === $recovery)->values()->all()])->save();
        }
        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('two_factor.login.remember');
        $request->session()->forget('two_factor.login');
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('dashboard', absolute: false))
            ->with('status', $recovery ? __('Signed in with a recovery code. :left left.', ['left' => count($user->two_factor_recovery_codes ?? [])]) : null);
    }

    /** The account whose password was right a moment ago (10 minutes to enter the code). */
    private function pending(Request $request): ?User
    {
        $login = $request->session()->get('two_factor.login');
        if (! $login || now()->timestamp > ($login['expires'] ?? 0)) {
            return null;
        }
        $user = User::where('is_active', true)->find($login['id']);

        return $user?->hasTwoFactor() ? $user : null;
    }
}
