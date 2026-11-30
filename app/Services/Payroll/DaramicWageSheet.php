<?php

namespace App\Services\Payroll;

use App\Models\EmployeeCodeChange;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Support\Activity;
use App\Support\XlsxTemplate as X;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Daramic's wage sheet as theirs (resources/templates/wage-sheet-daramic.xlsx, from "Daramic Wagesheet 26-27.xlsx"):
 * Form 17 with the contractor and site on top, the coloured headings, then a row per employee paid that month with
 * the per-day rates, earnings, bonus, ESIC gross, OT, deductions (PF, PT, ESIC, travelling, canteen, LWF), net,
 * the employer's PF / ESIC / LWF, total cost, service charge and billing, and the bank details; then the totals.
 * The amounts are the generated salary's; the sums are Excel formulas, as on the sheet.
 */
class DaramicWageSheet
{
    /** Each column of an employee's row: [style on the sheet, field or "=formula" ({n} the row)]. */
    private const COLUMNS = [
        'A' => [113, 'sr'], 'B' => [114, 'old_code'], 'C' => [115, 'name'], 'D' => [116, 'code'], 'E' => [152, 'department'], 'F' => [173, 'designation'],
        'G' => [117, 'doj'], 'H' => [199, 'paid_days'], 'I' => [80, 'rate_basic'], 'J' => [46, 'rate_hra'], 'K' => [46, 'rate_other'], 'L' => [80, '=SUM(I{n}:K{n})'],
        'M' => [80, 'basic'], 'N' => [80, 'hra'], 'O' => [80, 'other'], 'P' => [80, '=SUM(M{n}:O{n})'], 'Q' => [80, 'bonus'], 'R' => [80, '=P{n}+Q{n}'],
        'S' => [80, '=M{n}+V{n}'], 'T' => [142, 'ot_rate'], 'U' => [18, 'ot_hours'], 'V' => [80, 'ot'], 'W' => [80, '=R{n}+V{n}'],
        'X' => [118, 'pf'], 'Y' => [80, 'pt'], 'Z' => [80, 'esi'], 'AA' => [80, 'travelling'], 'AB' => [80, 'canteen'], 'AC' => [80, 'lwf'], 'AD' => [80, 'other_deductions'],
        'AE' => [80, '=SUM(X{n}:AD{n})'], 'AF' => [119, 'arrears'], 'AG' => [193, '=W{n}-AE{n}+AF{n}'],
        'AH' => [194, 'employer_pf'], 'AI' => [195, 'employer_esi'], 'AJ' => [196, 'employer_lwf'], 'AK' => [197, '=W{n}+AH{n}+AI{n}+AJ{n}'],
        'AL' => [198, 'net'], 'AM' => [77, 'days'], 'AN' => [77, 'ctc'], 'AO' => [191, '=AK{n}*8.33%'], 'AP' => [77, '=AK{n}+AO{n}'],
        'AQ' => [190, 'account'], 'AR' => [176, 'ifsc'], 'AS' => [189, 'bank'], 'AT' => [177, 'uan'], 'AU' => [178, 'phone'], 'AV' => [185, 'esic'], 'AW' => [179, 'email'],
        'AX' => [26, 'first'], 'AY' => [26, 'last'], 'AZ' => [26, 'full'],
    ];

    /** The totals row's style per column (A–AZ), as on the sheet: the amounts summed from Payable Day to Billing. */
    private const TOTAL_STYLES = [
        'A' => 154, 'B' => 155, 'C' => 156, 'D' => 156, 'E' => 180, 'F' => 180, 'G' => 159, 'H' => 160, 'U' => 160, 'V' => 160, 'Y' => 160, 'Z' => 160, 'AA' => 160,
        'AB' => 160, 'AC' => 160, 'AD' => 160, 'AF' => 160, 'AI' => 160, 'AJ' => 160, 'AL' => 160, 'AM' => 160, 'AN' => 160, 'AP' => 160,
        'AQ' => 103, 'AR' => 4, 'AS' => 5, 'AT' => 4, 'AU' => 4, 'AV' => 4, 'AW' => 4, 'AX' => 4, 'AY' => 4, 'AZ' => 4,
    ];

