<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The site attendance app's own sign-in: a site manager's mobile number and
 * 4-digit PIN, kept signed in on their phone. Nothing of the HRMS shows here.
 */
class SiteAuthController extends Controller
{
    /** Wrong PINs allowed per mobile number before a short wait. */
    private const ATTEMPTS = 5;

    /** Wrong PINs allowed per mobile number from anywhere, before it waits 15 minutes: guessing from many addresses gets no further. */
    private const ACCOUNT_ATTEMPTS = 10;

    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()?->isSiteManager()) {
            return redirect()->route('site.attendance');
        }

        return view('site.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['mobile' => self::mobile((string) $request->input('mobile'))]);
        $request->validate(['mobile' => ['required', 'digits:10'], 'pin' => ['required', 'digits:4']], [
            'mobile.digits' => __('Enter your 10-digit mobile number.'),
            'pin.digits' => __('The PIN is 4 digits.'),
        ], ['pin' => 'PIN']);

        $key = 'site-login:'.$request->input('mobile').'|'.$request->ip();
        $account = 'site-login-mobile:'.$request->input('mobile');
        foreach ([$key => self::ATTEMPTS, $account => self::ACCOUNT_ATTEMPTS] as $limit => $attempts) {
            if (RateLimiter::tooManyAttempts($limit, $attempts)) {
                throw ValidationException::withMessages(['pin' => __('Too many wrong PINs. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($limit)])]);
            }
        }

        $signedIn = Auth::attempt(['mobile' => $request->input('mobile'), 'password' => $request->input('pin'), 'role' => 'site', 'is_active' => true], remember: true);
        if (! $signedIn) {
            RateLimiter::hit($key, 120);
            RateLimiter::hit($account, 900);
            throw ValidationException::withMessages(['pin' => __('That mobile number and PIN don\'t match. Ask the office to check your login.')]);
        }
        RateLimiter::clear($key);
        RateLimiter::clear($account);
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->route('site.attendance');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('site.login');
    }

    /** A mobile number as its 10 digits ("+91 98765-43210" → 9876543210). */
    public static function mobile(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);

        return strlen($digits) > 10 && str_starts_with($digits, '91') ? substr($digits, -10) : $digits;
    }
}
