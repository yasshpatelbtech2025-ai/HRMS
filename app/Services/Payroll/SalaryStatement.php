<?php

namespace App\Services\Payroll;

use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Support\Activity;
use App\Support\SheetImport;
use App\Support\TableExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A generated salary in Srympex's "Salary Generate" format (Format- Salary Generate.xlsx):
 * Sl No, name, Emp ID, payable days, LOP, OT hours, PH present days, then the earnings
 * (Basic, HRA, Conveyance, Gross = H+I+J, Bonus, Leave, Overtime wages, PH present wages,
 * Total earnings), the deductions (PF, ESIC, PT, total), net salary and the employer's
 * contributions. A salary adjustment deducted (Payroll › Salary adjustments) gets a column headed with its own
 * name; other lines outside these columns (allowance, round off, LWF, advances, loans, TDS...) go in
 * "Other earnings" / "Other deductions", shown only when a month has them, so the totals always match the payslips.
 */
class SalaryStatement
{
    /** Earning line keys => column; a key not listed is "other". */
    private const EARNINGS = ['basic' => 'basic', 'hra' => 'hra', 'conveyance' => 'conveyance', 'bonus' => 'bonus', 'bonus_amount' => 'bonus', 'leave' => 'leave', 'overtime' => 'overtime', 'ph_wages' => 'ph_wages'];

    private const DEDUCTIONS = ['pf' => 'pf', 'esi' => 'esi', 'pt' => 'pt'];

    private const EMPLOYER = ['employer_eps' => 'eps', 'employer_epf' => 'epf', 'employer_pf_admin' => 'pf_admin', 'employer_esi' => 'employer_esi'];

    /**
     * The columns in order: key => [heading, group, kind]; kind is days, money, or a formula over other keys.
     *
     * @param  array<string, string>  $adjustments  the month's salary adjustments deducted: column key => their name
     * @return array<string, array{0: string, 1: string, 2: string|list<string>}>
     */
    public static function columns(bool $otherEarnings = false, bool $otherDeductions = false, bool $daramic = false, array $adjustments = []): array
    {
        $adjustmentColumns = array_map(fn (string $name) => [$name, 'Deductions', 'money'], $adjustments);
        // Daramic's sheet has Canteen, Travelling and LWF after ESIC (the canteen and travelling salary adjustments, and LWF).
        $daramicColumns = $daramic ? [
            'canteen' => ['Canteen', 'Deductions', 'money'],
            'travelling' => ['Travelling', 'Deductions', 'money'],
            'lwf' => ['LWF', 'Deductions', 'money'],
        ] : [];

        return [
            'sl' => ['Sl No', '', 'sl'],
            'name' => ['Employee Name', '', 'text'],
            'code' => ['Emp ID', '', 'text'],
            'paid_days' => ['Payable Days', '', 'days'],
            'lop' => ['LOP', '', 'days'],
            'ot_hours' => ['OT hours', '', 'days'],
            'ph_days' => ['PH Present', '', 'days'],
            'basic' => ['Basic', 'Earnings', 'money'],
            'hra' => ['HRA', 'Earnings', 'money'],
            'conveyance' => ['Conveyance', 'Earnings', 'money'],
            'gross' => ['Gross(H+I+J)', 'Earnings', ['basic', 'hra', 'conveyance']],
            'bonus' => ['Bonus', 'Earnings', 'money'],
            'leave' => ['Leave', 'Earnings', 'money'],
            'overtime' => ['Overtime wages', 'Earnings', 'money'],
            'ph_wages' => ['PH Present Wages', 'Earnings', 'money'],
        ] + ($otherEarnings ? ['other_earnings' => ['Other earnings', 'Earnings', 'money']] : []) + [
            'total_earnings' => [$otherEarnings ? 'Total Earnings(K+L+M+N+O+P)' : 'Total Earnings(K+L+M+N+O)', 'Earnings', ['gross', 'bonus', 'leave', 'overtime', 'ph_wages', ...($otherEarnings ? ['other_earnings'] : [])]],
            'pf' => ['PF Ded', 'Deductions', 'money'],
            'esi' => ['ESIC Ded', 'Deductions', 'money'],
        ] + $daramicColumns + [
            'pt' => ['PT Ded', 'Deductions', 'money'],
        ] + $adjustmentColumns + ($otherDeductions ? ['other_deductions' => ['Other deductions', 'Deductions', 'money']] : []) + [
            'total_deductions' => ['Tot Deduction', 'Deductions', ['pf', 'esi', ...array_keys($daramicColumns), 'pt', ...array_keys($adjustmentColumns), ...($otherDeductions ? ['other_deductions'] : [])]],
            'net' => ['Net Salary', '', 'net'],
            'eps' => ['Employer EPS (8.33%)', 'Employer Contribution', 'money'],
            'epf' => ['Employer EPF (3.67%)', 'Employer Contribution', 'money'],
            'pf_admin' => ['Employer PF admin & EDLI (1%)', 'Employer Contribution', 'money'],
            'employer_esi' => ['Employer ESI (3.25%)', 'Employer Contribution', 'money'],
        ];
    }

