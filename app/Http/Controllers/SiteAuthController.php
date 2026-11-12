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
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw ValidationException::withMessages(['pin' => __('Too many wrong PINs. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $signedIn = Auth::attempt(['mobile' => $request->input('mobile'), 'password' => $request->input('pin'), 'role' => 'site', 'is_active' => true], remember: true);
        if (! $signedIn) {
            RateLimiter::hit($key, 120);
            throw ValidationException::withMessages(['pin' => __('That mobile number and PIN don\'t match. Ask the office to check your login.')]);
        }
        RateLimiter::clear($key);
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
