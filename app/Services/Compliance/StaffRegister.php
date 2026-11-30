<?php

namespace App\Services\Compliance;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Services\Attendance\MonthlyAttendance;
use App\Services\Payroll\PayrollCalculator;
use App\Support\PayCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One row per employee of a company for a month, with everything the
 * state registers (Gujarat and MP sets) print: identity, job, bank, the
 * month's attendance, wage rates, and the payslip's earnings, deductions
 * and employer share. The forms pick their columns from these rows.
 */
class StaffRegister
{
    /** Payslip deduction keys counted as statutory; the rest are "other". */
    private const STATUTORY = ['pf', 'esi', 'pt', 'lwf', 'vpf', 'tds'];

    public function __construct(private MonthlyAttendance $attendance) {}

    /**
     * @return array{month: CarbonImmutable, sheet: ?SalarySheet, rows: Collection<int, array<string, mixed>>, grid: array}
     */
    public function for(Company $company, CarbonImmutable $month, bool $everyone = false): array
    {
        // The registers follow the company's pay cycle, as attendance and the salary do: October on 23–22 is 23 Sep – 22 Oct.
        [$first, $last] = PayCycle::range($company->id, $month);
        $employees = Employee::where('company_id', $company->id)
            ->with(['position', 'department', 'subDepartment', 'familyMembers', 'addresses', 'qualifications', 'salaryElements', 'shift'])
            ->when(! $everyone, fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $last))
                ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $first)))
            ->orderBy('employee_code')->get();

        $sheet = SalarySheet::where('company_id', $company->id)->whereDate('month', $month)->first();
        $payslips = $sheet ? $sheet->payslips()->get()->keyBy('employee_id') : collect();
        $grid = $this->attendance->forRange($employees, $first, $last);
        $dates = collect(range(0, (int) $first->diffInDays($last)))->map(fn (int $i) => $first->addDays($i));

        $rows = $employees->values()->map(fn (Employee $e, int $i) => ['days_in_month' => $dates->count()]
            + $this->row($e, $i + 1, $month, $payslips->get($e->id), $grid[$e->id] ?? null, $sheet));

        return ['month' => $month, 'sheet' => $sheet, 'rows' => $rows, 'grid' => $grid, 'dates' => $dates, 'first' => $first, 'last' => $last,
            'cycleLabel' => $first->day === 1 ? $month->format('F Y') : $month->format('F Y').' ('.$first->format('d M').' – '.$last->format('d M Y').')'];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * The employee's gross rate of wage as per the salary structure (Form 14's wage rate, also on Form 15): per month,
     * or per day for daily wages. Basic + DA, HRA, conveyance, special, washing, leave, other gross elements and bonus.
     *
     * @return array{total: float, per: string}
     */
    public static function wageRate(Employee $e): array
    {
        $daily = $e->pay_frequency === 'daily';
        $column = $daily ? 'daily' : 'monthly';
        $gross = $e->salaryElements->whereIn('element', config('employee.gross_salary_elements'));
        $flatDaily = $daily && $gross->isEmpty() ? (float) $e->daily_rate : 0.0;
        $element = fn (string $key) => (float) ($e->salaryElements->firstWhere('element', $key)?->{$column} ?? ($key === 'basic' ? $flatDaily : 0));
        $named = ['basic', 'da', 'hra', 'conveyance', 'special_allowance', 'washing_allowance', 'leave', 'bonus_amount', 'bonus'];
        $other = $gross->whereNotIn('element', $named)->sum(fn ($x) => (float) $x->{$column});
        $bonus = $element('bonus_amount') + $element('basic') * (float) ($e->salaryElements->firstWhere('element', 'bonus')?->monthly ?? 0) / 100;

        return [
            'total' => round($element('basic') + $element('da') + $element('hra') + $element('conveyance') + $element('special_allowance') + $element('washing_allowance') + $element('leave') + $other + $bonus, 2),
            'per' => $daily ? 'per day' : 'per month',
        ];
    }

    private function row(Employee $e, int $sr, CarbonImmutable $month, ?Payslip $p, ?array $grid, ?SalarySheet $sheet): array
    {
        $family = $e->familyMembers->keyBy('relation');
        $address = fn (string $type) => ComplianceForms::address($e->address($type));
        $present = $address('present') ?: $address('permanent');
        $permanent = $e->permanent_address_is_present ? $present : ($address('permanent') ?: $present);
        $daily = $e->pay_frequency === 'daily';
        // A daily-rated employee without a salary breakdown is paid their daily rate as basic.
        $flatDaily = $daily && $e->salaryElements->whereIn('element', config('employee.gross_salary_elements'))->isEmpty() ? (float) $e->daily_rate : 0.0;
        $element = fn (string $key) => (float) ($e->salaryElements->firstWhere('element', $key)?->{$daily ? 'daily' : 'monthly'} ?? ($key === 'basic' ? $flatDaily : 0));
        $named = ['basic', 'da', 'hra', 'conveyance', 'special_allowance', 'washing_allowance', 'leave', 'bonus_amount', 'bonus'];
        $otherRate = $e->salaryElements->whereIn('element', config('employee.gross_salary_elements'))->whereNotIn('element', $named)
            ->sum(fn ($x) => (float) $x->{$daily ? 'daily' : 'monthly'});
        $bonusRate = $element('bonus_amount') + $element('basic') * (float) ($e->salaryElements->firstWhere('element', 'bonus')?->monthly ?? 0) / 100;

        $earn = fn (string ...$keys) => $p ? round(collect($p->earnings)->filter(fn ($l) => in_array(explode(':', $l['key'])[0], $keys, true))->sum('amount'), 2) : null;
        $deduct = fn (string ...$keys) => $p ? round(collect($p->deductions)->filter(fn ($l) => in_array(explode(':', $l['key'])[0], $keys, true))->sum('amount'), 2) : null;
        $employer = fn (string ...$keys) => $p ? round(collect($p->employer)->whereIn('key', $keys)->sum('amount'), 2) : null;
        $known = ['basic', 'da', 'hra', 'conveyance', 'special_allowance', 'washing_allowance', 'leave', 'bonus_amount', 'bonus', 'overtime', 'ph_wages', 'round_off'];

        $t = $grid['totals'] ?? [];
        $a = $p?->attendance;
        $present_days = $a ? $a['present'] + $a['half_days'] / 2 : ($t ? $t['P'] + $t['HD'] / 2 : null);
        $otHours = $a['ot_hours'] ?? ($t['ot'] ?? 0);
        $basicDa = $element('basic') + $element('da');
        $hourly = ($daily ? $basicDa : $basicDa / 26) / (float) ($e->daily_hour ?: 8);
        $highest = $e->qualifications->sortByDesc(fn ($q) => array_search($q->level, array_keys(config('employee.qualification_levels')), true))->first();

        return [
            'employee' => $e, 'payslip' => $p, 'days' => $grid['days'] ?? [],
            'sr' => $sr, 'code' => $e->employee_code, 'name' => $e->full_name, 'first' => trim($e->first_name.' '.$e->middle_name), 'surname' => $e->last_name,
            'father' => $family['father']->full_name ?? $family['spouse']->full_name ?? null,
            'gender' => $e->gender?->label(), 'sex' => $e->gender ? strtoupper(substr($e->gender->value, 0, 1)) : null,
            'dob' => $e->date_of_birth?->format('d-m-Y'), 'age' => $e->date_of_birth ? (int) $e->date_of_birth->diffInYears($month->endOfMonth()) : null,
            'nationality' => $e->country === 'India' || ! $e->country ? 'Indian' : $e->country,
            'education' => $highest ? (config('employee.qualification_levels')[$highest->level] ?? $highest->level) : null,
            'doj' => $e->date_of_joining?->format('d-m-Y'), 'dol' => $e->separation_date?->format('d-m-Y'),
            'designation' => $e->position?->name, 'department' => $e->subDepartment?->name ?? $e->department?->name,
            'employment_type' => $e->employment_type?->label(), 'shift' => $e->shift?->name,
            'mobile' => $e->phone, 'email' => $e->email, 'uan' => $e->uan_code, 'pan' => $e->pan_card_no, 'esic' => $e->ip_number, 'aadhar' => $e->aadhar_card_no,
            'account' => $e->account_number, 'bank' => $e->bank_name, 'ifsc' => $e->ifsc_code,
            'present_address' => $present, 'permanent_address' => $permanent,
            'nominee' => $e->nominee_name, 'nominee_relation' => $e->nominee_relationship, 'blood_group' => $e->blood_group,
            'daily_hours' => (float) ($e->daily_hour ?: 8), 'weekly_hours' => (float) ($e->daily_hour ?: 8) * 6,

            // Attendance for the month (the payslip's when generated, else the attendance grid).
            'present' => $present_days,
            'paid_days' => $a['paid_days'] ?? ($t ? $t['P'] + $t['HD'] / 2 + $t['LEAVE'] + $t['COFF'] + $t['PH'] + $t['WO'] : null),
            'week_offs' => $a['week_offs'] ?? ($t['WO'] ?? null),
            'holidays' => $a ? $a['holidays'] : ($t['PH'] ?? null),
            'leave' => $a ? ($a['paid_leave'] ?? 0) + ($a['comp_offs'] ?? 0) : ($t ? $t['LEAVE'] + $t['COFF'] : null),
            'lop' => $a ? $a['lop'] + $a['unpaid_leave'] : ($t['A'] ?? null),
            'ot_hours' => $otHours,
            'ot_dates' => collect($grid['days'] ?? [])->filter(fn ($d) => $d['ot'] > 0)->map(fn ($d) => $d['date']->format('d').' ('.rtrim(rtrim(number_format($d['ot'], 2), '0'), '.').')')->implode(', '),

            // Rates (per day for daily wages, else per month).
            'rate_per' => $daily ? 'Daily' : 'Monthly',
            'rate_basic' => $element('basic'), 'rate_da' => $element('da'), 'rate_basic_da' => $basicDa, 'rate_hra' => $element('hra'),
            'rate_conveyance' => $element('conveyance'), 'rate_special' => $element('special_allowance'), 'rate_washing' => $element('washing_allowance'),
            'rate_leave' => $element('leave'), 'rate_bonus' => round($bonusRate, 2), 'rate_other' => round($otherRate, 2),
            'rate_total' => self::wageRate($e)['total'],
            'ot_normal_rate' => round($hourly, 2), 'ot_rate' => round($hourly * 2, 2),

            // Earnings, deductions and employer share from the payslip (null when no salary is generated).
            'basic' => $earn('basic'), 'da' => $earn('da'), 'basic_da' => $p ? $earn('basic', 'da') : null, 'hra' => $earn('hra'),
            'conveyance' => $earn('conveyance'), 'special' => $earn('special_allowance'), 'washing' => $earn('washing_allowance'),
            'leave_wages' => $earn('leave'), 'bonus' => $earn('bonus_amount', 'bonus'), 'overtime' => $earn('overtime'), 'ph_wages' => $earn('ph_wages'),
            'arrears' => $p ? round(collect($p->earnings)->filter(fn ($l) => str_starts_with($l['key'], 'adjustment:') && stripos($l['label'], 'arrear') !== false)->sum('amount'), 2) : null,
            'other_earnings' => $p ? round(collect($p->earnings)->reject(fn ($l) => in_array(explode(':', $l['key'])[0], $known, true))->sum('amount') + $earn('round_off'), 2) : null,
            'gross' => $p ? (float) $p->gross_earnings : null,
            'gross_without_ot' => $p ? round((float) $p->gross_earnings - $earn('overtime'), 2) : null,
            'pf_wages' => $p && $deduct('pf') > 0 ? min($earn('basic', 'da'), PayrollCalculator::pfWageCeiling($month)) : null,
            'esi_wages' => $p && $deduct('esi') > 0 ? (float) $p->gross_earnings : null,
            'pf' => $deduct('pf'), 'esi' => $deduct('esi'), 'pt' => $deduct('pt'), 'lwf' => $deduct('lwf'), 'tds' => $deduct('tds'), 'vpf' => $deduct('vpf'),
            'advance' => $deduct('advance', 'loan'),
            'other_deductions' => $p ? round(collect($p->deductions)->reject(fn ($l) => in_array(explode(':', $l['key'])[0], [...self::STATUTORY, 'advance', 'loan'], true))->sum('amount'), 2) : null,
            'total_deductions' => $p ? (float) $p->total_deductions : null,
            'net' => $p ? (float) $p->net_pay : null,
            'employer_pf' => $employer('employer_eps', 'employer_epf'), 'employer_pf_admin' => $employer('employer_pf_admin'),
            'employer_esi' => $employer('employer_esi'), 'employer_lwf' => $employer('employer_lwf'),
            'paid_on' => $sheet?->paid_date?->format('d-m-Y'),
            'ph_days' => $a ? (float) ($a['holidays'] ?? 0) : ($t['PH'] ?? 0),
        ];
    }
}