    /**
     * @return array{columns: array<string, array>, rows: Collection<int, array>, totals: array<string, float>}
     */
    public static function for(SalarySheet $sheet): array
    {
        $sheet->loadMissing(['company', 'payslips.employee']);
        $daramic = (bool) preg_match('/daramic/i', (string) $sheet->company->establishment_name);
        // Daramic: canteen and travelling adjustments and LWF in columns of their own (else in "Other deductions").
        $deductionColumn = fn (array $line) => match (true) {
            ! $daramic => null,
            explode(':', $line['key'])[0] === 'lwf' => 'lwf',
            explode(':', $line['key'])[0] === 'adjustment' && stripos((string) $line['label'], 'canteen') !== false => 'canteen',
            explode(':', $line['key'])[0] === 'adjustment' && stripos((string) $line['label'], 'travel') !== false => 'travelling',
            default => null,
        } ?? (explode(':', $line['key'])[0] === 'adjustment' && trim((string) $line['label']) !== '' ? 'adjustment:'.mb_strtolower(trim((string) $line['label'])) : null);
        // Each salary adjustment deducted: its column, headed with its name as first written.
        $adjustments = [];
        foreach ($sheet->payslips as $p) {
            foreach ($p->deductions as $line) {
                if (str_starts_with((string) $deductionColumn($line), 'adjustment:') && (float) $line['amount'] != 0) {
                    $adjustments[$deductionColumn($line)] ??= trim((string) $line['label']);
                }
            }
        }
        $rows = $sheet->payslips->sortBy(fn (Payslip $p) => $p->employee->employee_code)->values()->map(function (Payslip $p, int $i) use ($deductionColumn) {
            $row = ['sl' => $i + 1, 'uuid' => $p->uuid, 'name' => $p->employee->full_name, 'code' => $p->employee->employee_code,
                'paid_days' => (float) ($p->attendance['paid_days'] ?? 0),
                'lop' => (float) ($p->attendance['lop'] ?? 0) + (float) ($p->attendance['unpaid_leave'] ?? 0),
                'ot_hours' => (float) ($p->attendance['ot_hours'] ?? 0),
                'ph_days' => (float) ($p->attendance['ph_days'] ?? 0),
            ];
            foreach ([[$p->earnings, self::EARNINGS, 'other_earnings'], [$p->deductions, self::DEDUCTIONS, 'other_deductions'], [$p->employer, self::EMPLOYER, null]] as [$lines, $map, $other]) {
                foreach ($lines as $line) {
                    $column = ($other === 'other_deductions' ? $deductionColumn($line) : null) ?? $map[explode(':', $line['key'])[0]] ?? $other;
                    if ($column) {
                        $row[$column] = round(($row[$column] ?? 0) + (float) $line['amount'], 2);
                    }
                }
            }
            $row['gross'] = round(($row['basic'] ?? 0) + ($row['hra'] ?? 0) + ($row['conveyance'] ?? 0), 2);
            // The payslip's own totals, so the sheet always matches what was paid.
            $row['total_earnings'] = (float) $p->gross_earnings;
            $row['total_deductions'] = (float) $p->total_deductions;
            $row['net'] = (float) $p->net_pay;

            return $row;
        });

        $columns = self::columns($rows->contains(fn ($r) => ($r['other_earnings'] ?? 0) != 0), $rows->contains(fn ($r) => ($r['other_deductions'] ?? 0) != 0), $daramic, $adjustments);
        $totals = [];
        foreach ($columns as $key => [, , $kind]) {
            if (! in_array($kind, ['sl', 'text'], true)) {
                $totals[$key] = round($rows->sum(fn ($r) => $r[$key] ?? 0), 2);
            }
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals];
    }

