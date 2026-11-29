<?php

namespace App\Support;

use App\Enums\Gender;
use App\Models\Employee;
use App\Models\Firm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Employee › Letters: the firm's own letters (appointment, offer, increment, warning,
 * experience, relieving), filled in from an employee's record. Every field can be
 * changed before printing; nothing is saved. A letter in more than one language
 * keeps the English one first, with the others offered as a choice.
 *
 * Templates: resources/views/employees/letters/{letter}-{language}.blade.php
 */
class Letters
{
    public const LANGUAGES = ['en' => 'English', 'gu' => 'ગુજરાતી (Gujarati)', 'hi' => 'हिंदी (Hindi)'];

    /** Field types: text, textarea, date, number, select (options), check. */
    public const LETTERS = [
        'appointment' => [
            'title' => 'Appointment letter',
            'hint' => 'Full terms of employment, with the salary structure (Annexure-A) if you want it.',
            'languages' => ['en', 'gu', 'hi'],
            'fields' => ['date', 'lin', 'title', 'name', 'relation', 'address', 'aadhaar', 'designation', 'work_location', 'joining_date', 'salary', 'salary_words', 'annexure'],
        ],
        'appointment-lc' => [
            'title' => 'Letter (New Labour Code)',
            'hint' => 'Contract worker appointment under section 6(1)(f) of the OSH Code, 2020 and rule 10 of the Gujarat Rules, 2025: the 15 particulars, the terms and the worker\x27s acceptance.',
            'languages' => ['en'],
            'fields' => ['date', 'lin', 'licence_no', 'pf_code', 'esi_code', 'honorific', 'name', 'guardian', 'address', 'aadhaar', 'uan_esic', 'designation', 'skill', 'joining_date',
                'wages', 'other_allowance_text', 'avenue', 'social_security', 'health_checkup', 'duties', 'other_info', 'work_location', 'work_order', 'work_place', 'period_from', 'period_to'],
        ],
        'offer' => [
            'title' => 'Offer letter (one page)',
            'hint' => 'Short offer with the monthly take-home pay.',
            'languages' => ['en'],
            'fields' => ['date', 'name', 'address', 'designation', 'joining_date', 'salary', 'work_location'],
        ],
        'employment' => [
            'title' => 'Employment letter (retainer)',
            'hint' => 'One-page letter on retainer-ship basis, pay per payroll cycle including bonus.',
            'languages' => ['en', 'gu'],
            'fields' => ['date', 'name', 'address', 'designation', 'joining_date', 'salary', 'salary_words', 'work_location', 'notice_days'],
        ],
        'appointment-short' => [
            'title' => 'Appointment letter (one page)',
            'hint' => 'Short appointment letter with the gross wage per day, with the acceptance at the foot.',
            'languages' => ['hi'],
            'fields' => ['date', 'title', 'name', 'address', 'application_date', 'interview_date', 'designation', 'joining_date', 'work_location', 'daily_wage'],
        ],
        'transfer' => [
            'title' => 'Transfer letter (salary revised)',
            'hint' => 'Transfer to another site with a new take-home pay, with the employee\x27s acknowledgement.',
            'languages' => ['en'],
            'fields' => ['date', 'title', 'name', 'address', 'mobile', 'transfer_from', 'transfer_to', 'designation', 'salary', 'salary_words'],
        ],
        'transfer-same' => [
            'title' => 'Transfer letter (salary unchanged)',
            'hint' => 'Transfer to another site on the same pay, with the employee\x27s acknowledgement.',
            'languages' => ['en'],
            'fields' => ['date', 'title', 'name', 'address', 'mobile', 'transfer_from', 'transfer_to', 'designation'],
        ],
        'increment' => [
            'title' => 'Increment letter',
            'hint' => 'New take-home pay and the date it starts.',
            'languages' => ['en'],
            'fields' => ['date', 'name', 'designation', 'effective_from', 'salary', 'salary_words'],
        ],
        'warning' => [
            'title' => 'Warning letter',
            'hint' => 'Formal warning for misconduct reported by the client.',
            'languages' => ['en'],
            'fields' => ['place', 'date', 'title', 'name', 'subject', 'incident', 'incident_date'],
        ],
        'experience' => [
            'title' => 'Experience letter',
            'hint' => 'To whomsoever it may concern: joining date, site, designation and relieving date.',
            'languages' => ['en'],
            'fields' => ['date', 'title', 'name', 'pronoun', 'joining_date', 'work_location', 'designation', 'relieved_on'],
        ],
        'relieving' => [
            'title' => 'Relieving letter',
            'hint' => 'Resignation accepted, relieved from the given date.',
            'languages' => ['en'],
            'fields' => ['date', 'title', 'name', 'relieved_on', 'settled'],
        ],
    ];

