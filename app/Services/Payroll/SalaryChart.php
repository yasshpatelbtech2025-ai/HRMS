<?php

namespace App\Services\Payroll;

use App\Models\Payslip;
use App\Models\SalarySheet;
use Illuminate\Support\Collection;

/**
 * A month's salary as a table: the salary chart page, its export and the wage sheet.
 */
class SalaryChart
{
    /**
     * The sheet as columns (every earning, deduction and employer line that
     * appears on any payslip) and one row per employee.
     *
     * @return array{earnings: list<string>, deductions: list<string>, employer: list<string>, rows: Collection<int, array>, totals: array}
     */
    public static function for(SalarySheet $sheet): array
    {
        $sheet->load(['company', 'payslips.employee.position']);
        $payslips = $sheet->payslips->sortBy(fn (Payslip $p) => $p->employee->employee_code);
        // Loan and advance lines carry their own numbers, and overtime and PH wages each employee's hours
        // or days; group them into one column each.
        $label = fn (array $line) => match (explode(':', $line['key'])[0]) {
            'loan' => 'LOAN', 'advance' => 'SALARY ADVANCE', 'overtime' => 'OVERTIME', 'ph_wages' => 'PH PRESENT WAGES', default => $line['label'],
        };
        $columns = fn (string $list) => $payslips->flatMap(fn ($p) => array_map($label, $p->{$list}))->unique()->values()->all();
        $sumBy = fn (array $lines) => collect($lines)->groupBy($label)->map(fn ($g) => round($g->sum('amount'), 2))->all();

        $rows = $payslips->map(fn (Payslip $p) => [
            'uuid' => $p->uuid,
            'payslip' => $p,
            'code' => $p->employee->employee_code,
            'name' => $p->employee->full_name,
            'designation' => $p->employee->position?->name,
            'paid_days' => $p->attendance['paid_days'],
            'lop' => $p->attendance['lop'] + $p->attendance['unpaid_leave'],
            'ot' => $p->attendance['ot_hours'],
            'earnings' => $sumBy($p->earnings),
            'deductions' => $sumBy($p->deductions),
            'employer' => $sumBy($p->employer),
            'gross' => (float) $p->gross_earnings,
            'total_deductions' => (float) $p->total_deductions,
            'net' => (float) $p->net_pay,
        ]);

        $total = fn (string $list, array $labels) => collect($labels)->mapWithKeys(fn ($l) => [$l => round($rows->sum(fn ($row) => $row[$list][$l] ?? 0), 2)])->all();

        return [
            'earnings' => $earnings = $columns('earnings'),
            'deductions' => $deductions = $columns('deductions'),
            'employer' => $employer = $columns('employer'),
            'rows' => $rows,
            'totals' => [
                'paid_days' => $rows->sum('paid_days'),
                'lop' => $rows->sum('lop'),
                'ot' => round($rows->sum('ot'), 2),
                'earnings' => $total('earnings', $earnings),
                'gross' => round($rows->sum('gross'), 2),
                'deductions' => $total('deductions', $deductions),
                'total_deductions' => round($rows->sum('total_deductions'), 2),
                'net' => round($rows->sum('net'), 2),
                'employer' => $total('employer', $employer),
            ],
        ];
    }
}
