<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Services\Attendance\LeaveBalances;
use App\Services\Attendance\MonthlyAttendance;
use Carbon\CarbonImmutable;

/**
 * Full & Final settlement sheet, laid out like the firm's own sheet
 * (resources/templates/full-and-final.xlsx). The figures start from the
 * employee's record and the payslips of the last two months, every one can
 * be changed, and the totals are worked out the same way on the page and in
 * the Excel file:
 *
 *   each earning's total = previous month + last month
 *   Total (A) = the sum of the earnings; Total = Total (A) + previous-month arrears
 *   PL = Basic × days ÷ 26; C OFF = Basic ÷ 31 ÷ 8 × hours; Total (B) = PL + C OFF
 *   Total Earnings (A+B) = Total + Total (B); Net Payable = that − Total Deductions, to the rupee
 */
class FullAndFinal
{
    /** Rows 13-23 of the sheet hold the earnings, rows 13-22 the deductions. */
    public const EARNING_ROWS = 11;

    public const DEDUCTION_ROWS = 10;

    /** Gratuity (shown, not paid in this sheet): 5 years' service, 15 days' Basic + DA per year, up to Rs. 20 lakh. */
    public const GRATUITY_CAP = 2000000;

    /** The sheet's details, filled in from the employee. */
    public static function defaults(Employee $employee): array
    {
        $employee->loadMissing(['position', 'department', 'salaryElements', 'shift']);
        $relieving = CarbonImmutable::parse($employee->separation_date ?? today());
        $last = $relieving->startOfMonth();
        $previous = $last->subMonth();

        $slips = Payslip::where('employee_id', $employee->id)->where(fn ($q) => $q->whereDate('month', $previous)->orWhereDate('month', $last))
            ->orderBy('id')->get()->keyBy(fn (Payslip $p) => $p->month->format('Y-m'));
        $prev = $slips[$previous->format('Y-m')] ?? null;
        $cur = $slips[$last->format('Y-m')] ?? null;

        // Earnings: the salary structure first, then anything else the payslips paid (PH wages, OT ...).
        $labels = config('employee.gross_elements');
        $rows = [];
        $order = array_flip(array_keys($labels));
        foreach ($employee->salaryElements->sortBy(fn ($e) => $order[$e->element] ?? 99) as $element) {
            if ($element->element === 'bonus' || (float) $element->monthly == 0.0) {
                continue; // bonus % of Basic: the amount is in the payslips as BONUS
            }
            $rows[$element->element] = ['label' => self::label($labels[$element->element] ?? $element->element), 'standard' => (float) $element->monthly, 'previous' => 0.0, 'last' => 0.0];
        }
        foreach (['previous' => $prev, 'last' => $cur] as $column => $slip) {
            foreach ($slip?->earnings ?? [] as $line) {
                $key = $line['key'];
                $rows[$key] ??= ['label' => self::label($labels[$key] ?? preg_replace('/\s*\(.*\)$/', '', $line['label'])), 'standard' => 0.0, 'previous' => 0.0, 'last' => 0.0];
                $rows[$key][$column] += (float) $line['amount'];
            }
        }
        $earnings = self::fit(array_values($rows), self::EARNING_ROWS, fn ($a, $b) => ['label' => 'Other earnings', 'standard' => $a['standard'] + $b['standard'], 'previous' => $a['previous'] + $b['previous'], 'last' => $a['last'] + $b['last']]);

        // Deductions: what the two payslips deducted, then notice days short and canteen as on the sheet.
        $cuts = [];
        foreach ([$prev, $cur] as $slip) {
            foreach ($slip?->deductions ?? [] as $line) {
                $cuts[$line['key']] ??= ['label' => self::deductionLabel($line['key'], $line['label']), 'amount' => 0.0];
                $cuts[$line['key']]['amount'] += (float) $line['amount'];
            }
        }
        $cuts = self::fit(array_values($cuts), self::DEDUCTION_ROWS - 2, fn ($a, $b) => ['label' => 'Other deductions', 'amount' => $a['amount'] + $b['amount']]);
        $cuts[] = ['label' => 'Notice Days Short', 'amount' => 0.0, 'key' => 'notice'];
        $cuts[] = ['label' => 'Canteen', 'amount' => 0.0];

        $basic = (float) ($employee->salaryElements->firstWhere('element', 'basic')?->monthly ?? 0);
        $basicDa = $basic + (float) ($employee->salaryElements->firstWhere('element', 'da')?->monthly ?? 0);
        $joined = $employee->date_of_joining ? CarbonImmutable::parse($employee->date_of_joining) : null;

        return [
            'name' => $employee->full_name,
            'code' => (string) $employee->employee_code,
            'designation' => collect([$employee->position?->name, $employee->department?->name])->filter()->implode(' & '),
            'joining' => $joined?->toDateString() ?? '',
            'relieving' => $relieving->toDateString(),
            'resignation' => '',
            'paid_days' => (float) ($cur?->attendance['paid_days'] ?? 0),
            'arrears' => 0.0,
            'notice_days' => 0.0,
            'previous_month' => $previous->format('Y-m'),
            'last_month' => $last->format('Y-m'),
            'basic' => $basic,
            'basic_da' => $basicDa,
            'earnings' => $earnings,
            'deductions' => $cuts,
            'pl_days' => self::plDays($employee, $relieving),
            'coff_hours' => app(MonthlyAttendance::class)->compOffBalance($employee, $relieving->year) * 8.0,
            'pf' => $employee->uan_code ? 'UAN '.$employee->uan_code : '',
            'payslips' => array_values(array_filter([$prev ? $previous->format('M Y') : null, $cur ? $last->format('M Y') : null])),
        ];
    }

