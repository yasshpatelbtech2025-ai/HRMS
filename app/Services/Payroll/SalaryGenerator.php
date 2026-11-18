<?php

namespace App\Services\Payroll;

use App\Support\Activity;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\PayrollSetting;
use App\Models\Payslip;
use App\Models\SalaryAdvance;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Attendance\MonthlyAttendance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Generates a company's salary sheet for a month (one payslip per employee
 * who worked any of it), and approves it — at which point advance
 * recoveries and loan installments on the payslips are recorded.
 */
class SalaryGenerator
{
    public function __construct(
        private PayrollCalculator $calculator,
        private MonthlyAttendance $attendance,
        private SalaryRevisions $revisions,
    ) {}

    /**
     * @param  array<int|string, float|string|null>  $payableDays  by employee id, for employees on "Fixed payable days"
     * @return array{sheet: SalarySheet, skipped: list<string>} skipped: employees without a salary structure
     */
    public function generate(Company $company, CarbonImmutable $month, User $user, array $payableDays = []): array
    {
        $month = $month->startOfMonth();
        $sheet = SalarySheet::where('company_id', $company->id)->whereDate('month', $month)->first();

        if ($sheet?->isApproved()) {
            throw ValidationException::withMessages(['salary_month' => __(':month salary for :company is already approved.', [
                'month' => $month->format('F Y'), 'company' => $company->establishment_name,
            ])]);
        }

        $this->revisions->applyDue();

        // Every "Fixed payable days" employee on the sheet needs this month's days.
        $missing = $this->inputs($company, $month)[0]
            ->filter(fn (Employee $e) => $e->usesFixedPayableDays() && $this->hasSalary($e) && ! is_numeric($payableDays[$e->id] ?? null));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['payable_days' => __('Enter payable days for: :names', ['names' => $missing->pluck('full_name')->implode(', ')])]);
        }

        $result = Activity::quietly(fn () => DB::transaction(function () use ($company, $month, $user, $sheet, $payableDays) {
            [$employees, $setting, $size] = $this->inputs($company, $month);
            $days = $employees->filter(fn (Employee $e) => $e->usesFixedPayableDays())
                ->mapWithKeys(fn (Employee $e) => [$e->id => (float) ($payableDays[$e->id] ?? 0)])->all();

            $sheet ??= new SalarySheet(['company_id' => $company->id, 'month' => $month->toDateString()]);
            $sheet->fill(['generated_by' => $user->id, 'generated_at' => now(), 'status' => 'not_approved', 'payable_days' => $days ?: null])->save();
            $sheet->payslips()->delete();

            $skipped = [];
            $grid = $this->attendance->forMonth($employees, $month);
            $this->calculator->preload($employees, $month);

            $payslips = [];
            try {
                foreach ($employees as $employee) {
                    if (! $this->hasSalary($employee)) {
                        $skipped[] = $employee->full_name;

                        continue;
                    }

                    $payslips[] = $this->make($sheet, $employee, $month, $grid[$employee->id], $setting, $size);
                }
            } finally {
                $this->calculator->forgetPreloaded();
            }

            // Inserted in batches: one round trip to the database per 200
            // payslips rather than per payslip.
            foreach (array_chunk($payslips, 200) as $batch) {
                Payslip::insert(array_map(function (Payslip $payslip) {
                    $payslip->setUniqueIds();
                    $payslip->updateTimestamps();

                    return $payslip->getAttributes();
                }, $batch));
            }

            return ['sheet' => $sheet, 'skipped' => $skipped];
        }));

        Activity::record('generated', $result['sheet'], __(':month salary · :count payslips', ['month' => $month->format('F Y'), 'count' => $result['sheet']->payslips()->count()]));

        return $result;
    }

    /**
     * Work out one payslip again (e.g. after correcting attendance).
     */
    public function regenerate(Payslip $payslip): Payslip
    {
        $sheet = $payslip->sheet;

        if ($sheet->isApproved()) {
            throw ValidationException::withMessages(['payslip' => __('This salary is approved; it cannot be regenerated.')]);
        }

        $month = CarbonImmutable::parse($sheet->month);
        [$employees, $setting, $size] = $this->inputs($sheet->company, $month, $payslip->employee_id);
        $employee = $employees->firstOrFail();
        $grid = $this->attendance->forMonth($employees, $month);

        $fresh = Activity::quietly(fn () => DB::transaction(function () use ($payslip, $sheet, $employee, $month, $grid, $setting, $size) {
            $payslip->delete();

            return tap($this->make($sheet, $employee, $month, $grid[$employee->id], $setting, $size))->save();
        }));
        Activity::record('generated', $fresh, __('Payslip worked out again: :name, :month', ['name' => $employee->full_name, 'month' => $month->format('F Y')]));

        return $fresh;
    }

    /**
     * Approve the sheet: advances on it count as recovered and each loan on
     * it moves on by one installment.
     */
    public function approve(SalarySheet $sheet, User $user): void
    {
        DB::transaction(function () use ($sheet, $user) {
            $this->settle($sheet, 1);
            $sheet->update(['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]);
        });
    }

    /**
     * Undo an approval, reversing the recoveries it recorded.
     */
    public function unapprove(SalarySheet $sheet): void
    {
        DB::transaction(function () use ($sheet) {
            $this->settle($sheet, -1);
            $sheet->update(['status' => 'not_approved', 'approved_by' => null, 'approved_at' => null, 'paid_date' => null]);
        });
    }

    private function settle(SalarySheet $sheet, int $direction): void
    {
        $lines = $sheet->payslips->flatMap(fn (Payslip $p) => $p->deductions)
            ->map(fn (array $line) => [...array_pad(explode(':', $line['key'], 2), 2, null), $line['amount']]);
        // The sheet's advances and loans in one query each.
        $advances = SalaryAdvance::whereIn('uuid', $lines->where(0, 'advance')->pluck(1))->get()->keyBy('uuid');
        $loans = Loan::whereIn('uuid', $lines->where(0, 'loan')->pluck(1))->get()->keyBy('uuid');

        foreach ($lines as [$kind, $uuid, $amount]) {
            if ($kind === 'advance' && ($advance = $advances[$uuid] ?? null)) {
                $advance->update(['released_amount' => max(0, (float) $advance->released_amount + $direction * $amount)]);
            }

            if ($kind === 'loan' && ($loan = $loans[$uuid] ?? null)) {
                $loan->update(['installments_cleared' => max(0, $loan->installments_cleared + $direction)]);
            }
        }
    }

    /**
     * @return array{Collection<int, Employee>, PayrollSetting, int}
     */
    private function inputs(Company $company, CarbonImmutable $month, ?int $employeeId = null): array
    {
        // Employed at some point in the pay cycle.
        [$first, $last] = \App\Support\PayCycle::range($company->id, $month);
        $employees = Employee::where('company_id', $company->id)
            ->when($employeeId, fn ($q) => $q->whereKey($employeeId))
            ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $last))
            ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>', $first))
            ->with(['shift', 'salaryElements', 'position', 'company:id,state'])
            ->orderBy('employee_code')->get();

        return [
            $employees,
            PayrollSetting::firstOrNew(['company_id' => $company->id]),
            // The employer's size for PF, ESI, PT and LWF: Srympex, every client's current staff (not one client's).
            \App\Support\CompanyAccess::asSystem(fn () => Employee::current()->count()),
        ];
    }

    private function hasSalary(Employee $employee): bool
    {
        return $employee->salaryElements->isNotEmpty() || (float) $employee->daily_rate > 0 || (float) $employee->hourly_rate > 0;
    }

    /** The employee's payslip for the month, worked out but not yet saved. */
    private function make(SalarySheet $sheet, Employee $employee, CarbonImmutable $month, array $attendance, PayrollSetting $setting, int $size): Payslip
    {
        $result = $this->calculator->calculate($employee, $month, $attendance, $setting, $size, $sheet->payable_days[$employee->id] ?? null);

        return new Payslip([
            'salary_sheet_id' => $sheet->id, 'company_id' => $employee->company_id, 'employee_id' => $employee->id,
            'month' => $month->toDateString(), 'pay_frequency' => $employee->pay_frequency,
            'attendance' => $result['attendance'], 'earnings' => $result['earnings'], 'deductions' => $result['deductions'],
            'employer' => $result['employer'], 'gross_earnings' => $result['gross'], 'total_deductions' => $result['deduction_total'],
            'net_pay' => $result['net'],
        ]);
    }
}