    /** [label, type, hint, options] for each field. */
    public static function field(string $key): array
    {
        return match ($key) {
            'date' => ['Letter date', 'date', null],
            'lin' => ['LIN (Labour Identification Number)', 'text', null],
            'title' => ['Mr. / Ms.', 'select', null, ['Mr.' => 'Mr.', 'Ms.' => 'Ms.', 'Mrs.' => 'Mrs.']],
            'name' => ['Name', 'text', 'For a Gujarati or Hindi letter you can type the name in that script.'],
            'relation' => ['Father / husband line', 'text', 'Printed under the name, e.g. "S/o Mistry Hasmukhbhai". Leave empty to leave it out.'],
            'address' => ['Address', 'textarea', null],
            'aadhaar' => ['Aadhar No', 'text', null],
            'designation' => ['Designation', 'text', null],
            'work_location' => ['Company name and place (work location)', 'text', 'The client site, e.g. "Thermax Limited, Dahej".'],
            'joining_date' => ['Joining date', 'date', null],
            'salary' => ['Salary (take-home, Rs.)', 'number', null],
            'salary_words' => ['Salary in words', 'text', 'Filled in from the salary when left empty.'],
            'annexure' => ['Attach the salary structure (Annexure-A)', 'check', null],
            'notice_days' => ['Notice period (days)', 'number', null],
            'effective_from' => ['New salary starts from', 'date', null],
            'place' => ['Place', 'text', null],
            'subject' => ['Subject', 'text', null],
            'incident' => ['What happened', 'textarea', 'Completes the sentence "The complaint alleges that you have …".'],
            'incident_date' => ['Date it happened', 'date', null],
            'pronoun' => ['He / She', 'select', null, ['he' => 'He / his', 'she' => 'She / her']],
            'relieved_on' => ['Relieved on (last working day)', 'date', null],
            'settled' => ['Full and final settlement is cleared', 'check', null],
            'mobile' => ['Mobile number', 'text', 'Printed under the address. Leave empty to leave it out.'],
            'transfer_from' => ['Transfer with effect from', 'date', null],
            'transfer_to' => ['Transferred to (site and place)', 'text', 'e.g. "Gopin, Kamrej".'],
            'application_date' => ['Date of the application', 'date', null],
            'interview_date' => ['Date of the interview', 'date', null],
            'daily_wage' => ['Gross wage per day (Rs.)', 'number', null],
            'licence_no' => ['Contractor licence No.', 'text', null],
            'pf_code' => ['PF code', 'text', null],
            'esi_code' => ['ESI code', 'text', null],
            'honorific' => ['Shri / Smt.', 'select', null, ['Shri' => 'Shri', 'Smt.' => 'Smt.', 'Kum.' => 'Kum.']],
            'guardian' => ['Father\x27s / husband\x27s name', 'text', null],
            'uan_esic' => ['UAN / ESIC insurance No.', 'text', null],
            'skill' => ['Category of skill', 'select', null, ['' => '—', 'Unskilled' => 'Unskilled', 'Semi-skilled' => 'Semi-skilled', 'Skilled' => 'Skilled', 'Highly skilled' => 'Highly skilled']],
            'wages' => ['Wages, basic pay and DA', 'text', null],
            'other_allowance_text' => ['Other allowance (incl. accommodation)', 'text', null],
            'avenue' => ['Avenue for higher wages / position', 'text', null],
            'social_security' => ['Social security (EPFO / ESIC)', 'text', null],
            'health_checkup' => ['Health check-up', 'text', null],
            'duties' => ['Broad nature of duties', 'text', null],
            'other_info' => ['Any other information', 'text', null],
            'work_order' => ['Work order No.', 'text', null],
            'work_place' => ['Place of work (the principal employer\x27s plant at)', 'text', 'e.g. "Waghodia".'],
            'period_from' => ['Employment from', 'date', 'Leave both dates empty for the duration of the work order.'],
            'period_to' => ['Employment to', 'date', null],
        };
    }