    /**
     * The month as the format's Excel sheet (with its formulas) or a CSV.
     */
    public static function download(SalarySheet $sheet, string $format = 'xlsx'): StreamedResponse
    {
        $data = self::for($sheet);
        $basename = 'salary-'.$sheet->month->format('Y-m').'-'.Str::slug($sheet->company->establishment_name);

        if ($format === 'csv') {
            $columns = $data['columns'];

            return TableExport::download('csv', $basename, array_column($columns, 0),
                $data['rows']->map(fn ($r) => array_map(fn ($k) => $r[$k] ?? 0, array_keys($columns)))
                    ->push(array_map(fn ($k) => match ($k) { 'name' => 'Total', 'sl', 'code' => '', default => $data['totals'][$k] }, array_keys($columns))));
        }

        Activity::record('exported', description: "{$basename}.xlsx");

        return response()->streamDownload(function () use ($data) {
            $columns = $data['columns'];
            $keys = array_keys($columns);
            $letter = fn (string $key) => \OpenSpout\Writer\Common\Helper\CellHelper::getColumnLettersFromColumnIndex(array_search($key, $keys, true));
            $border = new Border(...array_map(fn ($n) => new BorderPart($n), [BorderName::TOP, BorderName::RIGHT, BorderName::BOTTOM, BorderName::LEFT]));
            $cellStyle = (new Style)->withBorder($border)->withFontSize(10);
            $head = $cellStyle->withFontBold(true)->withCellAlignment(CellAlignment::CENTER)->withCellVerticalAlignment(CellVerticalAlignment::CENTER)->withShouldWrapText(true);
            $money = $cellStyle->withFormat('#,##0.00');
            $days = $cellStyle->withFormat('0.##');
            $total = $money->withFontBold(true);
            $totalDays = $days->withFontBold(true);

            $writer = SheetImport::writer(function (Options $options) use ($columns, $keys) {
                foreach ($keys as $i => $key) {
                    $options->setColumnWidth(match ($key) { 'sl' => 5.7, 'name' => 26, 'code' => 10, 'paid_days', 'lop', 'ot_hours', 'ph_days' => 9, default => 12 }, $i + 1);
                }
                // The group headings over their columns, as in the format.
                foreach (collect($keys)->groupBy(fn ($k) => $columns[$k][1]) as $group => $members) {
                    if ($group !== '') {
                        $options->mergeCells(array_search($members->first(), $keys, true), 1, array_search($members->last(), $keys, true), 1);
                    }
                }
            });
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Salary');
            $writer->getCurrentSheet()->setSheetView((new SheetView)->withFreezeRow(3)->withFreezeColumn('D'));

            $groups = [];
            foreach ($keys as $key) {
                $group = $columns[$key][1];
                $groups[] = $group !== '' && ! in_array($group, $groups, true) ? $group : '';
            }
            $writer->addRow(new Row(array_map(fn ($g) => Cell::fromValue($g, $g === '' ? null : $head), $groups)));
            $writer->addRow(new Row(array_map(fn ($c) => Cell::fromValue($c[0], $head), array_values($columns)), 52));

            $first = 3;
            $last = $first + $data['rows']->count() - 1;
            foreach ($data['rows'] as $i => $row) {
                $r = $first + $i;
                $cells = [];
                $same = fn (float $a, float $b) => abs($a - $b) < 0.005;
                foreach ($columns as $key => [, , $kind]) {
                    $value = $row[$key] ?? 0;
                    $difference = ($row['total_earnings'] ?? 0) - ($row['total_deductions'] ?? 0);
                    $cells[] = match (true) {
                        $kind === 'sl' => Cell::fromValue($value, $cellStyle),
                        $kind === 'text' => new Cell\StringCell((string) $value, $cellStyle),
                        $kind === 'days' => Cell::fromValue($value, $days),
                        // Net salary as paid: some sites pay whole rupees (Amneal: 19,348.34 is paid as 19,348).
                        $kind === 'net' && $same($difference, $value) => new FormulaCell("={$letter('total_earnings')}{$r}-{$letter('total_deductions')}{$r}", $value, $money),
                        $kind === 'net' && $same(round($difference), $value) => new FormulaCell("=ROUND({$letter('total_earnings')}{$r}-{$letter('total_deductions')}{$r},0)", $value, $money),
                        // A total is a formula when its parts add up to what the payslip says; otherwise the payslip's figure.
                        is_array($kind) && $same(array_sum(array_map(fn ($k) => $row[$k] ?? 0, $kind)), $value) => new FormulaCell('='.implode('+', array_map(fn ($k) => $letter($k).$r, $kind)), $value, $money),
                        default => Cell::fromValue($value, $money),
                    };
                }
                $writer->addRow(new Row($cells));
            }

            $cells = [];
            foreach ($columns as $key => [, , $kind]) {
                $cells[] = match (true) {
                    $key === 'name' => Cell::fromValue('Total', $total),
                    in_array($kind, ['sl', 'text'], true) => Cell::fromValue('', $cellStyle),
                    $data['rows']->isEmpty() => Cell::fromValue(0, $kind === 'days' ? $totalDays : $total),
                    default => new FormulaCell("=SUM({$letter($key)}{$first}:{$letter($key)}{$last})", $data['totals'][$key], $kind === 'days' ? $totalDays : $total),
                };
            }
            $writer->addRow(new Row($cells));
            $writer->close();
        }, $basename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
