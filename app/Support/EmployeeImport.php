<?php

namespace App\Support;

use App\Enums\Gender;
use App\Models\Company;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Import Employees (Excel)" template and the reading of a filled-in
 * sheet into Add employee form data for one company.
 *
 * The layout is the client master sheet HR keeps (GHCL's): one "Name"
 * column, DOB / DOJ in any usual date format, M / F for gender, one cell
 * per address. Columns may be in any order, and other columns (Sr No,
 * Grade, Age…) are ignored. The older template's headings (First Name,
 * Last Name…) are still read.
 */
class EmployeeImport
{
    /**
     * Field => the column's names: the first is the template heading
     * (* = required), the others are also recognised.
     */
    public const COLUMNS = [
        'sr_no' => ['SR No', 'Sl', 'Sl No', 'Sr'],
        'employee_code' => ['EMP Code', 'Employee Code', 'Emp ID', 'Employee ID'],
        'name' => ['Name *', 'Employee Name', 'Full Name'],
        'first_name' => ['First Name'],
        'middle_name' => ['Middle Name'],
        'last_name' => ['Last Name', 'Surname'],
        'guardian_name' => ['Guardian Name', 'Father Name', "Father's Name", 'Father / Husband Name'],
        'gender' => ['Gender *', 'Sex'],
        'date_of_birth' => ['DOB *', 'Date of Birth', 'Birth Date'],
        'date_of_joining' => ['DOJ *', 'Joining Date', 'Date of Joining'],
        'aadhar_card_no' => ['Aadhar No *', 'Aadhar Card No', 'Aadhaar No', 'Aadhar', 'Aadhaar'],
        'pan_card_no' => ['PAN *', 'PAN No', 'PAN Card No'],
        'uan_code' => ['UAN *', 'UAN No'],
        'ip_number' => ['ESIC *', 'ESIC No', 'ESI No', 'IP Number'],
        'permanent_address' => ['Permanent Address'],
        'present_address' => ['Local Address', 'Present Address', 'Current Address'],
        'account_number' => ['Account *', 'Account Number', 'Account No', 'Bank Account No'],
        'ifsc_code' => ['IFSC *', 'IFSC Code'],
        'bank_name' => ['Bank Name *', 'Bank'],
        'branch_address' => ['Branch Address'],
        'micr_code' => ['MICR Code'],
        'designation' => ['Designation', 'Position'],
        'skill_category' => ['Category (SK/SSK/USK)', 'Category', 'Skill Category', 'Skill'],
        'department' => ['Department'],
        'phone' => ['Personal Contact Number *', 'Parsonal Contact Number', 'Contact Number', 'Mobile', 'Mobile No', 'Phone'],
        'alternate_phone' => ['Emergency Contact', 'Alternate Phone', 'Alternate Number'],
        'email' => ['Email', 'Email ID', 'E-mail'],
        'marital_status' => ['Marital Status'],
        'separation_date' => ['DOL', 'Date of Leaving', 'Leaving Date'],
        'blood_group' => ['Blood Group'],
        'nominee_name' => ['Nominee', 'Nominee Name'],
        'nominee_relationship' => ['Nominee Relation', 'Nominee Relationship'],
        'pay_frequency' => ['Pay frequency'],
        'basic_monthly' => ['Basic'],
        'hourly_rate' => ['Hourly rate'],
    ];

    /** Columns left out of the template (the older layout and salary, still read when present). */
    private const NOT_IN_TEMPLATE = ['first_name', 'middle_name', 'last_name', 'branch_address', 'micr_code', 'pay_frequency', 'basic_monthly', 'hourly_rate'];

    /** Notes on values left out while reading (see read()). */
    public array $notes = [];

    public function __construct(private Company $company) {}

