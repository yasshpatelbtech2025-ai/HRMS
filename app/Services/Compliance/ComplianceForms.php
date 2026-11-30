<?php

namespace App\Services\Compliance;

use App\Models\Attendance;
use App\Models\BonusSheet;
use App\Models\Company;
use App\Models\ComplianceFormValue;
use App\Models\ComplianceRegisterEntry;
use App\Models\Employee;
use App\Models\Firm;
use App\Models\EmployeeAddress;
use App\Models\Loan;
use App\Models\MedicalExamination;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\SalaryAdvance;
use App\Models\SalarySheet;
use App\Services\Attendance\MonthlyAttendance;
use App\Services\Payroll\WageSheet;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Builds the data for each statutory form on Compliance › Forms from the
 * HRMS records: employees, attendance, payslips, advances and loans, plus
 * rows and fields typed into the forms themselves.
 */
class ComplianceForms
{
    /**
     * The forms that can be printed (Print forms, and a company's Default forms): act key => the act with only
     * its built forms (a register page with a PDF, or a fixed document).
     *
     * @return \Illuminate\Support\Collection<string, array>
     */
    public static function printable(): \Illuminate\Support\Collection
    {
        return collect(config('compliance.acts'))
            ->map(fn ($act) => ['forms' => collect($act['forms'] ?? [])
                ->filter(fn ($f) => (isset($f['view']) && ! ($f['no_pdf'] ?? false)) || isset($f['document']))->all()] + $act)
            ->filter(fn ($act) => $act['forms']);
    }

    /** The company's default forms that still exist, in the order of the list. @return list<string> */
    public static function defaultsFor(?\App\Models\Company $company): array
    {
        $keys = self::printable()->flatMap(fn ($act) => array_keys($act['forms']))->all();

        return array_values(array_intersect($keys, (array) ($company?->default_forms ?? [])));
    }

    /**
     * Forms that can be emailed to the employee they are about (Print forms › Email), by view: a wage slip
     * ('slip': the month's slips cut down to the employee's own) or a form made out for one employee.
     */
    public const EMAILABLE = [
        'gj-form-19' => 'slip', 'lc-form-5' => 'slip', 'mp-form-xii' => 'slip',
        'gj-form-15-service' => 'employee', 'mp-form-xv' => 'employee', 'lc-form-27' => 'employee',
        'gratuity-form-f' => 'employee', 'pf-form-10c' => 'employee', 'pf-form-19' => 'employee', 'pf-form-11' => 'employee', 'pf-form-2' => 'employee',
    ];

    public function __construct(private MonthlyAttendance $attendance, private StaffRegister $staff) {}

    /**
     * A form's data for one employee only, to email to them: null when there is nothing of theirs on it
     * (no wage slip that month).
     *
     * @return array<string, mixed>|null
     */
    public function forEmployee(string $view, Company $company, Employee $employee, Request $request): ?array
    {
        $request = $request->duplicate(array_merge($request->query(), ['employee' => $employee->uuid]));
        $data = $this->build($view, $company, $request);
        if ((self::EMAILABLE[$view] ?? null) === 'slip') {
            $data['rows'] = collect($data['rows'] ?? [])->filter(fn ($r) => $r['payslip'] && $r['employee']?->is($employee))->values();

            return $data['rows']->isEmpty() ? null : $data;
        }

        return ($data['employee'] ?? null)?->is($employee) ? $data : null;
    }