    /** Letter (New Labour Code): the particulars of rule 10 from the employee's record. */
    private static function labourCode(Employee $employee, bool $female, ?string $husband, ?string $father): array
    {
        $daily = $employee->pay_frequency === 'daily';
        $per = $daily ? ' per day' : ' per month';
        $amount = fn (string ...$keys) => (float) $employee->salaryElements->whereIn('element', $keys)->sum(fn ($x) => (float) $x->{$daily ? 'daily' : 'monthly'});
        $basic = $amount('basic') ?: ($daily ? (float) $employee->daily_rate : 0);
        $da = $amount('da');
        $other = $employee->salaryElements->whereIn('element', config('employee.gross_salary_elements'))->whereNotIn('element', ['basic', 'da'])
            ->filter(fn ($x) => (float) $x->{$daily ? 'daily' : 'monthly'} > 0)
            ->map(fn ($x) => self::elementName($x->element).' Rs. '.self::money($x->{$daily ? 'daily' : 'monthly'}).$per)->implode(', ');

        return [
            'licence_no' => '', 'pf_code' => config('letters.pf_code'), 'esi_code' => config('letters.esi_code'),
            'honorific' => $female ? ($husband ? 'Smt.' : 'Kum.') : 'Shri',
            'guardian' => (string) ($husband ?? $father ?? ''),
            'uan_esic' => trim(((string) $employee->uan_code).($employee->ip_number ? ' / '.$employee->ip_number : ''), ' /'),
            'skill' => '',
            'wages' => $basic > 0 ? 'Basic Rs. '.self::money($basic).$per.($da > 0 ? ', DA Rs. '.self::money($da).$per : '') : '',
            'other_allowance_text' => $other ?: 'Nil',
            'avenue' => 'On the basis of performance, skill and experience',
            'social_security' => 'EPFO and ESIC benefits applicable',
            'health_checkup' => 'Pre-employment and annual, free of cost',
            'duties' => (string) $employee->position?->name,
            'other_info' => '',
            'work_order' => '',
            'work_place' => (string) ($employee->company?->city ?: $employee->company?->taluka ?: $employee->company?->district),
            'period_from' => null, 'period_to' => null,
        ];
    }

    /** "hra" → "HRA", "medical_allowance" → "Medical Allowance". */
    private static function elementName(string $element): string
    {
        return ['hra' => 'HRA', 'da' => 'DA'][$element] ?? ucwords(mb_strtolower((string) (config('employee.gross_elements')[$element] ?? str_replace('_', ' ', $element))));
    }

    /** The salary structure lines (Annexure-A), monthly amounts. */
    public const ANNEXURE = [
        'category' => 'Category',
        'uan' => 'UAN',
        'basic_da' => 'Basic + DA',
        'hra' => 'HRA',
        'other_allowance' => 'Other allowance',
        'bonus' => 'Bonus',
        'pf' => 'Employee PF Contribution (12%)',
        'pt' => 'Professional Tax',
        'esic' => 'ESIC',
    ];

