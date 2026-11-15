<?php

namespace App\Http\Middleware;

use App\Support\OfficeComputer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Office staff stay signed in only on an office computer: a session that reaches the HRMS
 * from anywhere else (e.g. "remember me" on another browser) is signed out.
 */
class OfficeComputerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (OfficeComputer::locks($user) && ! OfficeComputer::current($request)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => __('You can only sign in from the office computer.')]);
        }

        return $next($request);
    }
}