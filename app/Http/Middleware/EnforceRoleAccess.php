<?php

namespace App\Http\Middleware;

use App\Support\PageAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role rules on every request (config/access.php):
 * - each page needs the login's access to its tab (App\Support\PageAccess), as the director
 *   has set it for each user and admin: none is refused, read only allows looking but not
 *   saving; admin-only pages are refused to users;
 * - Company › User access is the director's (admins only while there is none);
 * - site managers only have the site attendance app;
 * - users cannot delete anything: DELETE requests and bulk "delete"
 *   actions are refused;
 * - a deactivated account is signed out;
 * - the shared demo login cannot change its profile or password.
 */
class EnforceRoleAccess
{
    /**
     * Deletes staff may make on pages they can change: their own data-entry slips, such as a
     * wrong salary adjustment. Deleted rows go to Settings › Recently deleted, from where an admin can restore them.
     */
    public const STAFF_DELETES = ['payroll.adjustments.destroy'];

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

        $route = $request->route()?->getName();

        // The demo login sends no email: it would go from the firm's real mail accounts (config access.not_for_demo).
        if ($user->is_demo && $route && Str::is(config('access.not_for_demo', []), $route)) {
            if ($request->expectsJson()) {
                abort(403, __('The demo login cannot send emails.'));
            }

            return back()->with('error', __('The demo login cannot send emails.'));
        }

        // Admins and the director: not the pages that are not theirs (the director's own; others' office computers).
        if ($user->isAdmin() && $route && ! PageAccess::adminMay($user, $route)) {
            abort(403, __('This page is not for your login.'));
        }

        // A site manager only has the site attendance app (and signing out, their password).
        if ($user->isSiteManager() && ! $request->routeIs('site.*', 'logout', 'password.update')) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route('site.attendance');
            }
            abort(403, __('Site managers can only mark attendance.'));
        }

        // Each page: the login's access to its tab, users' and admins' alike (the director has every tab).
        if ($route) {
            $level = PageAccess::level($user, $route);
            if ($level === PageAccess::NONE) {
                abort(403, __('You do not have access to this page. Ask the director.'));
            }
            if ($level === PageAccess::READ && ! $request->isMethodSafe() && ! PageAccess::readsOnly($route)) {
                if ($request->expectsJson()) {
                    abort(403, __('You can only view this page.'));
                }

                return back()->with('error', __('You can only view this page, not change it. Ask the director for write access.'));
            }
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        if (($request->isMethod('DELETE') || $request->input('action') === 'delete') && ! in_array($route, self::STAFF_DELETES, true) && ! PageAccess::mayDelete($user, (string) $route)) {
            if ($request->expectsJson()) {
                abort(403, __('Only admins can delete.'));
            }

            return back()->with('error', __('Only admins can delete. Ask an admin if something needs removing.'));
        }

        return $next($request);
    }
}
