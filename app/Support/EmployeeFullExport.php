<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employees › Full data (Excel): everything on each employee's profile, one
 * row each and a sheet per company. Identity and bank numbers are written in
 * full, as text (so a 12-digit Aadhar stays as typed in Excel). Admins only.
 */
class EmployeeFullExport
{
    /**
     * @param  Collection<int, Employee>  $employees
     */
    public static function download(Collection $employees): StreamedResponse
    {
        $employees->load(['company', 'department', 'subDepartment', 'position', 'shift', 'reportingOfficer', 'addresses', 'familyMembers', 'qualifications', 'experiences', 'salaryElements']);
        $elements = collect(config('employee.gross_elements') + config('employee.deduction_elements'))
            ->only($employees->flatMap->salaryElements->pluck('element')->unique());
        $headings = self::headings($elements->all());
        $companies = $employees->groupBy('company_id')->sortBy(fn ($staff) => mb_strtolower($staff->first()->company?->establishment_name ?? ''));
        $name = 'employees-full-data'.($companies->count() === 1 ? '-'.Str::slug($employees->first()->company?->establishment_name ?? '') : '').'-'.now()->format('Y-m-d').'.xlsx';

        Activity::record('exported', description: "{$name} ({$employees->count()} employees, numbers in full)",
            companyId: $companies->count() === 1 ? $employees->first()->company_id : null);

        return response()->streamDownload(function () use ($companies, $headings, $elements) {
            $writer = SheetImport::writer();
            $writer->openToFile('php://output');
            $bold = (new Style)->withFontBold(true);
            $used = [];

            foreach ($companies->values() as $i => $staff) {
                $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName(self::sheetName($staff->first()->company?->establishment_name ?? 'Employees', $used));
                $sheet->setSheetView((new SheetView)->withFreezeRow(2));
                $writer->addRow(new Row(array_map(fn ($h) => new StringCell($h, $bold), $headings)));

                foreach ($staff->sortBy('employee_code', SORT_NATURAL)->values() as $n => $employee) {
                    $writer->addRow(new Row(array_map(
                        fn ($value) => is_string($value) ? new StringCell($value) : Cell::fromValue($value),
                        [$n + 1, ...self::row($employee, $elements->keys()->all())],
                    )));
                }
            }

            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * @param  array<string, string>  $elements  salary element => label
     * @return list<string>
     */
    private static function headings(array $elements): array
    {
        $family = collect(config('employee.family_relations'))->flatMap(fn ($label) => ["{$label} name", "{$label} date of birth", "{$label} Aadhar no"])->all();
        $qualifications = collect(config('employee.qualification_levels'))->map(fn ($label) => Str::before($label, ' (').' (school, tenure, year, %)')->values()->all();
        $salary = collect($elements)->flatMap(fn ($label, $element) => ["{$label} per month", "{$label} per day"])->all();

        return [
            'Sl', 'Company', 'Employee code', 'Name', 'First name', 'Middle name', 'Last name', 'Gender', 'Date of birth', 'Marital status',
            'Religion', 'Caste', 'No of kids', 'Blood group', 'Health condition', 'Disabled', 'Disability', 'Email', 'Mobile no', 'Alternate mobile no', 'Country',
            'Present address', 'Permanent address',
            'Aadhar no', 'PAN no', 'Passport no', 'Driving licence no', 'UAN', 'Name as per UAN', 'ESIC IP no', 'Name as per ESIC',
            'Bank name', 'Branch address', 'Account number', 'IFSC code', 'MICR code',
            ...$family,
            'Nominee name', 'Nominee relationship', 'Nominee current address', 'Nominee permanent address',
            'Department', 'Sub department', 'Designation', 'Category (SK/SSK/USK)', 'Shift', 'Reporting officer', 'Employment type', 'Status', 'Working place',
            'Hazardous process', 'Hybrid punching', 'Date of joining', 'Date of leaving', 'Fresher / experienced', 'Date of exit (previous org)',
            'ID card assigned on', 'NFC card no',
            'Pay frequency', 'Daily rate', 'Hourly rate', 'Daily hours', 'Monthly salary calculation', 'Weekly off', 'Tax regime', 'Follows company pay basis',
            ...$salary,
            ...$qualifications,
            'Previous experience',
        ];
    }

    /**
     * @param  list<string>  $elements
     * @return list<scalar|null>
     */
    private static function row(Employee $e, array $elements): array
    {
        $date = fn ($d) => $d?->format('d-m-Y');
        $yesNo = fn (bool $v) => $v ? 'Yes' : 'No';
        $address = fn (string $type) => self::address($e->addresses->firstWhere('type', $type));
        $family = collect(config('employee.family_relations'))->keys()->flatMap(function ($relation) use ($e, $date) {
            $member = $e->familyMembers->firstWhere('relation', $relation);

            return [$member?->full_name, $date($member?->date_of_birth), $member?->aadhar_card_no];
        })->all();
        $salary = collect($elements)->flatMap(function ($element) use ($e) {
            $line = $e->salaryElements->firstWhere('element', $element);

            return [$line ? (float) $line->monthly : null, $line && (float) $line->daily ? (float) $line->daily : null];
        })->all();
        $qualifications = collect(config('employee.qualification_levels'))->keys()->map(function ($level) use ($e) {
            $q = $e->qualifications->firstWhere('level', $level);

            return $q ? collect([$q->school, $q->tenure, $q->passing_year, $q->percentage ? $q->percentage.'%' : null])->filter()->implode(', ') : null;
        })->all();

        return [
            $e->company?->establishment_name, $e->employee_code, $e->full_name, $e->first_name, $e->middle_name, $e->last_name, $e->gender?->label(), $date($e->date_of_birth),
            config('employee.marital_statuses')[$e->marital_status] ?? $e->marital_status,
            $e->religion, $e->caste, $e->no_of_kids, $e->blood_group, $e->health_condition, $yesNo($e->is_disabled), $e->disability_description,
            $e->email, $e->phone, $e->alternate_phone, $e->country,
            $address('present'), $e->permanent_address_is_present ? $address('present') : $address('permanent'),
            $e->aadhar_card_no, $e->pan_card_no, $e->passport_no, $e->driving_license_no, $e->uan_code, $e->name_as_per_uan, $e->ip_number, $e->name_as_per_esic,
            $e->bank_name, $e->branch_address, $e->account_number, $e->ifsc_code, $e->micr_code,
            ...$family,
            $e->nominee_name, $e->nominee_relationship, $address('nominee_current'), $address('nominee_permanent'),
            $e->department?->name, $e->subDepartment?->name, $e->position?->name, $e->skillCategoryLabel(), $e->shift?->name, $e->reportingOfficer?->full_name,
            $e->employment_type?->label(), $e->status?->label(), config('employee.working_places')[$e->working_place] ?? $e->working_place,
            $yesNo($e->works_on_hazardous_process), $yesNo($e->can_punch_in_hybrid_mode), $date($e->date_of_joining), $date($e->separation_date),
            config('employee.job_statuses')[$e->job_status] ?? $e->job_status, $date($e->date_of_exit_prev_org), $date($e->id_card_assigned_on), $e->nfc_card_no,
            config('employee.pay_frequencies')[$e->pay_frequency] ?? $e->pay_frequency,
            $e->daily_rate !== null ? (float) $e->daily_rate : null, $e->hourly_rate !== null ? (float) $e->hourly_rate : null, $e->daily_hour !== null ? (float) $e->daily_hour : null,
            Str::before(config('employee.monthly_salary_calculations')[$e->monthly_salary_calculation] ?? (string) $e->monthly_salary_calculation, ' —'),
            config('employee.weekdays')[$e->weekly_leave_day] ?? $e->weekly_leave_day, config('employee.tax_regimes')[$e->tax_regime] ?? $e->tax_regime,
            $yesNo((bool) $e->follows_company_basis),
            ...$salary,
            ...$qualifications,
            $e->experiences->map(fn ($x) => collect([$x->company_name, $x->designation, $x->total_years_worked ? $x->total_years_worked.' yrs' : null, $x->salary ? 'salary '.$x->salary : null, $x->reason_of_leaving])->filter()->implode(', '))->filter()->implode('; ') ?: null,
        ];
    }

    private static function address(?EmployeeAddress $address): ?string
    {
        return $address ? (collect([$address->address_line_1, $address->address_line_2, $address->village, $address->taluka, $address->district, $address->state])->filter()->implode(', ') ?: null) : null;
    }

    /**
     * An Excel sheet name: at most 31 characters, none of \ / ? * [ ] :, and unique in the file.
     *
     * @param  list<string>  $used
     */
    private static function sheetName(string $name, array &$used): string
    {
        $base = Str::limit(trim(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $name)) ?: 'Employees', 28, '');
        $sheet = $base;
        for ($n = 2; in_array(mb_strtolower($sheet), $used, true); $n++) {
            $sheet = Str::limit($base, 26, '')." {$n}";
        }
        $used[] = mb_strtolower($sheet);

        return $sheet;
    }
}