    public const EARNINGS = ['basic_da', 'hra', 'other_allowance', 'bonus'];

    public const DEDUCTIONS = ['pf', 'pt', 'esic'];

    public static function exists(string $letter, string $language = 'en'): bool
    {
        return in_array($language, self::LETTERS[$letter]['languages'] ?? [], true);
    }

    /** What the letter starts with for this employee. */
    public static function defaults(Employee $employee, string $letter): array
    {
        $employee->loadMissing(['company', 'position', 'addresses', 'familyMembers', 'salaryElements']);
        $female = $employee->gender === Gender::Female;
        $father = $employee->familyMembers->firstWhere('relation', 'father')?->full_name;
        $husband = $employee->familyMembers->firstWhere('relation', 'husband')?->full_name;
        $address = $employee->address('present') ?? $employee->address('permanent');
        $structure = self::structure($employee);

        $values = [
            'date' => today()->format('Y-m-d'),
            'lin' => config('letters.lin'),
            'title' => $female ? 'Ms.' : 'Mr.',
            'name' => $employee->full_name,
            'relation' => $husband ? "W/o {$husband}" : ($father ? ($female ? 'D/o ' : 'S/o ').$father : ''),
            'address' => $address ? collect([$address->address_line_1, $address->address_line_2, $address->village, $address->city, $address->taluka, $address->district, $address->state])->filter()->unique()->implode(",\n") : '',
            'aadhaar' => (string) $employee->aadhar_card_no,
            'designation' => (string) $employee->position?->name,
            'work_location' => self::site($employee),
            'joining_date' => $employee->date_of_joining?->format('Y-m-d'),
            'salary' => $structure['net'] ?: null,
            'salary_words' => '',
            'annexure' => $structure['net'] > 0,
            'notice_days' => $letter === 'employment' ? 15 : 30,
            'effective_from' => today()->startOfMonth()->format('Y-m-d'),
            'place' => $employee->company?->city ?: $employee->company?->district ?: 'Bharuch',
            'subject' => 'Warning Letter for Misconduct',
            'incident' => 'engaged in a physical spat with a worker',
            'incident_date' => today()->subDay()->format('Y-m-d'),
            'pronoun' => $female ? 'she' : 'he',
            'relieved_on' => $employee->separation_date?->format('Y-m-d'),
            'settled' => true,
            'mobile' => (string) $employee->phone,
            'transfer_from' => today()->addMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
            'transfer_to' => '',
            'application_date' => $employee->date_of_joining?->subDays(7)->format('Y-m-d'),
            'interview_date' => $employee->date_of_joining?->subDays(5)->format('Y-m-d'),
            'daily_wage' => (float) $employee->daily_rate > 0 ? round((float) $employee->daily_rate) : (self::gross($structure['lines']) > 0 ? round(self::gross($structure['lines']) / 26) : null),
        ];

        if ($letter === 'appointment-lc') {
            $values += self::labourCode($employee, $female, $husband, $father);
        }

        return array_intersect_key($values, array_flip(self::LETTERS[$letter]['fields'])) + ($letter === 'appointment' ? $structure['lines'] : []);
    }