    /**
     * @return array<string, mixed> data for the form's view
     */
    public function build(string $view, Company $company, Request $request): array
    {
        $company->loadMissing('parent');
        $address = $this->companyAddress($company);
        // The contractor is the firm running this HRMS (Company › Firm), named with its address.
        $firm = Firm::query()->first();
        $base = [
            'company' => $company,
            'contractor' => $firm?->establishment_name
                ? collect([$firm->establishment_name, $firm->address()])->filter()->implode(', ')
                : ($company->parent?->establishment_name ?? $company->establishment_name),
            'address' => $address,
            // The establishment (the client's site) by name and full address.
            'establishment' => $company->establishment_name.($address ? ', '.$address : ''),
            'firmName' => $firm?->establishment_name ?: ($company->parent?->establishment_name ?? ''),
            'firmAddress' => $firm?->address() ?? '',
            'owner' => $this->owner($firm),
            'firm' => $firm,
            'location' => collect([$company->establishment_name, $company->village ?: $company->city, $company->district])->filter()->unique()->implode(', '),
        ];

        // The Gujarat and MP sets (config compliance.acts, state forms).
        if (str_starts_with($view, 'gj-') || str_starts_with($view, 'mp-') || str_starts_with($view, 'lc-') || str_starts_with($view, 'toesl-')) {
            return $base + $this->state($view, $company, $request);
        }

        return $base + match ($view) {
            'gratuity-form-f', 'pf-form-10c', 'pf-form-11', 'pf-form-2', 'pf-form-19' => $this->employeePicker($company, $request, $view),
            'police-verification' => $this->employeePicker($company, $request, $view) + [
                'station' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'police-verification', 'period' => 'company']),
            ],
            'pf-statement' => $this->providentFund($company, $this->month($request)),
            'maternity-k', 'maternity-l', 'maternity-m', 'maternity-n' => $this->maternity($company, $request, $view),
            'maternity-10' => $this->maternityRegister($company, $this->month($request)),
            'maternity-a', 'maternity-10-nil' => ['month' => $this->month($request)],
            'form-25' => $this->halfYearly($company, $request),
            'bonus-form-d' => $this->bonus($company, $request),
            'id-card-register' => ['employees' => $this->employees($company)->current()->get()],
            'form-29' => $this->accidents($company, $request),
            'er-1' => $this->quarterly($company, $request),
            'bonus-form-a', 'bonus-form-b' => $this->bonusReturn($company, $request, $view),
            'bonus-form-c' => $this->bonusDetails($company, $request),
            'form-5', 'form-27a', 'form-30', 'form-32' => $this->examinations($company, $request),
            default => abort(404),
        };
    }

    public function month(Request $request): CarbonImmutable
    {
        $month = $request->query('month');

        return is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month)
            ? CarbonImmutable::createFromFormat('!Y-m', $month)
            : CarbonImmutable::today()->subMonthNoOverflow()->startOfMonth();
    }

    /** Father's or husband's name, from the employee's family details. */
    public static function guardian(Employee $employee): ?string
    {
        $family = $employee->familyMembers->keyBy('relation');

        return $family['father']->full_name ?? $family['spouse']->full_name ?? null;
    }

    public static function address(?EmployeeAddress $address): string
    {
        return $address ? collect([$address->address_line_1, $address->address_line_2, $address->city, $address->village, $address->taluka, $address->district, $address->state, $address->country])->filter()->implode(', ') : '';
    }

    /** Where the employee lives: the present address, or the permanent one when they are the same. */
    public static function residence(Employee $employee): string
    {
        return self::address($employee->address('present') ?? $employee->address('permanent'));
    }

    public static function mask(?string $value): string
    {
        return $value ? str_repeat('X', max(0, strlen($value) - 4)).substr($value, -4) : '';
    }

    private function companyAddress(Company $company): string
    {
        return collect([$company->address_line_1, $company->address_line_2, $company->city, $company->village, $company->taluka, $company->district, $company->state, $company->pincode, $company->country])->filter()->implode(', ');
    }

    private function employees(Company $company)
    {
        return Employee::where('company_id', $company->id)
            ->with(['position', 'subDepartment', 'familyMembers', 'addresses', 'qualifications', 'shift', 'salaryElements', 'experiences'])
            ->orderBy('employee_code');
    }

    /** Employees who worked any part of the month. */
    private function employedIn(Company $company, CarbonImmutable $month): Collection
    {
        return $this->employees($company)
            ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $month->endOfMonth()))
            ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $month))
            ->get();
    }




    /**
     * Form C: advances and loan installments for the month, plus rows typed in.
     */
    private function formC(Company $company, CarbonImmutable $month): array
    {
        $rows = collect();

        foreach (SalaryAdvance::where('company_id', $company->id)->whereDate('salary_month', $month)->with('employee')->get() as $a) {
            $rows->push(['employee' => $a->employee, 'type' => 'Advance', 'particular' => __('Salary advance'), 'date' => $a->advance_date->format('d-m-Y'),
                'amount' => (float) $a->amount, 'show_cause' => '', 'heard_by' => '', 'installments' => 1,
                'first' => $a->salary_month->format('m/Y'), 'last' => $a->salary_month->format('m/Y'),
                'recovered' => (float) $a->released_amount >= (float) $a->amount ? $a->salary_month->endOfMonth()->format('d-m-Y') : '', 'remarks' => '']);
        }

        foreach (Loan::where('company_id', $company->id)->where('is_active', true)->with('employee')->get() as $loan) {
            if ($loan->installmentFor($month) <= 0) {
                continue;
            }
            $last = $loan->repayment_start->addMonths($loan->installment_period - 1);
            $rows->push(['employee' => $loan->employee, 'type' => 'Loans', 'particular' => $loan->loan_no.($loan->details ? ' — '.$loan->details : ''),
                'date' => $loan->approved_date->format('d-m-Y'), 'amount' => (float) $loan->repayment_amount, 'show_cause' => '', 'heard_by' => '',
                'installments' => $loan->installment_period, 'first' => $loan->repayment_start->format('m/Y'), 'last' => $last->format('m/Y'),
                'recovered' => $loan->isRepaid() ? $last->endOfMonth()->format('d-m-Y') : '', 'remarks' => '']);
        }

        return ['month' => $month, 'rows' => $rows] + $this->entries($company, 'form-c', $month);
    }

    /**
     * Rows typed into a register for the month, and employees to pick from.
     */
    private function entries(Company $company, string $form, CarbonImmutable $month): array
    {
        return [
            'month' => $month,
            'entries' => ComplianceRegisterEntry::where('company_id', $company->id)->where('form', $form)->whereDate('month', $month)
                ->with(['employee.position', 'employee.familyMembers'])->orderBy('id')->get(),
            'employeeOptions' => $this->employedIn($company, $month),
        ];
    }

    private function advances(Company $company, CarbonImmutable $month): array
    {
        return [
            'month' => $month,
            'advances' => SalaryAdvance::where('company_id', $company->id)
                ->where(fn ($q) => $q->whereDate('salary_month', $month)
                    ->orWhere(fn ($w) => $w->whereDate('advance_date', '>=', $month)->whereDate('advance_date', '<=', $month->endOfMonth())))
                ->with(['employee.position', 'employee.familyMembers', 'employee.salaryElements'])->orderBy('advance_date')->get(),
        ];
    }


    /**
     * Form 25 (Factories Act half-yearly return): days worked, mandays and
     * average daily workers by age group and sex, hazardous-process workers.
     */
    private function halfYearly(Company $company, Request $request): array
    {
        $year = $request->integer('year', (int) date('Y'));
        $half = $request->query('month') === 'december' ? 'december' : 'june';
        $from = CarbonImmutable::create($year, $half === 'june' ? 1 : 7, 1);
        $to = $from->addMonths(5)->endOfMonth()->startOfDay();
        $employees = $this->employees($company)
            ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $to))
            ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $from))
            ->get();

        $data = $this->attendance->forRange($employees, $from, $to->min(CarbonImmutable::today()));
        $mandays = ['adult_men' => 0, 'adult_women' => 0, 'adolescent_men' => 0, 'adolescent_women' => 0, 'boys' => 0, 'girls' => 0];
        $workingDays = [];

        foreach ($employees as $e) {
            $age = $e->date_of_birth ? $e->date_of_birth->diffInYears($to) : 30;
            $female = $e->gender?->value === 'female';
            $group = match (true) {
                $age < 15 => $female ? 'girls' : 'boys',
                $age < 18 => $female ? 'adolescent_women' : 'adolescent_men',
                default => $female ? 'adult_women' : 'adult_men',
            };

            foreach ($data[$e->id]['days'] as $date => $day) {
                if (in_array($day['status'], ['P', 'HD'], true)) {
                    $mandays[$group]++; // half a shift or more counts as full attendance
                    $workingDays[$date] = true;
                }
            }
        }

        $days = count($workingDays);

        return [
            'year' => $year,
            'half' => $half,
            'periodEnd' => $to,
            'workingDays' => $days,
            'mandays' => $mandays,
            'average' => array_map(fn ($n) => $days ? round($n / $days) : 0, $mandays),
            'hazardous' => $employees->where('works_on_hazardous_process', true)->count(),
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'form-25', 'period' => $to->format('Y-m')]),
        ];
    }

    /**
     * Payment of Bonus Act Form D for an accounting year (April to March).
     */
    private function bonus(Company $company, Request $request): array
    {
        [$start, $from, $to] = $this->accountingYear($request);

        $payslips = Payslip::where('company_id', $company->id)->whereDate('month', '>=', $from)->whereDate('month', '<=', $to)->get();
        $bonus = $payslips->sum(fn (Payslip $p) => $p->amount('earnings', 'bonus'));
        $sheet = BonusSheet::where('company_id', $company->id)->where('fy', $start)->where('status', 'approved')->with('entries')->first();
        $yearly = $sheet?->entries->where('amount', '>', 0) ?? collect();

        return [
            'startYear' => $start,
            'yearEnd' => $to,
            'totalEmployees' => $payslips->pluck('employee_id')->unique()->count(),
            'benefited' => $payslips->filter(fn (Payslip $p) => $p->amount('earnings', 'bonus') > 0)->pluck('employee_id')->merge($yearly->pluck('employee_id'))->unique()->count(),
            'bonusPaid' => round($bonus + $yearly->sum('amount'), 2),
            'bonusPaidOn' => $sheet?->paid_on,
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'bonus-form-d', 'period' => $start.'-'.($start + 1)]),
        ];
    }

    public function year(Request $request): int
    {
        $year = (int) $request->query('year');

        return $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
    }

    /**
     * Maternity Benefit Act Form K, L, M and N for a calendar year: typed-in
     * answers, plus for Form L the women employed (not interns or
     * contractual) during the year and those who worked 160 days or more
     * (days with attendance punches).
     */
    /**
     * Maternity Benefit Act Form 10, the register for a month: the women
     * employed in the month (StaffRegister rows) and the answers typed in.
     */
    private function maternityRegister(Company $company, CarbonImmutable $month): array
    {
        $staff = $this->staff->for($company, $month);

        return [
            'month' => $month,
            'rows' => $staff['rows']->filter(fn ($r) => $r['employee']->gender?->value === 'female')->values(),
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'maternity-10', 'period' => $month->format('Y-m')]),
        ];
    }

    private function maternity(Company $company, Request $request, string $view): array
    {
        $year = $this->year($request);
        $from = CarbonImmutable::create($year, 1, 1);
        $to = $from->endOfYear()->startOfDay();
        $auto = [];

        if ($view === 'maternity-l') {
            $women = Employee::where('company_id', $company->id)->where('gender', 'female')
                ->whereNotIn('employment_type', ['intern', 'contractual'])
                ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $to))
                ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $from))
                ->pluck('id');
            $days = Attendance::where('company_id', $company->id)->whereIn('employee_id', $women)
                ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
                ->selectRaw('employee_id, count(distinct work_date) as days')->groupBy('employee_id')->pluck('days', 'employee_id');
            $auto = ['women_employed' => $women->count(), 'women_160_days' => $days->filter(fn ($d) => $d >= 160)->count()];
        }

        return [
            'year' => $year,
            'auto' => $auto,
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => $view, 'period' => (string) $year.'-12']),
        ];
    }

    /**
     * PF ACT: the month's contribution statement from the payslips -
     * wages, employee share (EE), pension (EPS) and employer EPF (ER) per
     * employee, and the challan accounts: AC 1 (EE + ER), AC 2 admin charge
     * (0.5% of EPF wages, at least ₹500), AC 10 (EPS) and AC 21 EDLI (0.5% of
     * EDLI wages).
     */
    public function providentFund(Company $company, CarbonImmutable $month): array
    {
        $onGross = PayrollSetting::where('company_id', $company->id)->value('pf_effect_on') === 'gross';
        $payslips = Payslip::where('company_id', $company->id)->whereDate('month', $month)->with('employee')->get()
            ->sortBy(fn (Payslip $p) => $p->employee?->employee_code)->values();

        $rows = $payslips->map(function (Payslip $p) use ($onGross) {
            $ee = $p->amount('deductions', 'pf');
            $wage = $ee > 0 ? round($onGross ? (float) $p->gross_earnings : $p->amount('earnings', 'basic')) : 0;

            return [
                'employee' => $p->employee,
                'gross' => (float) $p->gross_earnings,
                'epf' => $wage,
                'eps' => min($wage, 15000),
                'edli' => min($wage, 15000),
                'ee' => $ee,
                'eps_share' => $p->amount('employer', 'employer_eps'),
                'er' => $p->amount('employer', 'employer_epf'),
                'absent' => $p->attendance['lop'] ?? 0,
            ];
        });

        $sum = fn (string $key) => round($rows->sum($key), 2);
        $ac2 = $sum('epf') > 0 ? max(500, round($sum('epf') * 0.005)) : 0;
        $ac21 = round($sum('edli') * 0.005);
        $totals = [
            'ADMINISTRATION CHARGE (AC 2)' => $ac2,
            'EDLI CHARGE (AC 21)' => $ac21,
            'Total EPF Contribution' => $sum('ee'),
            'Total EPS Contribution (AC 10)' => $sum('eps_share'),
            'Total EPF-EPS Contribution' => $sum('er'),
            'TOTAL PF' => $sum('ee') + $sum('er') + $sum('eps_share') + $ac2 + $ac21,
            'AC 1' => $sum('ee') + $sum('er'),
        ];

        return [
            'month' => $month,
            'rows' => $rows,
            'sums' => collect(['gross', 'epf', 'eps', 'edli', 'ee', 'eps_share', 'er'])->mapWithKeys(fn ($k) => [$k => $sum($k)])->all(),
            'totals' => $totals,
            'generated' => $payslips->isNotEmpty(),
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'pf-statement', 'period' => $month->format('Y-m')]),
            'export' => [
                'headings' => ['Sr No', 'Employee Id', 'Employee Name', 'UAN', 'Gross Salary', 'EPF Wage', 'EPS Wage', 'EDLI Wages', 'EE', 'EPS', 'ER', 'Absent'],
                'rows' => $rows->values()->map(fn ($r, $i) => [$i + 1, $r['employee']?->employee_code, $r['employee']?->full_name, $r['employee']?->uan_code,
                    $r['gross'], $r['epf'], $r['eps'], $r['edli'], $r['ee'], $r['eps_share'], $r['er'], $r['absent']])
                    ->concat(collect($totals)->map(fn ($v, $label) => ['', '', $label, '', $v]))->values()->all(),
            ],
        ];
    }


    /**
     * The bonus accounting year (April to March) picked by its starting
     * year; by default the last completed one.
     *
     * @return array{int, CarbonImmutable, CarbonImmutable}
     */
    private function accountingYear(Request $request): array
    {
        $start = $request->integer('year', (int) date('Y') - (date('n') >= 4 ? 1 : 2));

        return [$start, CarbonImmutable::create($start, 4, 1), CarbonImmutable::create($start + 1, 3, 31)];
    }

    /**
     * Bonus Form A (allocable surplus) and B (set-on / set-off): figures
     * typed in for the accounting year.
     */
    private function bonusReturn(Company $company, Request $request, string $view): array
    {
        [$start, , $to] = $this->accountingYear($request);

        return [
            'startYear' => $start,
            'yearEnd' => $to,
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => $view, 'period' => $start.'-'.($start + 1)]),
        ];
    }

    /**
     * Bonus Form C: per employee, days worked, salary (basic + DA) and bonus
     * for the accounting year from the payslips. The bonus is what payroll
     * paid monthly; otherwise the employee's Bonus % (8.33%, the statutory
     * minimum, when none is set) of that salary.
     */
    private function bonusDetails(Company $company, Request $request): array
    {
        [$start, $from, $to] = $this->accountingYear($request);
        $payslips = Payslip::where('company_id', $company->id)->whereDate('month', '>=', $from)->whereDate('month', '<=', $to)->get()->groupBy('employee_id');
        $employees = $this->employees($company)
            ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $to))
            ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $from))
            ->get();

        // A yearly bonus sheet (Payroll › Bonus), when there is one, gives the bonus; an approved one also what was paid and when.
        $sheet = BonusSheet::where('company_id', $company->id)->where('fy', $start)->with('entries')->first();
        $entries = $sheet?->entries->keyBy('employee_id') ?? collect();

        $rows = $employees->map(function (Employee $e) use ($payslips, $from, $entries) {
            $slips = $payslips[$e->id] ?? collect();
            if ($entry = $entries[$e->id] ?? null) {
                return [
                    'employee' => $e,
                    'over15' => $e->date_of_birth ? $e->date_of_birth->diffInYears($from) >= 15 : null,
                    'days' => $entry->days_worked,
                    'salary' => $entry->salary,
                    'payable' => $entry->amount,
                    'rate' => null,
                ];
            }
            $salary = round($slips->sum(fn (Payslip $p) => $p->amount('earnings', 'basic') + $p->amount('earnings', 'da')), 2);
            $paidMonthly = round($slips->sum(fn (Payslip $p) => $p->amount('earnings', 'bonus')), 2);
            $rate = (float) ($e->salaryElements->firstWhere('element', 'bonus')?->monthly ?: 8.33);

            return [
                'employee' => $e,
                'over15' => $e->date_of_birth ? $e->date_of_birth->diffInYears($from) >= 15 : null,
                'days' => $slips->sum(fn (Payslip $p) => ($p->attendance['present'] ?? 0) + ($p->attendance['half_days'] ?? 0) / 2),
                'salary' => $salary,
                'payable' => $paidMonthly > 0 ? $paidMonthly : round($salary * $rate / 100, 2),
                'rate' => $paidMonthly > 0 ? null : $rate,
            ];
        });

        return [
            'startYear' => $start,
            'yearStart' => $from,
            'yearEnd' => $to,
            'workingDays' => Attendance::where('company_id', $company->id)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->distinct()->count('work_date'),
            'rows' => $rows,
            'values' => $this->withPaidBonus(ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'bonus-form-c', 'period' => $start.'-'.($start + 1)]), $sheet),
            'bonusSheet' => $sheet,
        ];
    }

    /**
     * Fill Form C's amount paid and date paid from an approved bonus sheet
     * where nothing has been typed in.
     */
    private function withPaidBonus(ComplianceFormValue $values, ?BonusSheet $sheet): ComplianceFormValue
    {
        if ($sheet?->isApproved()) {
            $paid = $sheet->entries->filter(fn ($e) => $e->amount > 0)->flatMap(fn ($e) => [
                $e->employee_id.'_paid' => (string) $e->amount,
                $e->employee_id.'_paid_on' => $sheet->paid_on?->toDateString(),
            ]);
            $values->data = array_merge(array_filter($paid->all()), $values->data ?? []);
        }

        return $values;
    }

    /**
     * ER-1: men and women on the rolls on the last day of the previous
     * quarter and of the quarter (or today, while the quarter is running).
     */
    private function quarterly(Company $company, Request $request): array
    {
        $year = $this->year($request);
        $quarter = (int) $request->query('quarter') ?: (int) ceil(date('n') / 3);
        $quarter = min(4, max(1, $quarter));
        $end = CarbonImmutable::create($year, $quarter * 3, 1)->endOfMonth()->startOfDay();
        $previous = $end->subMonthsNoOverflow(3)->endOfMonth()->startOfDay();
        $employees = $this->employees($company)->get();

        $count = function (CarbonImmutable $on) use ($employees): array {
            $on = $on->min(CarbonImmutable::today());
            $rolls = $employees->filter(fn (Employee $e) => (! $e->date_of_joining || $e->date_of_joining->lte($on)) && (! $e->separation_date || $e->separation_date->gt($on)));
            $women = $rolls->filter(fn (Employee $e) => $e->gender?->value === 'female')->count();

            return ['men' => $rolls->count() - $women, 'women' => $women, 'total' => $rolls->count()];
        };

        return [
            'year' => $year,
            'quarter' => $quarter,
            'quarterEnd' => $end,
            'previousEnd' => $previous,
            'running' => $end->isFuture(),
            'counts' => ['previous' => $count($previous), 'current' => $count($end)],
            'values' => ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => 'er-1', 'period' => $end->format('Y-m')]),
        ];
    }

    /** The firm's owner (the primary one) by name, for the forms' "Name of Owner". */
    private function owner(?Firm $firm): string
    {
        $owners = collect($firm?->owners ?? []);
        $owner = $owners->firstWhere('is_primary', true) ?? $owners->first();

        return trim(implode(' ', array_filter([$owner['first_name'] ?? null, $owner['last_name'] ?? null])));
    }

    /**
     * Data for a Gujarat or MP form: the month's staff rows (StaffRegister),
     * plus what that form also lists.
     *
     * @return array<string, mixed>
     */
    private function state(string $view, Company $company, Request $request): array
    {
        $month = $this->month($request);
        $entryRows = fn (string ...$forms) => ComplianceRegisterEntry::where('company_id', $company->id)->whereIn('form', $forms)->whereDate('month', $month)
            ->with(['employee.position', 'employee.familyMembers'])->orderBy('id')->get()
            ->map(fn (ComplianceRegisterEntry $e) => $e->data + ['entry' => $e, 'employee' => $e->employee, 'name' => $e->employee?->full_name, 'code' => $e->employee?->employee_code,
                'father' => $e->employee ? self::guardian($e->employee) : null, 'designation' => $e->employee?->position?->name, 'gender' => $e->employee?->gender?->label()]);

        return match ($view) {
            'gj-form-15-service', 'mp-form-xv', 'lc-form-27' => $this->employeePicker($company, $request, $view) + ['month' => $month],
            'mp-form-32' => $this->accidents($company, $request),
            'gj-form-13', 'mp-form-xiii' => $this->staff->for($company, $month, everyone: true),
            'gj-form-20', 'mp-form-ii' => $this->staff->for($company, $month) + ['items' => $entryRows('form-20'), 'employeeOptions' => $this->employedIn($company, $month)],
            'gj-form-21', 'mp-form-i' => $this->staff->for($company, $month) + ['items' => $entryRows('form-21'), 'employeeOptions' => $this->employedIn($company, $month)],
            'gj-form-c-advance', 'gj-form-c-damage', 'gj-form-c-fine', 'gj-form-c-recovery' => $this->staff->for($company, $month) + $this->recoveries($company, $month, $entryRows, substr($view, 10)),
            // Form 1 lists each employee's fines and damage deductions of the month beside their wages.
            'gj-form-1', 'lc-form-1', 'lc-form-13' => $this->staff->for($company, $month) + ['fines' => $entryRows('form-21', 'form-c')->filter(fn ($r) => ($r['entry']->form === 'form-21' || ($r['type'] ?? '') === 'Fines'))->groupBy(fn ($r) => $r['employee']?->id),
                'damages' => $entryRows('form-20', 'form-c')->filter(fn ($r) => ($r['entry']->form === 'form-20' || in_array($r['type'] ?? '', ['Damage', 'Loss'], true)))->groupBy(fn ($r) => $r['employee']?->id)],
            'gj-form-22', 'mp-form-xxii' => $this->staff->for($company, $month) + ['advances' => $this->advances($company, $month)['advances']],
            'gj-form-18-leave' => $this->leaveYear($company, $request),
            'lc-form-19', 'lc-form-20' => $this->leaveLedger($this->leaveYear($company, $request)),
            'gj-form-6' => $this->staff->for($company, $month) + $this->esicPeriod($company, $month),
            default => $this->staff->for($company, $month),
        };
    }

    /**
     * Form C rows: advances and loans (from payroll) and the recoveries typed into
     * the damage/loss, fine and Form C registers, by register (advance, damage, fine or recovery = all).
     *
     * @return array<string, mixed>
     */
    private function recoveries(Company $company, CarbonImmutable $month, \Closure $entryRows, string $register): array
    {
        $register = in_array($register, ['advance', 'damage', 'fine', 'recovery'], true) ? $register : 'recovery';
        $payroll = collect($this->formC($company, $month)['rows'])->map(fn ($r) => $r + ['name' => $r['employee']?->full_name, 'code' => $r['employee']?->employee_code]);
        $typed = $entryRows('form-c', 'form-20', 'form-21')->map(fn ($r) => $r + ['type' => $r['type'] ?? match ($r['entry']->form) { 'form-20' => 'Damage', 'form-21' => 'Fines', default => '' }]);
        $rows = $payroll->concat($typed)->filter(fn ($r) => match ($register) {
            'advance' => in_array($r['type'] ?? '', ['Advance', 'Loans'], true),
            'damage' => in_array($r['type'] ?? '', ['Damage', 'Loss'], true),
            'fine' => ($r['type'] ?? '') === 'Fines',
            default => true,
        })->values();

        return ['items' => $rows, 'register' => $register, 'employeeOptions' => $this->employedIn($company, $month)];
    }

    /**
     * Form 18 (leave with wages): each employee's days worked and leave taken
     * per month of the calendar year, from the payslips.
     *
     * @return array<string, mixed>
     */
    private function leaveYear(Company $company, Request $request): array
    {
        $year = $this->year($request);
        $payslips = Payslip::where('company_id', $company->id)->whereYear('month', $year)->get()->groupBy('employee_id');

        return $this->staff->for($company, CarbonImmutable::create($year, 12, 1)->min(CarbonImmutable::today()->startOfMonth())) + [
            'year' => $year,
            'months' => collect(range(1, 12))->map(fn ($m) => CarbonImmutable::create($year, $m, 1)),
            'leaveSlips' => $payslips->map(fn ($slips) => $slips->keyBy(fn (Payslip $p) => (int) $p->month->format('n'))),
        ];
    }

    /**
     * Labour code Form 19 / 20: each employee's leave month by month for the calendar year, from the
     * payslips: days worked, leave with wages enjoyed, leave earned (1 day per 20 days worked) and the
     * running balance, which carries from month to month.
     *
     * @param  array<string, mixed>  $data  leaveYear()'s data
     * @return array<string, mixed>
     */
    private function leaveLedger(array $data): array
    {
        $data['leave'] = $data['rows']->mapWithKeys(function (array $r) use ($data) {
            $slips = $data['leaveSlips'][$r['employee']->id] ?? collect();
            $balance = 0.0;
            $lines = $data['months']->map(function (CarbonImmutable $m) use ($slips, &$balance) {
                $a = $slips->get((int) $m->format('n'))?->attendance;
                if (! $a) {
                    return ['month' => $m, 'due' => null, 'worked' => null, 'enjoyed' => null, 'earned' => null, 'balance' => null];
                }
                $worked = $a['present'] + $a['half_days'] / 2;
                $enjoyed = (float) ($a['paid_leave'] ?? 0);
                $earned = round($worked / 20, 2);
                $due = $balance;
                $balance = round($balance + $earned - $enjoyed, 2);

                return ['month' => $m, 'due' => $due, 'worked' => $worked, 'enjoyed' => $enjoyed, 'earned' => $earned, 'balance' => $balance];
            });
            $worked = $lines->whereNotNull('worked');

            return [$r['employee']->id => [
                'lines' => $lines, 'worked' => $worked->sum('worked'), 'enjoyed' => $worked->sum('enjoyed'), 'earned' => $worked->sum('earned'), 'balance' => $balance,
                'from' => $worked->first()['month'] ?? null, 'to' => isset($worked->last()['month']) ? $worked->last()['month']->endOfMonth() : null,
                'rate' => $r['rate_per'] === 'Daily' ? $r['rate_basic_da'] : round($r['rate_basic_da'] / 26, 2),
            ]];
        });

        return $data;
    }

    /**
     * Form 6 (ESIC register): the contribution period (April–September or
     * October–March) the month falls in, and each employee's totals for it so far.
     *
     * @return array<string, mixed>
     */
    private function esicPeriod(Company $company, CarbonImmutable $month): array
    {
        $start = $month->month >= 10 ? $month->setMonth(10) : ($month->month >= 4 ? $month->setMonth(4) : $month->subYear()->setMonth(10));
        $slips = Payslip::where('company_id', $company->id)->whereDate('month', '>=', $start)->whereDate('month', '<=', $month)->get()->groupBy('employee_id');

        return [
            'periodStart' => $start,
            'periodTotals' => $slips->map(fn ($s) => [
                'days' => $s->sum(fn (Payslip $p) => $p->attendance['paid_days'] ?? 0),
                'wages' => round($s->filter(fn (Payslip $p) => $p->amount('deductions', 'esi') > 0)->sum('gross_earnings'), 2),
                'share' => round($s->sum(fn (Payslip $p) => $p->amount('deductions', 'esi')), 2),
            ]),
        ];
    }

    /**
     * Form 29: accidents typed in for the year.
     */
    private function accidents(Company $company, Request $request): array
    {
        $year = $this->year($request);

        return [
            'year' => $year,
            'month' => CarbonImmutable::create($year, 1, 1),
            'entries' => ComplianceRegisterEntry::where('company_id', $company->id)->where('form', 'form-29')->whereYear('month', $year)
                ->with('employee')->orderBy('month')->orderBy('id')->get(),
            'employeeOptions' => $this->employees($company)->current()->get(),
        ];
    }

    /**
     * Medical examination forms (5, 27-A, 30, 32): employees with their
     * examinations, and the one picked (by default the latest).
     */
    private function examinations(Company $company, Request $request): array
    {
        $examinations = MedicalExamination::where('company_id', $company->id)->orderByDesc('examined_on')->orderByDesc('id')->get()->groupBy('employee_id');
        $employees = $this->employees($company)
            ->where(fn ($q) => $q->current()->orWhereIn('id', $examinations->keys()))
            ->get()->each(fn (Employee $e) => $e->setRelation('examinations', $examinations[$e->id] ?? collect()));

        $employee = $employees->firstWhere('uuid', $request->query('employee'))
            ?? $employees->first(fn (Employee $e) => $e->examinations->isNotEmpty())
            ?? $employees->first();
        $examination = $employee?->examinations->firstWhere('uuid', $request->query('exam')) ?? $employee?->examinations->first();

        return ['employees' => $employees, 'employee' => $employee, 'examination' => $examination];
    }

    /** Age in whole years on a date, from the date of birth. */
    public static function age(Employee $employee, ?\DateTimeInterface $on = null): ?int
    {
        return $employee->date_of_birth ? (int) $employee->date_of_birth->diffInYears($on ?? today()) : null;
    }

    /**
     * Forms for one employee (Form 14, Gratuity Form F).
     */
    private function employeePicker(Company $company, Request $request, string $view): array
    {
        $employees = $this->employees($company)->get();
        $employee = $employees->firstWhere('uuid', $request->query('employee')) ?? $employees->first();

        // No employees yet: a blank form to print and fill by hand.
        if (! $employee) {
            $blank = (new Employee)->setRelations(['familyMembers' => collect(), 'addresses' => collect(), 'experiences' => collect(), 'qualifications' => collect(),
                'salaryElements' => collect(), 'position' => null, 'subDepartment' => null, 'shift' => null]);

            return ['employees' => $employees, 'employee' => $blank, 'blank' => true, 'values' => new ComplianceFormValue];
        }

        $values = ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => $view, 'period' => 'employee:'.$employee->id]);

        return [
            'employees' => $employees,
            'employee' => $employee,
            // Form 11: what the employee answered on their joining / employee form, where HR typed nothing here.
            'values' => $view === 'pf-form-11' ? \App\Support\PfDeclaration::values($employee, $values) : $values,
        ];
    }
}
