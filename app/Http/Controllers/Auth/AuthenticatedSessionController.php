<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        // Admins and users sign in only from their own office computer (Company › Office computer);
        // the password was right, so another computer is put to the director for approval.
        if (\App\Support\OfficeComputer::locks($user) && $user->device && ! \App\Support\OfficeComputer::isTheirs($user, $request)) {
            \App\Support\OfficeComputer::ask($user, $request);
            \App\Support\Activity::record('sign-in-failed', description: 'Not their office computer', userId: $user->id);
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => __('This is not your office computer. The director has been asked to approve this computer; once they do, sign in here again.')]);
        }

        // Two-step sign-in: the password was right; the code from the authenticator app comes next.
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('two_factor.login', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'expires' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
