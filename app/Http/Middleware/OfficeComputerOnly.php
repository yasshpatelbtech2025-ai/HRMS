<?php

namespace App\Http\Middleware;

use App\Support\OfficeComputer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admins and users work only from their own office computer (App\Support\OfficeComputer):
 * - before it is set, the only page is Company › Office computer, to set it;
 * - a session that reaches the HRMS from any other computer is signed out;
 * - on their computer, each request is their latest activity (the out time when they don't sign out).
 */
class OfficeComputerOnly
{
    /** Pages open before the office computer is set. */
    private const SETUP = ['company.office-computer', 'company.office-computer.*', 'logout', 'two-factor.*', 'password.*', 'profile.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! OfficeComputer::locks($user)) {
            return $next($request);
        }

        if (! $user->device) {
            if ($request->routeIs(...self::SETUP)) {
                return $next($request);
            }

            return $request->expectsJson()
                ? abort(403, __('Set your office computer first.'))
                : redirect()->route('company.office-computer');
        }

        if (! OfficeComputer::isTheirs($user, $request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => __('You can only use the HRMS from your office computer.')]);
        }

        OfficeComputer::seen($user);

        return $next($request);
    }
}