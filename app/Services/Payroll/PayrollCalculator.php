<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\EmployeeSalaryElement;
use App\Models\Loan;
use App\Models\PayrollRule;
use App\Models\PayrollSetting;
use App\Models\SalaryAdjustment;
use App\Models\SalaryAdvance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Works out one employee's salary for a month from their salary structure,
 * the month's attendance and the company's payroll settings.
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
 * in full; Bonus % is a share of earned basic when bonus is paid monthly.
 * Overtime: hours × (basic or gross per hour, per the shift) × 1 or 2;
 * public-holiday overtime uses the shift's holiday overtime rule.
 *
 * Deductions (the old system's thresholds by organisation size)
 *   PF   12% of earned basic or gross (Configs › Payroll), for organisations
 *        over 20 people, when the full monthly amount is ₹15,000 or less
 *   ESI  0.75% of earned gross + overtime, for organisations over 10 people,
 *        when the full monthly gross is ₹21,000 or less (employer 3.25%); on
 *        basic (Configs › Payroll): earned basic + PH wages + overtime, when
 *        the monthly basic is ₹21,000 or less
 *   PT   ₹200 when earned gross is ₹12,000 or more, organisations over 20
 *   LWF  ₹6 employee / ₹12 employer in June and December, organisations
 *        over 10 (all ₹18 by the employer when it pays the employee's share)
 *   VPF % of earned basic, notice period recovery, salary advances due,
 *   loan installments and salary adjustments.
 *   TDS when the company deducts tax (Configs › Payroll): see IncomeTax.
 *
 * Wage register (Configs › Payroll › Salary calculation method), as on the
 * Form 17 wage sheet Srympex keeps for Amneal; otherwise as above:
 *   Bonus      Bonus % of the designation's minimum wage × 26, pro-rated
 *              like the other elements (% of earned basic without one)
 *   Wages      the elements and bonus, rounded to the rupee (ROUND OFF line)
 *   PH wages   hours worked on a holiday × the PH hourly rate, a line of
 *              their own; other overtime × the OT hourly rate
 *              Hourly rates: basic (or gross, per the shift) ÷ 26 ÷ daily
 *              hours, × 1 or 2, rounded to the rupee
 *   PF   12% of PF wages (rounded) up to the PF wage ceiling (₹15,000;
 *        ₹25,000 from October 2026), whatever the pay or the organisation's
 *        size; employer 13% (EPS, EPF and 1% admin & EDLI)
 *   ESI  0.75% of ESI wages (earned basic or gross) + PH wages + overtime
 *        when ESI wages are ₹21,000 or less; employer 3.25%; not rounded
 *   PT   ₹200 when wages are ₹12,000 or more
 *   Net pay is rounded to the rupee.
 * Daily-rate employees, whatever the method, as on the daily wage sheets
 * (Marico, GHCL, Micron and the other Thermax sites):
 *   Paid days  present + holidays taken + paid leave (week-offs per the shift)
 *   Wages and net pay to the paisa, not rounded; hourly rates not rounded
 *   PH wages   2 × basic per day for each holiday worked (½ day for a half
 *              day), and the day's overtime besides; OT basic per day ÷ daily
 *              hours × 2, with or without a shift
 *   PF   12% of earned basic up to the ceiling, rounded up; employer 13%,
 *        rounded up
 *   ESI  when basic per day is ₹21,000 ÷ 26 (₹808) or less, rounded
 */
class PayrollCalculator
{
    /** Gross elements paid in full rather than pro-rated. */
    private const FIXED_ELEMENTS = ['performance_bonus', 'joining_bonus'];

    /** Working days in a month, for the wage register's daily and hourly rates. */
    private const WORKING_DAYS = 26;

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
        // Daily-rate staff are paid as on the daily wage sheets whatever the company's method.
        $daily = $employee->pay_frequency === 'daily';
        $register = $setting->usesWageRegister() || $daily;
        $shift = $employee->shift;
        $elements = $employee->salaryElements->keyBy('element');
        // An element's amount: per day for daily-rate employees (their elements' daily amounts),
        // otherwise per month. Bonus is a % either way.
        $perDay = $employee->pay_frequency === 'daily';
        $monthly = fn (string $e) => (float) ($perDay && EmployeeSalaryElement::hasDailyAmount($e) ? ($elements[$e]->daily ?? 0) : ($elements[$e]->monthly ?? 0));
        $days = collect($attendance['days']);
        // Monthly staff: a holiday marked worked on the attendance sheet (PH in the PH(P) / "PH OT" row) with no
        // hours typed in is a full day's work on it, the daily hours (half on a half day), paid as PH present
        // wages, as on the TOESL wage sheets (PH present hours 8). Paid as two present days, it needs no hours.
        if (! $daily && $setting->holiday_work_pay !== 'double') {
            $hoursPerDay = (float) ($employee->daily_hour ?: 8);
            $days = $days->map(fn ($d) => ($d['mark'] ?? null) !== null && ($d['offDayWork'] ?? false) && ($d['holiday'] ?? null) !== null
                && in_array($d['status'] ?? null, ['P', 'HD', 'PH'], true) && (float) ($d['ot'] ?? 0) == 0
                ? ['ot' => $d['status'] === 'HD' ? $hoursPerDay / 2 : $hoursPerDay] + $d : $d);
        }
        // The days of the company's pay cycle (the calendar month, or 21st–20th / 26th–25th).
        $daysInMonth = $days->count() ?: $month->daysInMonth;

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
        $otHours = round($days->sum('ot'), 2);
        $workedHolidays = $days->filter(fn ($d) => $d['holiday'] && in_array($d['status'], $register ? ['P', 'HD'] : ['P'], true));
        // On the daily sheets a holiday worked is paid by the day, and overtime marked on the attendance
        // sheet that day is overtime besides; hours punched on a holiday are the holiday's work.
        $holidayOtHours = round(($daily ? $workedHolidays->whereNull('mark') : $workedHolidays)->sum('ot'), 2);
        $holidayDaysWorked = $workedHolidays->sum(fn ($d) => $d['status'] === 'HD' ? 0.5 : 1);
        // Monthly staff: hours in the attendance sheet's OT row on a day marked PH are hours worked on the
        // holiday, paid as PH present wages on top of the paid holiday.
        if (! $daily) {
            $holidayOtHours = round($holidayOtHours + $days->where('status', 'PH')->sum('ot'), 2);
        }
        $hoursWorked = round($days->sum('hours'), 2);
        $paysOffDays = $employee->pay_frequency === 'monthly' || ($shift?->pay_daily_rate_on_wo_ph ?? false);
        // A holiday worked is paid as the company says (Configs › Payroll): the present day and PH present
        // wages (2 × basic per day, as 8 hours' overtime), or two present days: the day counts twice.
        // The holiday itself is a full paid day, so on a half day worked it is one present and 4 hours'
        // overtime, or one and a half presents.
        $twoPresents = $setting->holiday_work_pay === 'double';
        $halfDayHolidays = $workedHolidays->where('status', 'HD')->count();
        // The daily sheets pay holidays taken (payable days = present + PH taken + EL), not week-offs.
        $paidDays = $present + $halfDays / 2 + $halfDayHolidays / 2 + $compOffs + $paidLeave + ($paysOffDays ? $weekOffs + $holidays : ($daily ? $holidays : 0))
            + ($twoPresents ? $holidayDaysWorked : 0);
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

        $unrounded = []; // earnings before rounding to paise, for the wage register's wages
        if ($employee->pay_frequency === 'hourly') {
            $rate = (float) $employee->hourly_rate;
            $earnings[] = $this->line('basic', 'BASIC', $unrounded[] = $rate * ($hoursWorked + $paidLeave * (float) ($employee->daily_hour ?: 8)));
        } else {
            if ($employee->pay_frequency === 'daily' && ! $elements->has('basic') && $employee->daily_rate) {
                $earnings[] = $this->line('basic', 'BASIC', $unrounded[] = (float) $employee->daily_rate * $paidDays);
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
                // Configs › Payroll › Round each earning: =ROUND(rate × payable days, 0) on the RPSPL / PepsiCo / PI sheets.
                if ($setting->round_earnings) {
                    $earned = round($earned);
                }
                $earnings[] = $this->line($element, config("employee.gross_elements.{$element}"), $earned);
                $unrounded[] = $earned;
            }
        }

        $earnedBasic = $this->sum($earnings, ['basic']);
        $earnedGross = $this->sum($earnings, config('employee.gross_salary_elements'));

        if ($setting->bonus_frequency === 'monthly' && $monthly('bonus') > 0) {
            $percent = rtrim(rtrim(number_format($monthly('bonus'), 2), '0'), '.');
            $minimumWage = $register && $employee->pay_frequency !== 'hourly' ? (float) $employee->position?->minimum_wage : 0;
            [$label, $base] = $minimumWage > 0
                ? ["BONUS ({$percent}% of minimum wage)", $factor === null ? $minimumWage * $paidDays : $minimumWage * self::WORKING_DAYS * $factor]
                : ["BONUS ({$percent}% of Basic)", $earnedBasic];
            $earnings[] = $this->line('bonus', $label, $base * $monthly('bonus') / 100);
            $unrounded[] = $base * $monthly('bonus') / 100;
        }

        // The wage register pays wages in whole rupees: the elements' exact
        // amounts are added up and rounded, as on the wage sheet.
        $wages = round(array_sum(array_column($earnings, 'amount')), 2);
        // Configs › Payroll › Round wages and net pay (No for Daramic, whose sheet keeps paise).
        $roundWages = $register && ! $daily && ($setting->round_wages ?? true);
        if ($roundWages && round(array_sum($unrounded)) != $wages) {
            $earnings[] = $this->line('round_off', 'ROUND OFF', round(array_sum($unrounded)) - $wages);
            $wages = round(array_sum($unrounded));
        }

        // Overtime, priced per hour from basic or gross.
        $basis = fn (string $on) => $on === 'gross'
            ? collect(config('employee.gross_salary_elements'))->sum($monthly)
            : ($monthly('basic') ?: (float) $employee->daily_rate);
        $multiplier = fn (string $rate) => $rate === 'double' ? 2 : 1;
        if ($daily) {
            // As on the daily sheets: a holiday worked is 2 × basic per day (½ for a half day), and
            // overtime is basic per day ÷ daily hours × 2, with or without a shift.
            // Configs › Payroll › Round the OT / PH hourly rate (Grasim: =ROUND(per day ÷ 8 × 2, 0) × hours).
            $roundedRate = fn (string $on, string $rate) => round($this->hourlyRate($employee, $basis($on), self::WORKING_DAYS) * $multiplier($rate));
            if ($holidayDaysWorked > 0 && ! $twoPresents) {
                $earnings[] = $this->line('ph_wages', "PH PRESENT WAGES ({$holidayDaysWorked} days)", $setting->round_ot_rate
                    ? $holidayDaysWorked * (float) ($employee->daily_hour ?: 8) * $roundedRate($shift->ph_ot_effect_on ?? $setting->ph_effect_on ?? 'basic', $shift->ph_ot_rate ?? 'double')
                    : $holidayDaysWorked * $basis($shift->ph_ot_effect_on ?? $setting->ph_effect_on ?? 'basic') * $multiplier($shift->ph_ot_rate ?? 'double'));
            }
            $otHours = round($otHours - $holidayOtHours, 2);
            if ($otHours > 0) {
                $earnings[] = $this->line('overtime', "OVERTIME ({$otHours} hrs)", $setting->round_ot_rate
                    ? $otHours * $roundedRate($shift->ot_effect_on ?? $setting->ot_effect_on ?? 'basic', $shift->ot_rate ?? 'double')
                    : $otHours * $this->hourlyRate($employee, $basis($shift->ot_effect_on ?? $setting->ot_effect_on ?? 'basic'), self::WORKING_DAYS) * $multiplier($shift->ot_rate ?? 'double'));
            }
        } elseif ($otHours > 0) {
            $regular = $otHours - $holidayOtHours;

            if ($register) {
                // PH present hours are paid on a line of their own; rates and amounts are rounded to the rupee.
                $whole = fn (float $amount) => round($amount);
                // Exact OT (Songwon): the rate in paise, OT hours × rate as it is and PH rounded once.
                $exact = (bool) $setting->exact_ot;
                $perHour = fn (string $on, string $rate) => ($exact ? fn ($v) => $v : $whole)($this->hourlyRate($employee, $basis($on), self::WORKING_DAYS) * $multiplier($rate));
                // Paid as two present days, the hours on a holiday are its work.
                if ($holidayOtHours > 0 && ! $twoPresents) {
                    $earnings[] = $this->line('ph_wages', "PH PRESENT WAGES ({$holidayOtHours} hrs)", $whole($holidayOtHours * $perHour($shift->ph_ot_effect_on ?? $setting->ph_effect_on ?? 'basic', $shift->ph_ot_rate ?? 'double')));
                }
                if ($regular > 0) {
                    $earnings[] = $this->line('overtime', "OVERTIME ({$regular} hrs)", ($exact ? fn ($v) => round($v, 2) : $whole)($regular * $perHour($shift->ot_effect_on ?? $setting->ot_effect_on ?? 'basic', $shift->ot_rate ?? 'double')));
                }
                $otHours = $regular;
            } else {
                $perHour = fn (string $on) => $this->hourlyRate($employee, $basis($on), $daysInMonth);
                $otPay = $regular * $perHour($shift->ot_effect_on ?? $setting->ot_effect_on ?? 'basic') * $multiplier($shift->ot_rate ?? 'double')
                    + ($twoPresents ? 0 : $holidayOtHours * $perHour($shift->ph_ot_effect_on ?? $setting->ph_effect_on ?? 'basic') * $multiplier($shift->ph_ot_rate ?? 'double'));
                $earnings[] = $this->line('overtime', "OVERTIME ({$otHours} hrs)", $otPay);
            }
        }
        $phWages = $this->sum($earnings, ['ph_wages']);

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
        $overtime = $this->sum($earnings, ['overtime']);

        // Deductions.
        $deductions = [];
        $employer = [];
        $fullBasic = $employee->pay_frequency === 'monthly' ? $monthly('basic') : ($monthly('basic') ?: (float) $employee->daily_rate) * 26;
        $fullGross = $employee->pay_frequency === 'monthly'
            ? collect(config('employee.gross_salary_elements'))->sum($monthly)
            : $earnedGross;

        $pfOnGross = $setting->pf_effect_on === 'gross';
        $ceiling = self::pfWageCeiling($month);
        if ($register) {
            $pfWages = $pfOnGross ? $earnedGross : $earnedBasic;
            $pfBase = min($daily ? $pfWages : round($pfWages), $ceiling);
        } else {
            // Everyone's PF, on wages up to the PF ceiling (₹15,000; ₹25,000 from October 2026).
            $pfBase = $organisationSize > 20 ? min($pfOnGross ? $earnedGross : $earnedBasic, $ceiling) : 0;
        }
        if ($pfBase > 0) {
            $pf = $daily ? ceil($pfBase * 0.12) : round($pfBase * 0.12);
            $deductions[] = $this->line('pf', 'PF', $pf);
            $eps = min(round($pfBase * 0.0833), 1250);
            $employer[] = $this->line('employer_eps', 'Employer EPS (8.33%)', $eps);
            $employer[] = $this->line('employer_epf', 'Employer EPF (3.67%)', $pf - $eps);
            if ($register) {
                $employer[] = $this->line('employer_pf_admin', 'Employer PF admin & EDLI (1%)', ($daily ? ceil($pfBase * 0.13) : $pfBase * 0.13) - $pf);
            }
        }

        if ($register) {
            // The daily sheets' ESI is on basic + PH + OT, whatever the company's ESI setting.
            $esiWages = $daily || $setting->esi_effect_on === 'basic' ? $earnedBasic : $earnedGross;
            $esiBase = $esiWages + $phWages + $overtime;
            // Daily-rate employees qualify on their basic per day, ₹21,000 ÷ 26 (₹808) or less.
            $eligible = $daily ? $monthly('basic') <= round(21000 / self::WORKING_DAYS) : $esiWages <= 21000;
            if ($eligible && $esiBase > 0) {
                $deductions[] = $this->line('esi', 'Employee State Insurance (ESI)', $daily ? round($esiBase * 0.0075) : $esiBase * 0.0075);
                $employer[] = $this->line('employer_esi', 'Employer ESI (3.25%)', $daily ? round($esiBase * 0.0325) : $esiBase * 0.0325);
            }
        } else {
            // ESI on basic (Configs › Payroll), as the wage sheets since 17 Sep 2026: on basic + PH wages + overtime,
            // when the monthly basic is ₹21,000 or less, however large the gross. On gross: when the full gross is.
            $onBasic = $setting->esi_effect_on === 'basic';
            $esiBase = ($onBasic ? $earnedBasic + $phWages : $earnedGross) + $overtime;
            if ($organisationSize > 10 && ($onBasic ? $fullBasic : $fullGross) <= 21000 && $esiBase > 0) {
                $deductions[] = $this->line('esi', 'Employee State Insurance (ESI)', ceil($esiBase * 0.0075));
                $employer[] = $this->line('employer_esi', 'Employer ESI (3.25%)', ceil($esiBase * 0.0325));
            }
        }

        // By the state the site is in: Gujarat ₹200 at 12,000+, Madhya Pradesh and Maharashtra by slab, none in Rajasthan.
        $state = $employee->relationLoaded('company') ? $employee->company?->state : \App\Models\Company::whereKey($employee->company_id)->value('state');
        // Madhya Pradesh: on earned Basic + HRA + Conveyance (no bonus), as on the MP sheets.
        $ptBase = \App\Support\ProfessionalTax::isMadhyaPradesh($state) ? $earnedGross : ($register ? $wages : $gross);
        $pt = $register || $organisationSize > 20 ? \App\Support\ProfessionalTax::for($state, $ptBase, $month, $employee->gender?->value) : 0;
        if ($pt > 0) {
            $deductions[] = $this->line('pt', 'PROF TAX', $pt);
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
                'hours' => $hoursWorked, 'ot_hours' => $otHours,
            ] + ($daily ? ['ph_days' => $holidayDaysWorked] : ($register ? ['ph_hours' => $holidayOtHours] : [])),
            'earnings' => $earnings,
            'deductions' => $deductions,
            'employer' => $employer,
            'gross' => $gross,
            'deduction_total' => $deductionTotal,
            'net' => $roundWages ? round($gross - $deductionTotal) : round($gross - $deductionTotal, 2),
        ];
    }

    /** The PF wage ceiling for a salary month (config salary_methods.pf_wage_ceilings). */
    public static function pfWageCeiling(CarbonImmutable $month): float
    {
        return (float) collect(config('salary_methods.pf_wage_ceilings'))
            ->filter(fn ($amount, string $from) => $month->gte(CarbonImmutable::parse($from)))->last();
    }

    /**
     * Per-hour value of a monthly (or, for daily-rate staff, daily) amount
     * over the given days.
     */
    private function hourlyRate(Employee $employee, float $amount, int $days): float
    {
        $hours = (float) ($employee->daily_hour ?: 8);

        return match ($employee->pay_frequency) {
            'hourly' => (float) $employee->hourly_rate,
            'daily' => $amount / $hours,
            default => $amount / $days / $hours,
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
