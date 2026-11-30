<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The main menu (sidebar) items an admin has hidden at Settings › Menu, for everyone.
 * Hiding only takes the item off the menu: the page itself still opens from a link.
 * Settings is never hidden, so the menu can always be put back.
 */
class Menu
{
    /** Sections shown on the menu and their names. */
    public const SECTIONS = [
        'company' => 'Company', 'firm' => 'Firm', 'attendance' => 'Attendance', 'employees' => 'Employees', 'recruitment' => 'Recruitment', 'interview' => 'Interview', 'compliance' => 'Compliance',
        'documents' => 'Documents', 'payroll' => 'Payroll', 'finance' => 'Finance', 'reports' => 'Reports', 'configs' => 'Settings',
    ];

    /** Never hidden. */
    public const ALWAYS = 'configs';

    private const KEY = 'menu.hidden';

    /** @return list<string> hidden route names: "{section}.index" for a whole section, or a tab's route. */
    public static function hidden(): array
    {
        // Read once per request: the sidebar asks for every item.
        if (app()->bound(self::MEMO)) {
            return app(self::MEMO);
        }

        return tap(self::stored(), fn ($hidden) => app()->instance(self::MEMO, $hidden));
    }

    private const MEMO = 'menu.hidden.this-request';

    /** @return list<string> */
    private static function stored(): array
    {
        return Cache::rememberForever('app-settings:'.self::KEY, function () {
            try {
                return json_decode((string) DB::table('app_settings')->where('key', self::KEY)->value('value'), true) ?: [];
            } catch (\Illuminate\Database\QueryException) {
                return []; // before the migration has run
            }
        });
    }

    public static function isHidden(string $route): bool
    {
        return in_array($route, self::hidden(), true);
    }

    /** Whether the whole section is off the menu. */
    public static function sectionHidden(string $section): bool
    {
        return $section !== self::ALWAYS && self::isHidden("{$section}.section");
    }

    /** @param  list<string>  $routes */
    public static function hide(array $routes): void
    {
        $routes = array_values(array_unique(array_filter($routes, fn ($r) => ! str_starts_with($r, self::ALWAYS.'.'))));
        DB::table('app_settings')->updateOrInsert(['key' => self::KEY], ['value' => json_encode($routes), 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget('app-settings:'.self::KEY);
        app()->forgetInstance(self::MEMO);
    }

    /** Every section with its tabs as [route => label], in menu order. */
    public static function items(): array
    {
        return collect(self::SECTIONS)->mapWithKeys(fn ($label, $section) => [$section => [
            'label' => $label,
            'tabs' => collect(config("navigation.{$section}", []))->mapWithKeys(fn ($tab, $key) => [($key === '' ? "{$section}.index" : "{$section}.{$key}") => $tab])->all(),
        ]])->all();
    }
}
