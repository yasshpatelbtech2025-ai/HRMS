<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * What a login may do on each tab of the menu (config/navigation.php): no access, read only,
 * or read & write. The director sets this per user and per admin at Company › User access › Page
 * access; a tab the director has not set falls back to its default: for a user, no access on the
 * config access.restricted tabs and read & write on the others; for an admin, read & write on every
 * tab. The director always has every tab.
 *
 * Pages that are not on the menu belong to their section's tab: payroll.loans.store to
 * Payroll › Loan, employees.show to Employees › Employee (the section's first tab).
 */
class PageAccess
{
    public const NONE = 'none';

    public const READ = 'read';

    public const WRITE = 'write';

    public const LEVELS = [self::NONE => 'No access', self::READ => 'Read only', self::WRITE => 'Read & write'];

    /** Every tab as section => [route name => label]. */
    public static function tabs(): array
    {
        return collect(config('navigation'))->map(fn (array $tabs, string $section) => collect($tabs)
            ->mapWithKeys(fn ($label, $key) => [($key === '' ? "{$section}.index" : "{$section}.{$key}") => $label])->all())->all();
    }

    /** Pages named outside their section that still belong to one of its tabs (route pattern => tab). */
    private const TAB_OF = ['recently-deleted.*' => 'configs.recently-deleted'];

    /** The tab a route belongs to, or null for pages outside the menu sections (dashboard, profile ...). */
    public static function tabFor(string $route): ?string
    {
        foreach (self::TAB_OF as $pattern => $tab) {
            if (Str::is($pattern, $route)) {
                return $tab;
            }
        }
        $section = Str::before($route, '.');
        $tabs = self::tabs()[$section] ?? null;
        if ($tabs === null) {
            return null;
        }
        $landing = "{$section}.index";
        $match = collect(array_keys($tabs))->reject(fn ($t) => $t === $landing)
            ->filter(fn ($t) => $route === $t || str_starts_with($route, $t.'.'))
            ->sortByDesc(fn ($t) => strlen($t))->first();

        return $match ?? $landing;
    }

    /** A tab's level when the director has not set one: an admin has every tab, a user all but the restricted ones. */
    public static function default(string $tab, ?User $user = null): string
    {
        if ($user?->isAdmin()) {
            return self::WRITE;
        }

        return Str::is(config('access.restricted'), $tab) ? self::NONE : self::WRITE;
    }

    /** Whose page access is set: users' and admins' (the director always has everything). */
    public static function settable(User $user): bool
    {
        return in_array($user->role, ['user', 'admin'], true);
    }

    /** Whether $editor may set $user's page access: a user's by whoever manages access, an admin's by the director only. */
    public static function mayEditPages(User $editor, User $user): bool
    {
        return self::settable($user) && ($user->role === 'user' || $editor->isDirector());
    }

    /**
     * Deletes the director can give a user one by one (Company › User access › Page access): route => label.
     * Users otherwise never delete; admins and the director always may. Kept in the user's permissions under "grants".
     */
    public const GRANTS = ['finance.destroy' => 'Delete invoices'];

    /** Whether the login may make this delete: the director and admins always, a user when the director gave it. */
    public static function mayDelete(User $user, string $route): bool
    {
        return $user->isAdmin() || (isset(self::GRANTS[$route]) && in_array($route, (array) ($user->permissions['grants'] ?? []), true));
    }

    /** The login's level on a tab. */
    public static function levelOnTab(User $user, string $tab): string
    {
        if ($user->isDirector()) {
            return self::WRITE;
        }
        $set = $user->permissions[$tab] ?? null;

        return isset(self::LEVELS[$set]) ? $set : self::default($tab, $user);
    }

    /** The login's level on the page a route opens. */
    public static function level(User $user, string $route): string
    {
        if ($user->isAdmin()) {
            // Admin-only pages are theirs, but not the director's own ones (adminMay); then, for an admin,
            // what the director has set for their tabs.
            if (! self::adminMay($user, $route)) {
                return self::NONE;
            }
            if ($user->isDirector()) {
                return self::WRITE;
            }
        } elseif (Str::is(config('access.admin_only'), $route) || self::directorOnly($route) || Str::is(config('access.director_strict'), $route)) {
            return self::NONE;
        }
        if (Str::is(config('access.own_computer'), $route) || Str::is(config('access.everyone', []), $route)) {
            return self::WRITE;
        }
        // The site attendance app is the site managers'; anyone else marks attendance there only as far as
        // Attendance › Monthly attendance allows them.
        if (Str::is('site.*', $route) && $route !== 'site.logout') {
            return $user->isSiteManager() ? self::WRITE : self::levelOnTab($user, 'attendance.index');
        }
        $tab = self::tabFor($route);

        return $tab === null ? self::WRITE : self::levelOnTab($user, $tab);
    }

    /** Company › User access: the director's; admins only while there is no director yet (to make one). */
    public static function directorOnly(string $route): bool
    {
        return Str::is(config('access.director_only'), $route);
    }

    /** For admins and the director: the pages that are not for every one of them. */
    public static function adminMay(User $user, string $route): bool
    {
        if (self::directorOnly($route)) {
            return self::mayManageAccess($user);
        }
        if (Str::is(config('access.director_strict'), $route)) {
            return $user->isDirector();
        }
        if (Str::is(config('access.own_computer'), $route)) {
            return ! $user->isDirector();
        }

        return true;
    }

    /** Tabs the director does not set per user (they are fixed). */
    public static function fixed(string $tab): bool
    {
        return self::directorOnly($tab) || Str::is(config('access.director_strict'), $tab) || Str::is(config('access.own_computer'), $tab);
    }

    public static function mayManageAccess(User $user): bool
    {
        return $user->isDirector() || ($user->isAdmin() && ! User::where('role', 'director')->where('is_active', true)->exists());
    }

    /** A POST that only shows something (opens a letter to print) and is fine on a read-only tab. */
    public static function readsOnly(string $route): bool
    {
        return Str::is(config('access.read_posts'), $route);
    }
}