    public static function applies(SalarySheet $sheet): bool
    {
        return (bool) preg_match('/daramic/i', (string) $sheet->company?->establishment_name);
    }

    public static function download(SalarySheet $sheet): StreamedResponse
    {
        $xlsx = self::make($sheet);
        $file = 'wage-sheet-'.$sheet->month->format('Y-m').'-'.Str::slug($sheet->company->establishment_name).'.xlsx';
        Activity::record('exported', $sheet, $file);

        return response()->streamDownload(fn () => print ($xlsx), $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function make(SalarySheet $sheet): string
    {
        $month = CarbonImmutable::parse($sheet->month)->startOfMonth();
        $payslips = $sheet->payslips()->with(['employee.position', 'employee.department', 'employee.subDepartment', 'employee.salaryElements'])->get()
            ->sortBy(fn (Payslip $p) => $p->employee?->employee_code, SORT_NATURAL)->values();
        // An employee's earlier code (Employees › Code changes), shown in the first Emp Code column as on the sheet.
        $oldCodes = EmployeeCodeChange::whereIn('employee_id', $payslips->pluck('employee_id'))->where('status', 'approved')->orderBy('id')->get()
            ->groupBy('employee_id')->map(fn ($changes) => $changes->first()->old_code);

        $rows = '';
        $n = 5;
        foreach ($payslips as $i => $p) {
            $n++;
            $row = self::row($p, $i + 1, $oldCodes[$p->employee_id] ?? null, $month);
            $cells = '';
            foreach (self::COLUMNS as $col => [$style, $field]) {
                $cells .= str_starts_with($field, '=')
                    ? X::cell($col.$n, $style, str_replace('{n}', (string) $n, $field))
                    : X::cell($col.$n, $style, $row[$field] ?? null);
            }
            $rows .= X::row($n, $cells);
        }
        $first = 6;
        $last = max($first, $n);
        $total = $n + 1;
        $cells = '';
        foreach (array_keys(self::COLUMNS) as $col) {
            $style = self::TOTAL_STYLES[$col] ?? 168;
            $sums = X::index($col) >= X::index('H') && X::index($col) <= X::index('AP');
            $cells .= X::cell($col.$total, $style, match (true) { $col === 'C' => 'Total', $sums => "=SUM({$col}{$first}:{$col}{$last})", default => null });
        }
        $rows .= X::row($total, $cells, ' ht="15.75"');

        return X::make('wage-sheet-daramic.xlsx', [[
            'name' => self::tab($month), 'rows' => $rows, 'last' => 'AZ'.$total, 'filter' => 'A5:AZ'.$total, 'cells' => ['E4' => X::date($month)],
        ]]);
    }

    /** The month's tab as on the sheet: "Nov 26", "June 26", "July 26". */
    public static function tab(CarbonImmutable $month): string
    {
        return (in_array($month->month, [6, 7], true) ? $month->format('F') : $month->format('M')).' '.$month->format('y');
    }

    /** @return array<string, mixed> an employee's figures for the month */
    private static function row(Payslip $p, int $sr, ?string $oldCode, CarbonImmutable $month): array
    {
        $e = $p->employee;
        $key = fn (array $l) => explode(':', $l['key'])[0];
        $label = fn (array $l) => mb_strtolower((string) ($l['label'] ?? ''));
        $earned = fn (callable $match) => round((float) collect($p->earnings)->filter($match)->sum('amount'), 2);
        $deducted = fn (callable $match) => round((float) collect($p->deductions)->filter($match)->sum('amount'), 2);
        $employer = fn (string ...$keys) => round((float) collect($p->employer)->whereIn('key', $keys)->sum('amount'), 2);
        // A per-day rate: the salary element's day rate, else its month rate over 26 days.
        $rate = function (string ...$elements) use ($e) {
            return round((float) $e->salaryElements->whereIn('element', $elements)->sum(fn ($x) => (float) $x->daily ?: (float) $x->monthly / 26), 2);
        };

        $isBasic = fn ($l) => in_array($key($l), ['basic', 'da'], true);
        $isHra = fn ($l) => $key($l) === 'hra';
        $isBonus = fn ($l) => in_array($key($l), ['bonus', 'bonus_amount'], true);
        $isOt = fn ($l) => $key($l) === 'overtime';
        $isArrear = fn ($l) => $key($l) === 'adjustment';
        $travel = fn ($l) => $key($l) === 'adjustment' && str_contains($label($l), 'travel');
        $canteen = fn ($l) => $key($l) === 'adjustment' && str_contains($label($l), 'canteen');
        $named = fn ($l) => in_array($key($l), ['pf', 'pt', 'esi', 'lwf'], true) || $travel($l) || $canteen($l);

        $ot = $earned($isOt);
        $hours = (float) ($p->attendance['ot_hours'] ?? 0);
        $pf = $employer('employer_eps', 'employer_epf', 'employer_pf_admin');
        $esi = $employer('employer_esi');
        $lwf = $employer('employer_lwf');

        return [
            'sr' => $sr, 'old_code' => $oldCode ?? $e?->employee_code, 'name' => $e?->full_name, 'code' => $e?->employee_code,
            'department' => $e?->subDepartment?->name ?? $e?->department?->name, 'designation' => $e?->position?->name,
            'doj' => $e?->date_of_joining ? X::date($e->date_of_joining) : null,
            'paid_days' => (float) ($p->attendance['paid_days'] ?? 0),
            'rate_basic' => $rate('basic', 'da'), 'rate_hra' => $rate('hra'),
            'rate_other' => $rate(...array_values(array_diff(config('employee.gross_salary_elements'), ['basic', 'da', 'hra', 'bonus', 'bonus_amount']))),
            'basic' => $earned($isBasic), 'hra' => $earned($isHra),
            // Everything else earned besides basic, HRA, bonus, OT and arrears (other allowance, PH wages, round off).
            'other' => $earned(fn ($l) => ! $isBasic($l) && ! $isHra($l) && ! $isBonus($l) && ! $isOt($l) && ! $isArrear($l)),
            'bonus' => $earned($isBonus),
            'ot_rate' => $hours > 0 && $ot > 0 ? round($ot / $hours, 4) : round($rate('basic', 'da') / (float) ($e?->daily_hour ?: 8) * 2, 4),
            'ot_hours' => $hours, 'ot' => $ot,
            'pf' => $deducted(fn ($l) => $key($l) === 'pf'), 'pt' => $deducted(fn ($l) => $key($l) === 'pt'), 'esi' => $deducted(fn ($l) => $key($l) === 'esi'),
            'travelling' => $deducted($travel), 'canteen' => $deducted($canteen), 'lwf' => $deducted(fn ($l) => $key($l) === 'lwf'),
            // The rest of the deductions (advance, loan, TDS, other adjustments), so the total is the salary's.
            'other_deductions' => $deducted(fn ($l) => ! $named($l)) ?: null,
            'arrears' => $earned($isArrear) ?: null,
            'employer_pf' => $pf, 'employer_esi' => $esi, 'employer_lwf' => $lwf,
            'net' => round((float) $p->net_pay), 'days' => (int) ($p->attendance['days_in_month'] ?? $month->daysInMonth),
            'ctc' => round((float) $p->gross_earnings + (float) collect($p->employer)->sum('amount')),
            'account' => $e?->account_number, 'ifsc' => $e?->ifsc_code, 'bank' => $e?->bank_name, 'uan' => $e?->uan_code, 'phone' => $e?->phone,
            'esic' => $e?->ip_number, 'email' => $e?->email,
            'first' => Str::upper((string) $e?->first_name), 'last' => Str::upper((string) $e?->last_name), 'full' => Str::upper(trim($e?->first_name.' '.$e?->last_name)),
        ];
    }
}
