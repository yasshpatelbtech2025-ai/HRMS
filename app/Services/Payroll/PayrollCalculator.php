<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\Loan;
use App\Models\PayrollRule;
use App\Models\PayrollSetting;
use App\Models\SalaryAdjustment;
use App\Models\SalaryAdvance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out one employee's salary for a month from their salary structure,
 * the month's attendance and the company's payroll settings, following
 * Srympex's wage register (Form 17, as on the Amneal wage sheet).
 *
 * Paid days
 *   P + ½·HD + COFF + paid leave, plus week-offs and holidays. Daily-rate
 *   employees are paid week-offs and holidays only when their shift says so.
 *   LOP, unpaid leave and days outside employment are not paid.
 *
 * Earnings (monthly salary), by the employee's "Monthly salary calculation type":
 *   Calendar month       element × paid days ÷ days in month
 *   Every month 30 days  element × (30 − unpaid days) ÷ 30
 *   Fixed payable days   element × payable days ÷ 31, the payable days being
 *                        entered at Salary Generate (attendance not counted)
 * Daily-rate employees' elements are per day (× days paid); hourly-rate
 * employees get rate × hours worked. Performance and joining bonus are paid
 * in full.
 *   Bonus      Bonus % of the designation's minimum wage (per day × 26),
 *              pro-rated like the other elements, when bonus is paid
 *              monthly; % of earned basic when the designation has none
 *   Wages      the elements and bonus, rounded to the rupee (ROUND OFF line)
 *   PH wages   hours worked on a holiday × the PH hourly rate
 *   Overtime   other overtime hours × the OT hourly rate
 * Hourly rates are basic (or gross, per the shift) ÷ 26 ÷ daily hours,
 * × 2 when the shift's rate is double, rounded to the rupee.
 *
 * Deductions
 *   PF   12% of PF wages (earned basic or gross per Configs › Payroll,
 *        rounded to the rupee) up to ₹15,000. Employer 13%: EPS 8.33% (up to
 *        ₹1,250), EPF the rest of 12%, and 1% admin and EDLI
 *   ESI  0.75% of ESI wages + PH wages + overtime when ESI wages (earned
 *        basic or gross per Configs › Payroll) are ₹21,000 or less;
 *        employer 3.25%. Not rounded
 *   PT   ₹200 when wages are ₹12,000 or more
 *   LWF  ₹6 employee / ₹12 employer in June and December, organisations
 *        over 10 (all ₹18 by the employer when it pays the employee's share)
 *   VPF % of earned basic, notice period recovery, salary advances due,
 *   loan installments and salary adjustments.
 *   TDS when the company deducts tax (Configs › Payroll): see IncomeTax.
 *
 * Net pay is rounded to the rupee.
 */
class PayrollCalculator
{
    /** Gross elements paid in full rather than pro-rated. */
    private const FIXED_ELEMENTS = ['performance_bonus', 'joining_bonus'];

    /** Working days in a month, for daily and hourly rates. */
    private const WORKING_DAYS = 26;

    private const PF_WAGE_CEILING = 15000;

    private const ESI_WAGE_LIMIT = 21000;

    /** @var array{month: string, ids: Collection, rules: Collection, adjustments: Collection, advances: Collection, loans: Collection}|null from preload() */
    private ?array $preloaded = null;

    public function __construct(private IncomeTax $incomeTax) {}

    /**
     * Load the month's rules, adjustments, advances, loans and tax inputs
     * for a whole salary sheet in a few queries, instead of several per
     * employee in calculate().
     *
     * @param  Collection<int, Employee>  $employees
     */
    public function preload(Collection $employees, CarbonImmutable $month): void
    {
        $ids = $employees->pluck('id');

        $this->preloaded = [
            'month' => $month->toDateString(),
            'ids' => $ids->flip(),
            'rules' => PayrollRule::whereIn('company_id', $employees->pluck('company_id')->unique())->where('is_active', true)->whereDate('month', $month)->get()->groupBy('company_id'),
            'adjustments' => SalaryAdjustment::whereIn('employee_id', $ids)->whereDate('salary_month', $month)->get()->groupBy('employee_id'),
            'advances' => SalaryAdvance::whereIn('employee_id', $ids)->where('is_active', true)->whereDate('salary_month', $month)->get()->groupBy('employee_id'),
            'loans' => Loan::whereIn('employee_id', $ids)->where('is_active', true)->get()->groupBy('employee_id'),
        ];
        $this->incomeTax->preload($employees, IncomeTax::fy($month));
    }

    /** Drop the preloaded data once the sheet is done, so later calculations read fresh rows. */
    public function forgetPreloaded(): void
    {
        $this->preloaded = null;
        $this->incomeTax->forgetPreloaded();
    }

    /**
     * One of the preloaded lists for this employee, or null when calculate()
     * runs without preload() (then it queries as before).
     */
    private function preloaded(string $list, Employee $employee, CarbonImmutable $month, ?int $key = null): ?Collection
    {
        if ($this->preloaded === null || $this->preloaded['month'] !== $month->toDateString() || ! isset($this->preloaded['ids'][$employee->id])) {
            return null;
        }

        return $this->preloaded[$list][$key ?? $employee->id] ?? new Collection;
    }

    /**
     * @param  array{days: array<string, array>, totals: array<string, float>}  $attendance  from MonthlyAttendance
     * @param  float|null  $payableDays  entered at Salary Generate, for the "Fixed payable days" calculation
     * @return array{attendance: array, earnings: list<array>, deductions: list<array>, employer: list<array>, gross: float, deduction_total: float, net: float}
     */
    public function calculate(Employee $employee, CarbonImmutable $month, array $attendance, PayrollSetting $setting, int $organisationSize, ?float $payableDays = null): array
    {
        $shift = $employee->shift;
        $elements = $employee->salaryElements->keyBy('element');
        $monthly = fn (string $e) => (float) ($elements[$e]->monthly ?? 0);
        $daysInMonth = $month->daysInMonth;
        $days = collect($attendance['days']);

        // Attendance counts for the month.
        $count = fn (string $status) => $days->where('status', $status)->count();
        $present = $count('P');
        $halfDays = $count('HD');
        $weekOffs = $count('WO');
        $holidays = $count('PH');
        $compOffs = $count('COFF');
        $paidLeave = $days->where('status', 'LEAVE')->where('leavePaid', true)->count();
        $unpaidLeave = $count('LEAVE') - $paidLeave;
        $lop = $count('A');
        $notEmployed = $days->whereNull('status')->count();
        // Overtime on a holiday worked is paid as PH present hours.
        $phHours = round($days->filter(fn ($d) => $d['holiday'] && in_array($d['status'], ['P', 'HD'], true))->sum('ot'), 2);
        $otHours = round($days->sum('ot') - $phHours, 2);
        $hoursWorked = round($days->sum('hours'), 2);
        $paysOffDays = $employee->pay_frequency === 'monthly' || ($shift?->pay_daily_rate_on_wo_ph ?? false);
        $paidDays = $present + $halfDays / 2 + $compOffs + $paidLeave + ($paysOffDays ? $weekOffs + $holidays : 0);
        $unpaidDays = $daysInMonth - $paidDays;
        $fixedPayableDays = $employee->usesFixedPayableDays();
        if ($fixedPayableDays) {
            $paidDays = min(31, max(0, (float) $payableDays));
        }

        // Earnings.
        $earnings = [];
        $grossElements = array_diff(array_keys(config('employee.gross_elements')), ['bonus']);
        $factor = match (true) {
            $employee->pay_frequency !== 'monthly' => null,
            $employee->monthly_salary_calculation === 'thirty_days' => max(0, 30 - $unpaidDays) / 30,
            $fixedPayableDays => $paidDays / 31,
            default => $paidDays / $daysInMonth,
        };

        if ($employee->pay_frequency === 'hourly') {
            $rate = (float) $employee->hourly_rate;
            $earnings[] = $this->line('basic', 'BASIC', $rate * ($hoursWorked + $paidLeave * (float) ($employee->daily_hour ?: 8)));
        } else {
            if ($employee->pay_frequency === 'daily' && ! $elements->has('basic') && $employee->daily_rate) {
                $earnings[] = $this->line('basic', 'BASIC', (float) $employee->daily_rate * $paidDays);
            }

            foreach ($grossElements as $element) {
                $amount = $monthly($element);
                if ($amount <= 0) {
                    continue;
                }
                $earned = match (true) {
                    in_array($element, self::FIXED_ELEMENTS, true) => $amount,
                    $factor === null => $amount * $paidDays, // daily rate per element
                    default => $amount * $factor,
                };
                $earnings[] = $this->line($element, config("employee.gross_elements.{$element}"), $earned);
            }
        }

        $earnedBasic = $this->sum($earnings, ['basic']);
        $earnedGross = $this->sum($earnings, config('employee.gross_salary_elements'));

        if ($setting->bonus_frequency === 'monthly' && $monthly('bonus') > 0) {
            $percent = rtrim(rtrim(number_format($monthly('bonus'), 2), '0'), '.');
            $minimumWage = (float) $employee->position?->minimum_wage;
            [$label, $base] = $minimumWage > 0 && $employee->pay_frequency !== 'hourly'
                ? ["BONUS ({$percent}% of minimum wage)", $factor === null ? $minimumWage * $paidDays : $minimumWage * self::WORKING_DAYS * $factor]
                : ["BONUS ({$percent}% of Basic)", $earnedBasic];
            $earnings[] = $this->line('bonus', $label, $base * $monthly('bonus') / 100);
        }

        // Wages are paid in whole rupees.
        $unrounded = round(array_sum(array_column($earnings, 'amount')), 2);
        $wages = round($unrounded);
        if ($wages != $unrounded) {
            $earnings[] = $this->line('round_off', 'ROUND OFF', $wages - $unrounded);
        }

        // PH present hours and overtime, priced per hour from basic or gross.
        $perHour = fn (string $basis, string $rate) => round($this->hourlyRate(
            $employee,
            $basis === 'gross' ? collect(config('employee.gross_salary_elements'))->sum($monthly) : ($monthly('basic') ?: (float) $employee->daily_rate),
        ) * ($rate === 'double' ? 2 : 1));
        if ($phHours > 0) {
            $earnings[] = $this->line('ph_wages', "PH PRESENT WAGES ({$phHours} hrs)", round($phHours * $perHour($shift->ph_ot_effect_on ?? 'basic', $shift->ph_ot_rate ?? 'regular')));
        }
        if ($otHours > 0) {
            $earnings[] = $this->line('overtime', "OVERTIME ({$otHours} hrs)", round($otHours * $perHour($shift->ot_effect_on ?? 'basic', $shift->ot_rate ?? 'regular')));
        }
        $phWages = $this->sum($earnings, ['ph_wages']);
        $overtime = $this->sum($earnings, ['overtime']);

        // Variable bonus rules for the month.
        $rules = $this->preloaded('rules', $employee, $month, $employee->company_id)
            ?? PayrollRule::where('company_id', $employee->company_id)->where('is_active', true)->whereDate('month', $month)->get();
        foreach ($rules as $rule) {
            $amount = $rule->is_percent ? ($rule->effect_on === 'gross' ? $earnedGross : $earnedBasic) * (float) $rule->amount / 100 : (float) $rule->amount;
            $earnings[] = $this->line("rule:{$rule->uuid}", $rule->name, $amount);
        }

        $adjustments = $this->preloaded('adjustments', $employee, $month)
            ?? SalaryAdjustment::where('employee_id', $employee->id)->whereDate('salary_month', $month)->get();
        foreach ($adjustments->where('type', 'earning') as $adjustment) {
            $earnings[] = $this->line("adjustment:{$adjustment->uuid}", $adjustment->title, (float) $adjustment->amount);
        }

        $gross = round(array_sum(array_column($earnings, 'amount')), 2);

        // Deductions.
        $deductions = [];
        $employer = [];

        $pfWages = round($setting->pf_effect_on === 'gross' ? $earnedGross : $earnedBasic);
        if ($pfWages > 0) {
            $pfBase = min($pfWages, self::PF_WAGE_CEILING);
            $pf = round($pfBase * 0.12);
            $deductions[] = $this->line('pf', 'PF', $pf);
            $eps = min(round($pfBase * 0.0833), 1250);
            $employer[] = $this->line('employer_eps', 'Employer EPS (8.33%)', $eps);
            $employer[] = $this->line('employer_epf', 'Employer EPF (3.67%)', $pf - $eps);
            $employer[] = $this->line('employer_pf_admin', 'Employer PF admin & EDLI (1%)', $pfBase * 0.13 - $pf);
        }

        $esiWages = $setting->esi_effect_on === 'gross' ? $earnedGross : $earnedBasic;
        $esiBase = $esiWages + $phWages + $overtime;
        if ($esiWages <= self::ESI_WAGE_LIMIT && $esiBase > 0) {
            $deductions[] = $this->line('esi', 'Employee State Insurance (ESI)', $esiBase * 0.0075);
            $employer[] = $this->line('employer_esi', 'Employer ESI (3.25%)', $esiBase * 0.0325);
        }

        if ($wages >= 12000) {
            $deductions[] = $this->line('pt', 'PROF TAX', 200);
        }

        if ($organisationSize > 10 && in_array($month->month, [6, 12], true)) {
            if ($setting->lwf_paid_by_company) {
                $employer[] = $this->line('employer_lwf', 'Employer LWF (incl. employee share)', 18);
            } else {
                $deductions[] = $this->line('lwf', 'LABOUR WELFARE FUND', 6);
                $employer[] = $this->line('employer_lwf', 'Employer LWF', 12);
            }
        }

        if ($monthly('vpf') > 0) {
            $deductions[] = $this->line('vpf', 'Voluntary Provident Fund (VPF)', $earnedBasic * $monthly('vpf') / 100);
        }
        // Every other deduction element is a flat monthly amount.
        foreach (array_diff_key(config('employee.deduction_elements'), ['vpf' => true]) as $element => $label) {
            if ($monthly($element) > 0) {
                $deductions[] = $this->line($element, $label, $monthly($element));
            }
        }

        $advances = $this->preloaded('advances', $employee, $month)
            ?? SalaryAdvance::where('employee_id', $employee->id)->where('is_active', true)->whereDate('salary_month', $month)->get();
        foreach ($advances as $advance) {
            $due = (float) $advance->amount - (float) $advance->released_amount;
            if ($due > 0) {
                $deductions[] = $this->line("advance:{$advance->uuid}", 'SALARY ADVANCE', $due);
            }
        }

        foreach ($this->preloaded('loans', $employee, $month) ?? Loan::where('employee_id', $employee->id)->where('is_active', true)->get() as $loan) {
            $installment = $loan->installmentFor($month);
            if ($installment > 0) {
                $deductions[] = $this->line("loan:{$loan->uuid}", "LOAN {$loan->loan_no} (".($loan->installments_cleared + 1)."/{$loan->installment_period})", $installment);
            }
        }

        foreach ($adjustments->where('type', 'deduction') as $adjustment) {
            $deductions[] = $this->line("adjustment:{$adjustment->uuid}", $adjustment->title, (float) $adjustment->amount);
        }

        // TDS: the year's estimated tax still due, spread over the months left (or the amount set in Payroll › TDS).
        if ($setting->tax_deduction) {
            $tds = $this->incomeTax->project($employee, $month, [
                'gross' => $gross, 'pt' => $this->sum($deductions, ['pt']), 'pf' => $this->sum($deductions, ['pf', 'vpf']),
            ])['monthly_tds'];
            if ($tds > 0) {
                $deductions[] = $this->line('tds', 'TDS (INCOME TAX)', $tds);
            }
        }

        $deductionTotal = round(array_sum(array_column($deductions, 'amount')), 2);

        return [
            'attendance' => [
                'days_in_month' => $daysInMonth, 'paid_days' => $paidDays, 'present' => $present, 'half_days' => $halfDays,
                'lop' => $lop, 'week_offs' => $weekOffs, 'holidays' => $holidays, 'paid_leave' => $paidLeave,
                'unpaid_leave' => $unpaidLeave, 'comp_offs' => $compOffs, 'not_employed' => $notEmployed,
                'hours' => $hoursWorked, 'ot_hours' => $otHours, 'ph_hours' => $phHours,
            ],
            'earnings' => $earnings,
            'deductions' => $deductions,
            'employer' => $employer,
            'gross' => $gross,
            'deduction_total' => $deductionTotal,
            'net' => round($gross - $deductionTotal),
        ];
    }

    /**
     * Per-hour value of a monthly (or, for daily-rate staff, daily) amount,
     * a month being 26 working days.
     */
    private function hourlyRate(Employee $employee, float $amount): float
    {
        $hours = (float) ($employee->daily_hour ?: 8);

        return match ($employee->pay_frequency) {
            'hourly' => (float) $employee->hourly_rate,
            'daily' => $amount / $hours,
            default => $amount / self::WORKING_DAYS / $hours,
        };
    }

    private function line(string $key, string $label, float $amount): array
    {
        return ['key' => $key, 'label' => $label, 'amount' => round($amount, 2)];
    }

    private function sum(array $lines, array $keys): float
    {
        return round(collect($lines)->whereIn('key', $keys)->sum('amount'), 2);
    }
}
