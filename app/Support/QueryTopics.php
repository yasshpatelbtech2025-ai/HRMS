<?php

namespace App\Support;

/**
 * What a query can be about: section › sub-section › option. Sections and sub-sections are the sidebar and its
 * tabs (config/navigation.php), so new pages show up here by themselves. The options are what part of the page
 * the query is about; for Compliance › Forms they are the forms, by act.
 */
class QueryTopics
{
    /** Sidebar sections, in the sidebar's order, with the label people know them by. */
    public const SECTIONS = [
        'dashboard' => 'Dashboard', 'company' => 'Company', 'firm' => 'Firm', 'attendance' => 'Attendance', 'employees' => 'Employees',
        'recruitment' => 'Recruitment', 'interview' => 'Interview', 'compliance' => 'Compliance', 'documents' => 'Documents', 'payroll' => 'Payroll', 'pf' => 'PF', 'finance' => 'Finance',
        'reports' => 'Reports', 'configs' => 'Settings',
    ];

    /** What part of a page a query is about. */
    public const KINDS = [
        'Amounts / calculation is wrong', 'Data is missing or wrong', 'Excel / PDF / print', 'Upload / import of a file',
        'Error message or page not opening', 'Screen layout or wording', 'Who can see or do what (access)', 'New feature or option', 'Other',
    ];

    /**
     * @return array<string, array<string, list<string>|array<string, list<string>>>> section => sub-section => options
     *                                                                                  (or act => forms for Compliance › Forms)
     */
    public static function tree(): array
    {
        $tree = [];
        foreach (self::SECTIONS as $key => $label) {
            $tabs = $key === 'dashboard' ? ['' => 'Dashboard'] : config("navigation.{$key}", ['' => $label]);
            foreach ($tabs as $tab => $tabLabel) {
                $tree[$label][$tabLabel] = $key === 'compliance' && $tab === ''
                    ? collect(config('compliance.acts'))->mapWithKeys(fn ($act) => [$act['label'] => [...array_values(array_map(fn ($f) => $f['title'], $act['forms'] ?? [])), 'All forms of this act']])
                        ->put('General', self::KINDS)->all()
                    : self::KINDS;
            }
        }
        $tree['Other'] = ['Login / password / two-factor' => self::KINDS, 'Something else' => self::KINDS];

        return $tree;
    }

    /** Whether the three choices are a path in the tree. */
    public static function valid(string $section, string $subSection, string $option): bool
    {
        $options = self::tree()[$section][$subSection] ?? null;
        if ($options === null) {
            return false;
        }
        $flat = array_is_list($options) ? $options : array_merge(...array_values($options));

        return in_array($option, $flat, true);
    }
}
