<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * What a user may do on each tab of the menu (config/navigation.php): no access, read only,
 * or read & write. The director sets this per user at Company › User access › Page access;
 * a tab the director has not set falls back to its default (config access.restricted:
 * no access; any other tab: read & write). Admins and the director have every tab.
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

    /** The tab a route belongs to, or null for pages outside the menu sections (dashboard, profile ...). */
    public static function tabFor(string $route): ?string
    {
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

    /** A tab's level when the director has not set one. */
    public static function default(string $tab): string
    {
        return Str::is(config('access.restricted'), $tab) ? self::NONE : self::WRITE;
    }

    /** The user's level on a tab. */
    public static function levelOnTab(User $user, string $tab): string
    {
        if ($user->isAdmin()) {
            return self::WRITE;
        }
        $set = $user->permissions[$tab] ?? null;

        return isset(self::LEVELS[$set]) ? $set : self::default($tab);
    }

    /** The user's level on the page a route opens. */
    public static function level(User $user, string $route): string
    {
        if ($user->isAdmin()) {
            return self::WRITE;
        }
        if (Str::is(config('access.admin_only'), $route) || self::directorOnly($route)) {
            return self::NONE;
        }
        $tab = self::tabFor($route);

        return $tab === null ? self::WRITE : self::levelOnTab($user, $tab);
    }

    /** Company › User access: the director's; admins only while there is no director yet (to make one). */
    public static function directorOnly(string $route): bool
    {
        return Str::is(config('access.director_only'), $route);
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