    /**
     * An .xlsx with the column headings on the first sheet and, on a second
     * "Lists" sheet, the values accepted for each choice column.
     */
    public function template(): StreamedResponse
    {
        $lists = $this->lists();
        $headings = array_column(array_diff_key(self::COLUMNS, array_flip(self::NOT_IN_TEMPLATE)), 0);

        return response()->streamDownload(function () use ($lists, $headings) {
            $writer = SheetImport::writer();
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Employees');
            $writer->addRow(Row::fromValues($headings));

            $writer->addNewSheetAndMakeItCurrent()->setName('Lists');
            $writer->addRow(TableExport::row(array_keys($lists)));
            $longest = max(array_map('count', $lists));

            for ($i = 0; $i < $longest; $i++) {
                $writer->addRow(TableExport::row(array_map(fn ($values) => $values[$i] ?? '', array_values($lists))));
            }

            $writer->close();
        }, 'employees-'.Str::slug($this->company->establishment_name).'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Read the sheet into one array of form data per non-empty row, keyed
     * by spreadsheet row number. An email on several rows (a supervisor's,
     * say) or already on another employee isn't the employee's own, so it
     * is left out and noted in $notes.
     *
     * @return array<int, array<string, mixed>>
     */
    public function read(string $path, string $extension): array
    {
        $fields = array_keys(self::COLUMNS);
        $sheet = SheetImport::sheets($path, $extension, array_values(self::COLUMNS), firstOnly: true, detect: ['name', 'first name', 'employee name', 'full name'])[0] ?? null;
        $rows = collect($sheet['rows'] ?? [])->map(fn (array $row) => $this->toFormData(array_combine($fields, array_values($row))));

        $emails = $rows->pluck('email')->filter()->map(fn ($email) => mb_strtolower($email));
        $shared = $emails->countBy()->filter(fn ($count) => $count > 1)->keys();
        $taken = Employee::withoutGlobalScopes()->whereIn('email', $emails->unique()->all())->pluck('email')->map(fn ($email) => mb_strtolower($email));
        $dropped = $shared->merge($taken)->unique();

        if ($dropped->isNotEmpty()) {
            $rows = $rows->map(fn (array $data) => $dropped->contains(mb_strtolower((string) $data['email'])) ? ['email' => null] + $data : $data);
            $this->notes[] = __('Left out email :emails: it is on more than one row or another employee already has it.', ['emails' => $dropped->implode(', ')]);
        }

        return $rows->all();
    }

    /**
     * @param  array<string, string>  $row  field => cell text
     * @return array<string, mixed>
     */
    private function toFormData(array $row): array
    {
        $value = fn (string $field) => ($row[$field] ?? '') === '' ? null : $row[$field];
        $digits = fn (?string $text) => $text === null ? null : preg_replace('/\D/', '', $text);
        // "8140843290/7359141018": the first number.
        $phone = fn (?string $text) => $text === null ? null : (preg_match('/\d[\d\s-]{6,}\d/', $text, $m) ? preg_replace('/\D/', '', $m[0]) : $text);
        $lookup = fn (array $options, ?string $text) => $text === null ? null
            : (collect($options)->search(fn ($label, $key) => in_array(mb_strtolower($text), [mb_strtolower($label), mb_strtolower((string) $key)], true)) ?: $text);

        [$first, $middle, $last] = $this->splitName($value('name'));
        $permanent = $value('permanent_address');
        $present = $value('present_address') ?? $permanent;
        $guardian = $value('guardian_name');

        return [
            'company_id' => $this->company->id,
            'employee_code' => $value('employee_code'),
            'first_name' => $value('first_name') ?? $first,
            'middle_name' => $value('first_name') ? $value('middle_name') : ($middle ?? $value('middle_name')),
            'last_name' => $value('last_name') ?? $last,
            'gender' => $this->gender($value('gender')),
            'email' => $value('email') ? mb_strtolower($value('email')) : null,
            'phone' => $phone($value('phone')),
            'alternate_phone' => $phone($value('alternate_phone')),
            'date_of_birth' => self::date($value('date_of_birth')),
            'date_of_joining' => self::date($value('date_of_joining')),
            'separation_date' => self::date($value('separation_date')),
            'marital_status' => $this->maritalStatus($value('marital_status')),
            'country' => 'India',
            'blood_group' => $value('blood_group') ? strtoupper(str_ireplace(['ve', ' '], '', $value('blood_group'))) : null,
            'aadhar_card_no' => $digits($value('aadhar_card_no')),
            'pan_card_no' => $value('pan_card_no') ? strtoupper(str_replace(' ', '', $value('pan_card_no'))) : null,
            'uan_code' => $digits($value('uan_code')),
            'ip_number' => $value('ip_number') ? str_replace(' ', '', $value('ip_number')) : null,
            'nominee_name' => $value('nominee_name'),
            'nominee_relationship' => $value('nominee_relationship') ? Str::title($value('nominee_relationship')) : null,
            'bank_name' => $value('bank_name'),
            'branch_address' => $value('branch_address'),
            'account_number' => $digits($value('account_number')),
            'ifsc_code' => $value('ifsc_code') ? strtoupper(str_replace(' ', '', $value('ifsc_code'))) : null,
            'micr_code' => $value('micr_code'),
            'designation' => $value('designation'),
            'skill_category' => self::skillCategory($value('skill_category')),
            'department' => $value('department'),
            'addresses' => array_filter([
                'present' => $present ? ['address_line_1' => $present] : null,
                'permanent' => $permanent ? ['address_line_1' => $permanent] : null,
            ]),
            'permanent_address_is_present' => $permanent !== null && $permanent === $present,
            'family' => $guardian ? ['father' => ['full_name' => $guardian]] : [],
            'pay_frequency' => $lookup(config('employee.pay_frequencies'), $value('pay_frequency')),
            'salary' => $value('basic_monthly') ? ['basic' => ['monthly' => $value('basic_monthly')]] : [],
            'hourly_rate' => $value('hourly_rate'),
            'tax_regime' => 'new',
            'is_disabled' => false,
        ];
    }

    /**
     * "Mer Rameshbhai Arjanbhai" → first, middle, last word(s), as written.
     *
     * @return array{?string, ?string, ?string}
     */
    private function splitName(?string $name): array
    {
        $words = $name === null ? [] : preg_split('/\s+/u', trim($name));

        return match (count($words)) {
            0 => [null, null, null],
            1 => [$words[0], null, null],
            default => [$words[0], count($words) > 2 ? implode(' ', array_slice($words, 1, -1)) : null, end($words)],
        };
    }

    private function gender(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        foreach (Gender::cases() as $gender) {
            if (in_array(mb_strtolower($text), [$gender->value, mb_strtolower($gender->label()), $gender->value[0]], true)) {
                return $gender->value;
            }
        }

        return $text;
    }

    /** M / Married, U / Unmarried / Single, D, W… */
    private function maritalStatus(?string $text): ?string
    {
        $key = $text === null ? null : mb_strtolower(trim($text));

        return match (true) {
            $key === null => null,
            in_array($key, ['m', 'married'], true) => 'married',
            in_array($key, ['u', 's', 'unmarried', 'single'], true) => 'single',
            in_array($key, ['d', 'divorced'], true) => 'divorced',
            in_array($key, ['w', 'widow', 'widower', 'widowed'], true) => 'widowed',
            default => $key,
        };
    }

    /**
     * A date as Y-m-d from the usual ways it is typed: 14/05/1976,
     * 14-05-1976, 22-03-'2000, 1982-12-12. Anything else is passed on
     * as it is, for validation to report.
     */
    public static function date(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $clean = trim(str_replace(["'", ' 00:00'], '', $text));

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'd/m/y', 'd-m-y', 'Y-m-d H:i'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $clean);
            } catch (\Throwable) {
                continue;
            }
            if ($date && $date->format($format) === $clean) {
                return $date->toDateString();
            }
        }

        return $text;
    }

    /**
     * @return array<string, list<string>> heading => accepted values
     */
    private function lists(): array
    {
        return [
            'Gender' => ['M', 'F', ...array_map(fn ($g) => $g->label(), Gender::cases())],
            'Marital Status' => ['M (Married)', 'U (Unmarried)', ...array_values(config('employee.marital_statuses'))],
            'Blood Group' => config('employee.blood_groups'),
            'Dates' => ['DD/MM/YYYY', 'YYYY-MM-DD'],
        ];
    }

    /** A category as typed (SK, Skilled, semi skilled, USK, unskilled …) as its code; null when it is none of them. */
    public static function skillCategory(?string $text): ?string
    {
        $t = preg_replace('/[^a-z]/', '', mb_strtolower((string) $text));

        return match (true) {
            $t === '' => null,
            in_array($t, ['ssk', 'semiskilled', 'semi'], true) => 'SSK',
            in_array($t, ['usk', 'unskilled', 'us'], true) => 'USK',
            in_array($t, ['sk', 'skilled', 's'], true) => 'SK',
            default => null,
        };
    }
}