    /**
     * Annexure-A from the employee's salary elements: Basic + DA, HRA, other gross
     * allowances and bonus; PF, PT and ESIC as payroll deducts them for the site,
     * as a starting point to check.
     */
    public static function structure(Employee $employee): array
    {
        $elements = $employee->salaryElements->mapWithKeys(fn ($e) => [$e->element => (float) $e->monthly]);
        $basicDa = ($elements['basic'] ?? 0) + ($elements['da'] ?? 0);
        $hra = $elements['hra'] ?? 0;
        $other = collect(config('employee.gross_salary_elements'))->reject(fn ($e) => in_array($e, ['basic', 'da', 'hra'], true))->sum(fn ($e) => $elements[$e] ?? 0);
        $bonus = ($elements['bonus_amount'] ?? 0) + ($elements['basic'] ?? 0) * ($elements['bonus'] ?? 0) / 100;
        $gross = $basicDa + $hra + $other;
        // As payroll deducts them for the site (Configs › Payroll): PF on basic or gross up to the PF wage
        // ceiling; ESIC on basic or gross, when those ESI wages (wage register) or the gross are ₹21,000 or less;
        // PT by the site's state.
        $setting = \App\Models\PayrollSetting::firstOrNew(['company_id' => $employee->company_id]);
        $month = today()->toImmutable()->startOfMonth();
        $pf = round(min($setting->pf_effect_on === 'gross' ? $gross : $basicDa, \App\Services\Payroll\PayrollCalculator::pfWageCeiling($month)) * 0.12);
        $pt = \App\Support\ProfessionalTax::for($employee->company?->state ?: 'Gujarat', $gross, $month, $employee->gender?->value);
        $esiWages = $setting->esi_effect_on === 'basic' ? $basicDa : $gross;
        $register = $setting->usesWageRegister() || $employee->pay_frequency === 'daily';
        $esic = $gross > 0 && ($register ? $esiWages : $gross) <= 21000 ? ($register ? round($esiWages * 0.0075) : ceil($esiWages * 0.0075)) : 0;
        $lines = [
            'category' => '', 'uan' => (string) $employee->uan_code,
            'basic_da' => round($basicDa), 'hra' => round($hra), 'other_allowance' => round($other), 'bonus' => round($bonus),
            'pf' => $pf, 'pt' => $pt, 'esic' => $esic,
        ];

        return ['lines' => $lines, 'net' => $gross > 0 ? self::net($lines) : 0];
    }

    public static function gross(array $lines): float
    {
        return array_sum(array_map(fn ($k) => (float) ($lines[$k] ?? 0), self::EARNINGS));
    }

    public static function deductions(array $lines): float
    {
        return array_sum(array_map(fn ($k) => (float) ($lines[$k] ?? 0), self::DEDUCTIONS));
    }

    public static function net(array $lines): float
    {
        return self::gross($lines) - self::deductions($lines);
    }

    /** "Thermax Dahej - TOESL" → "Thermax Dahej": the client site without the contract tag. */
    public static function site(Employee $employee): string
    {
        $name = trim(preg_replace('/\s+-\s+[A-Z]{2,6}$/', '', (string) $employee->company?->establishment_name));
        $city = $employee->company?->city;

        return $city && ! str_contains(strtolower($name), strtolower($city)) ? "{$name}, {$city}" : $name;
    }

    /** Dates as the letters write them. */
    public static function date(?string $value, string $style = 'long'): string
    {
        if (! $value) {
            return '';
        }
        $date = CarbonImmutable::parse($value);

        return match ($style) {
            'ordinal' => $date->format('jS F, Y'),      // 29th November, 2025
            'ordinal-short' => $date->format('jS F Y'), // 16th June 2026
            'numeric' => $date->format('d/m/Y'),        // 18/06/2026
            'dashed' => $date->format('d-F-Y'),         // 19-June-2024
            default => $date->format('d F Y'),          // 11 June 2026
        };
    }