    /** Every total on the sheet from the (possibly edited) values. */
    public static function totals(array $v): array
    {
        $earnings = array_values($v['earnings'] ?? []);
        $standard = array_sum(array_map(fn ($r) => (float) ($r['standard'] ?? 0), $earnings));
        $previous = array_sum(array_map(fn ($r) => (float) ($r['previous'] ?? 0), $earnings));
        $last = array_sum(array_map(fn ($r) => (float) ($r['last'] ?? 0), $earnings));
        $totalA = $previous + $last;
        $total = $totalA + (float) ($v['arrears'] ?? 0);
        $basic = (float) ($v['basic'] ?? 0);
        $pl = $basic * (float) ($v['pl_days'] ?? 0) / 26;
        $coff = $basic / 31 / 8 * (float) ($v['coff_hours'] ?? 0);
        $deductions = array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), $v['deductions'] ?? []));
        $earned = $total + $pl + $coff;
        [$gratuityYears, $gratuity] = self::gratuity($v);

        return [
            'standard' => $standard, 'previous' => $previous, 'last' => $last, 'total_a' => $totalA, 'total' => $total,
            'pl' => $pl, 'coff' => $coff, 'total_b' => $pl + $coff,
            'earned' => $earned, 'deductions' => $deductions, 'net' => round($earned - $deductions),
            'service' => self::service($v), 'gratuity_years' => $gratuityYears, 'gratuity' => $gratuity,
        ];
    }

    /** Service period in years, to one decimal as the sheet shows it. */
    public static function service(array $v): float
    {
        if (empty($v['joining']) || empty($v['relieving'])) {
            return 0.0;
        }

        return round(CarbonImmutable::parse($v['joining'])->diffInDays(CarbonImmutable::parse($v['relieving'])->addDay()) / 365.25, 1);
    }

    /**
     * Gratuity under the Payment of Gratuity Act: after 5 years' service; each completed
     * year, and a last part-year of more than 6 months, earns 15 days' Basic + DA (÷ 26).
     *
     * @return array{0: ?int, 1: ?float} years and amount, null when not yet eligible
     */
    public static function gratuity(array $v): array
    {
        if (empty($v['joining']) || empty($v['relieving'])) {
            return [null, null];
        }
        $from = CarbonImmutable::parse($v['joining']);
        $to = CarbonImmutable::parse($v['relieving'])->addDay();
        $years = (int) $from->diffInYears($to);
        if ($years < 5) {
            return [null, null];
        }
        if ($from->addYears($years)->addMonths(6)->lt($to)) {
            $years++;
        }

        return [$years, min(self::GRATUITY_CAP, round((float) ($v['basic_da'] ?? $v['basic'] ?? 0) * 15 / 26 * $years))];
    }

    /**
     * The Excel file: the firm's sheet with each cell filled in, keeping its style. Totals are
     * formulas (with their values), so a figure changed in Excel works through the sheet.
     */
    public static function xlsx(array $v, string $path): void
    {
        $t = self::totals($v);
        $cells = [];
        $num = function (string $ref, $value) use (&$cells) { $cells[$ref] = ['num', (float) $value]; };
        $formula = function (string $ref, string $f, $value) use (&$cells) { $cells[$ref] = ['formula', $f, $value]; };
        $date = function (string $ref, ?string $value) use (&$cells) { $cells[$ref] = $value ? ['num', self::serial($value)] : ['empty']; };

        $cells['B5'] = ['text', (string) ($v['name'] ?? '')];
        $cells['B6'] = ['text', (string) ($v['code'] ?? '')];
        $cells['B7'] = ['text', (string) ($v['designation'] ?? '')];
        $num('H7', $t['service']);
        $date('B8', $v['joining'] ?? null);
        $date('H8', $v['relieving'] ?? null);
        $date('B9', $v['resignation'] ?? null);
        $num('B10', $v['paid_days'] ?? 0);
        $num('E10', $v['arrears'] ?? 0);
        $num('H10', $v['notice_days'] ?? 0);
        $date('D12', ($v['previous_month'] ?? '') ? $v['previous_month'].'-01' : null);
        $date('E12', ($v['last_month'] ?? '') ? $v['last_month'].'-01' : null);

        $earnings = array_values($v['earnings'] ?? []);
        for ($i = 0; $i < self::EARNING_ROWS; $i++) {
            $r = 13 + $i;
            $row = $earnings[$i] ?? null;
            $cells["A$r"] = ['text', (string) ($row['label'] ?? '')];
            foreach (['B' => 'standard', 'D' => 'previous', 'E' => 'last'] as $col => $key) {
                $cells["$col$r"] = $row ? ['num', (float) ($row[$key] ?? 0)] : ['empty'];
            }
            $cells["F$r"] = $row ? ['formula', "D$r+E$r", (float) ($row['previous'] ?? 0) + (float) ($row['last'] ?? 0)] : ['empty'];
        }
        $deductions = array_values($v['deductions'] ?? []);
        for ($i = 0; $i < self::DEDUCTION_ROWS; $i++) {
            $r = 13 + $i;
            $row = $deductions[$i] ?? null;
            $cells["G$r"] = ['text', (string) ($row['label'] ?? '')];
            $cells["H$r"] = $row ? ['num', (float) ($row['amount'] ?? 0)] : ['empty'];
        }
        $formula('B25', 'SUM(B13:B23)', $t['standard']);
        $formula('D25', 'SUM(D13:D23)', $t['previous']);
        $formula('E25', 'SUM(E13:E23)', $t['last']);
        $formula('F25', 'SUM(F13:F23)', $t['total_a']);
        $formula('H25', 'SUM(H13:H22)', $t['deductions']);
        $formula('E26', 'F25+E10', $t['total']);
        $basic = self::number((float) ($v['basic'] ?? 0));
        $num('E28', $v['pl_days'] ?? 0);
        $formula('G28', "$basic*E28/26", $t['pl']);
        $num('E29', $v['coff_hours'] ?? 0);
        $formula('G29', "$basic/31/8*E29", $t['coff']);
        $formula('G30', 'G28+G29', $t['total_b']);
        $formula('B32', 'E26+G30', $t['earned']);
        $formula('B33', 'H25', $t['deductions']);
        $formula('B34', 'ROUND(B32-B33,0)', $t['net']);
        $cells['B38'] = $t['gratuity_years'] === null ? ['text', 'NA'] : ['num', $t['gratuity_years']];
        $cells['B39'] = $t['gratuity'] === null ? ['text', 'NA'] : ['num', $t['gratuity']];
        $cells['B40'] = ['text', (string) ($v['pf'] ?? '')];

        if (! copy(resource_path('templates/full-and-final.xlsx'), $path)) {
            throw new \RuntimeException('Could not copy the F&F template.');
        }
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        foreach ($cells as $ref => $cell) {
            $sheet = preg_replace_callback('/<c r="'.$ref.'"( s="\d+")?(?: t="\w+")?(?:\/>|>.*?<\/c>)/s', function ($m) use ($ref, $cell) {
                $open = '<c r="'.$ref.'"'.($m[1] ?? '');
                $esc = fn ($x) => htmlspecialchars((string) $x, ENT_XML1 | ENT_QUOTES, 'UTF-8');

                return match ($cell[0]) {
                    'empty' => $open.'/>',
                    'text' => $cell[1] === '' ? $open.'/>' : $open.' t="inlineStr"><is><t xml:space="preserve">'.$esc($cell[1]).'</t></is></c>',
                    'num' => $open.'><v>'.self::number($cell[1]).'</v></c>',
                    'formula' => $open.'><f>'.$esc($cell[1]).'</f><v>'.self::number((float) $cell[2]).'</v></c>',
                };
            }, $sheet, 1, $count);
            if ($count !== 1) {
                throw new \RuntimeException("The F&F template has no cell $ref.");
            }
        }
        // Open on the top of the sheet.
        $sheet = str_replace(' topLeftCell="A13"', '', $sheet);
        $sheet = preg_replace('/<selection activeCell="[^"]+" sqref="[^"]+"\/>/', '<selection activeCell="B5" sqref="B5"/>', $sheet);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->addFromString('xl/workbook.xml', str_replace('<calcPr calcId="145621" concurrentCalc="0"/>', '<calcPr calcId="145621" concurrentCalc="0" fullCalcOnLoad="1"/>', $zip->getFromName('xl/workbook.xml')));
        $zip->close();
    }

    /** A number as Excel stores it: no exponent, no trailing zeros. */
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** A date as an Excel day number (1900 system). */
    private static function serial(string $date): int
    {
        return (int) CarbonImmutable::parse('1899-12-30')->diffInDays(CarbonImmutable::parse($date));
    }

    /** Privilege / earned leave left in the year of leaving. */
    private static function plDays(Employee $employee, CarbonImmutable $relieving): float
    {
        $type = LeaveType::where('company_id', $employee->company_id)->get()
            ->first(fn (LeaveType $t) => in_array(strtoupper((string) $t->code), ['PL', 'EL'], true) || preg_match('/privilege|earned/i', $t->name));
        if (! $type) {
            return 0.0;
        }

        return max(0.0, (float) (app(LeaveBalances::class)->forYear(collect([$employee->id]), collect([$type]), $relieving->year)[$employee->id][$type->id]['balance'] ?? 0));
    }

    /** "House Rent Allowance (HRA)" → "HRA"; "CONVEYANCE" → "Conveyance". */
    private static function label(string $label): string
    {
        if (preg_match('/\(([A-Z.]{2,6})\)$/', $label, $m)) {
            return $m[1];
        }

        return $label === strtoupper($label) ? ucwords(strtolower($label)) : $label;
    }

    private static function deductionLabel(string $key, string $label): string
    {
        return ['pf' => 'P.F.', 'pt' => 'P.Tax', 'esi' => 'ESIC'][$key] ?? self::label($label);
    }

    /** At most $rows lines: the rest added into the last one. */
    private static function fit(array $lines, int $rows, callable $merge): array
    {
        if (count($lines) <= $rows) {
            return $lines;
        }
        $kept = array_slice($lines, 0, $rows - 1);
        $rest = array_slice($lines, $rows - 1);
        $kept[] = array_reduce(array_slice($rest, 1), $merge, $merge($rest[0], array_map(fn ($x) => is_string($x) ? '' : 0.0, $rest[0])));

        return $kept;
    }
}
