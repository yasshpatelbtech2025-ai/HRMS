<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role rules on every request (config/access.php):
 * - admin-only pages (by route name) are refused to users;
 * - site managers only have the site attendance app;
 * - users cannot delete anything: DELETE requests and bulk "delete"
 *   actions are refused;
 * - a deactivated account is signed out;
 * - the shared demo login cannot change its profile or password.
 */
class EnforceRoleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This account has been deactivated. Ask an admin.')]);
        }

        // The demo login is shared, so nobody may lock the others out of it.
        if ($user->is_demo && $request->routeIs('profile.update', 'password.update')) {
            return back()->with('error', __('The demo account cannot change its profile or password.'));
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        // A site manager only has the site attendance app (and signing out, their password).
        if ($user->isSiteManager() && ! $request->routeIs('site.*', 'logout', 'password.update')) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route('site.attendance');
            }
            abort(403, __('Site managers can only mark attendance.'));
        }

        $route = $request->route()?->getName();
        if ($route && $request->routeIs(...config('access.admin_only'))) {
            abort(403, __('Only admins can open this page.'));
        }

        if ($request->isMethod('DELETE') || $request->input('action') === 'delete') {
            if ($request->expectsJson()) {
                abort(403, __('Only admins can delete.'));
            }

            return back()->with('error', __('Only admins can delete. Ask an admin if something needs removing.'));
        }

        return $next($request);
    }
}