    /** The rupee figure in the letter text: whole rupees (Indian grouping if asked), or empty when not filled in. */
    public static function rupees(float|int|string|null $amount, bool $grouped = false): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }

        return $grouped ? self::money($amount) : (string) (int) round((float) $amount);
    }

    /**
     * A blank letter: every place to fill in left empty (to write in by hand or type on the
     * page), except what is the same on every letter (LIN, notice period, settlement line).
     */
    public static function blank(string $letter, bool $annexure = false): array
    {
        $fields = self::LETTERS[$letter]['fields'];
        $values = array_fill_keys($fields, '');
        $values = array_replace($values, array_intersect_key([
            'lin' => config('letters.lin'), 'pf_code' => config('letters.pf_code'), 'esi_code' => config('letters.esi_code'), 'notice_days' => 15, 'settled' => true, 'annexure' => $annexure,
            'subject' => 'Warning Letter for Misconduct',
        ], $values));

        return $letter === 'appointment' ? $values + array_fill_keys(array_keys(self::ANNEXURE), '') : $values;
    }

    public static function money(float|int|string|null $amount): string
    {
        $amount = (int) round((float) $amount);
        $digits = (string) abs($amount);
        // Indian grouping: 12,34,567
        $last3 = substr($digits, -3);
        $rest = substr($digits, 0, -3);
        $grouped = $rest === '' ? $last3 : preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3;

        return ($amount < 0 ? '-' : '').$grouped;
    }

    /** Rupees in words, Indian system (crore, lakh, thousand, hundred), in the letter's language. */
    public static function words(float|int|string|null $amount, string $language = 'en'): string
    {
        $n = (int) round((float) $amount);
        if ($n <= 0) {
            return '';
        }
        $units = self::UNITS[$language];
        $parts = [];
        foreach ([[10000000, 'crore'], [100000, 'lakh'], [1000, 'thousand'], [100, 'hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $parts[] = self::upTo99(intdiv($n, $size), $language).' '.$units[$name];
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = self::upTo99($n, $language);
        }

        return implode(' ', $parts).' '.$units['only'];
    }

    private static function upTo99(int $n, string $language): string
    {
        if ($n > 99) { // more than 99 crore
            return self::words($n, $language);
        }
        if ($language !== 'en') {
            return self::NUMBERS[$language][$n];
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        return $n < 20 ? $ones[$n] : trim($tens[intdiv($n, 10)].' '.$ones[$n % 10]);
    }

    private const UNITS = [
        'en' => ['crore' => 'Crore', 'lakh' => 'Lakh', 'thousand' => 'Thousand', 'hundred' => 'Hundred', 'only' => 'Only'],
        'gu' => ['crore' => 'કરોડ', 'lakh' => 'લાખ', 'thousand' => 'હજાર', 'hundred' => 'સો', 'only' => 'માત્ર'],
        'hi' => ['crore' => 'करोड़', 'lakh' => 'लाख', 'thousand' => 'हजार', 'hundred' => 'सौ', 'only' => 'मात्र'],
    ];

    private const NUMBERS = [
        'gu' => ['', 'એક', 'બે', 'ત્રણ', 'ચાર', 'પાંચ', 'છ', 'સાત', 'આઠ', 'નવ', 'દસ',
            'અગિયાર', 'બાર', 'તેર', 'ચૌદ', 'પંદર', 'સોળ', 'સત્તર', 'અઢાર', 'ઓગણીસ', 'વીસ',
            'એકવીસ', 'બાવીસ', 'ત્રેવીસ', 'ચોવીસ', 'પચ્ચીસ', 'છવ્વીસ', 'સત્તાવીસ', 'અઠ્ઠાવીસ', 'ઓગણત્રીસ', 'ત્રીસ',
            'એકત્રીસ', 'બત્રીસ', 'તેત્રીસ', 'ચોત્રીસ', 'પાંત્રીસ', 'છત્રીસ', 'સાડત્રીસ', 'આડત્રીસ', 'ઓગણચાલીસ', 'ચાલીસ',
            'એકતાલીસ', 'બેતાલીસ', 'તેતાલીસ', 'ચુંમાલીસ', 'પિસ્તાલીસ', 'છેતાલીસ', 'સુડતાલીસ', 'અડતાલીસ', 'ઓગણપચાસ', 'પચાસ',
            'એકાવન', 'બાવન', 'ત્રેપન', 'ચોપન', 'પંચાવન', 'છપ્પન', 'સત્તાવન', 'અઠ્ઠાવન', 'ઓગણસાઠ', 'સાઠ',
            'એકસઠ', 'બાસઠ', 'ત્રેસઠ', 'ચોસઠ', 'પાંસઠ', 'છાસઠ', 'સડસઠ', 'અડસઠ', 'ઓગણસિત્તેર', 'સિત્તેર',
            'એકોતેર', 'બોતેર', 'તોતેર', 'ચુમોતેર', 'પંચોતેર', 'છોતેર', 'સિત્યોતેર', 'ઇઠ્યોતેર', 'ઓગણએંસી', 'એંસી',
            'એક્યાસી', 'બ્યાસી', 'ત્યાસી', 'ચોર્યાસી', 'પંચાસી', 'છ્યાસી', 'સિત્યાસી', 'ઇઠ્યાસી', 'નેવ્યાસી', 'નેવું',
            'એકાણું', 'બાણું', 'ત્રાણું', 'ચોરાણું', 'પંચાણું', 'છન્નું', 'સત્તાણું', 'અઠ્ઠાણું', 'નવ્વાણું'],
        'hi' => ['', 'एक', 'दो', 'तीन', 'चार', 'पांच', 'छह', 'सात', 'आठ', 'नौ', 'दस',
            'ग्यारह', 'बारह', 'तेरह', 'चौदह', 'पंद्रह', 'सोलह', 'सत्रह', 'अठारह', 'उन्नीस', 'बीस',
            'इक्कीस', 'बाईस', 'तेईस', 'चौबीस', 'पच्चीस', 'छब्बीस', 'सत्ताईस', 'अट्ठाईस', 'उनतीस', 'तीस',
            'इकतीस', 'बत्तीस', 'तैंतीस', 'चौंतीस', 'पैंतीस', 'छत्तीस', 'सैंतीस', 'अड़तीस', 'उनतालीस', 'चालीस',
            'इकतालीस', 'बयालीस', 'तैंतालीस', 'चवालीस', 'पैंतालीस', 'छियालीस', 'सैंतालीस', 'अड़तालीस', 'उनचास', 'पचास',
            'इक्यावन', 'बावन', 'तिरपन', 'चौवन', 'पचपन', 'छप्पन', 'सत्तावन', 'अट्ठावन', 'उनसठ', 'साठ',
            'इकसठ', 'बासठ', 'तिरसठ', 'चौंसठ', 'पैंसठ', 'छियासठ', 'सड़सठ', 'अड़सठ', 'उनहत्तर', 'सत्तर',
            'इकहत्तर', 'बहत्तर', 'तिहत्तर', 'चौहत्तर', 'पचहत्तर', 'छिहत्तर', 'सतहत्तर', 'अठहत्तर', 'उन्यासी', 'अस्सी',
            'इक्यासी', 'बयासी', 'तिरासी', 'चौरासी', 'पचासी', 'छियासी', 'सत्तासी', 'अट्ठासी', 'नवासी', 'नब्बे',
            'इक्यानवे', 'बानवे', 'तिरानवे', 'चौरानवे', 'पचानवे', 'छियानवे', 'सत्तानवे', 'अट्ठानवे', 'निन्यानवे'],
    ];

    /** The firm's logo and stamp/signature as inline images (null when not uploaded). */
    public static function images(?Firm $firm): array
    {
        $disk = Storage::disk(config('filesystems.employee_files'));
        $inline = function (?string $path) use ($disk) {
            return $path && $disk->exists($path) ? 'data:'.($disk->mimeType($path) ?: 'image/png').';base64,'.base64_encode($disk->get($path)) : null;
        };
        $stamp = null;
        // Not for the shared demo login (Firm::signsFor).
        foreach (Firm::signsFor(Auth::user()) ? ['stamp_signature_path', 'signature_path', 'stamp_path'] : [] as $column) {
            if ($stamp = $inline($firm?->{$column})) {
                break;
            }
        }

        return ['logo' => $inline($firm?->logo_path), 'stamp' => $stamp];
    }
}
