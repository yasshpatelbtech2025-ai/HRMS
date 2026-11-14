<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account that must use two-step sign-in (admins and users, config auth.two_factor.roles)
 * is sent to set it up before using the HRMS. Signing out and the setup page stay open.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->mustUseTwoFactor() && ! $user->hasTwoFactor()
            && ! $request->routeIs('two-factor.*', 'logout', 'site.logout')) {
            return $request->expectsJson()
                ? response()->json(['message' => __('Set up two-step sign-in first.')], 403)
                : redirect()->route('two-factor.setup');
        }

        return $next($request);
    }
}
