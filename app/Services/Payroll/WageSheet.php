<?php

namespace App\Services\Payroll;

use App\Models\AttendanceDay;
use App\Models\Firm;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Support\Activity;
use App\Support\SheetImport;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A month's generated salary as the Form 17 Register of Wages the sites are
 * sent (Excel), laid out as the Agrawal Metal 26-27 wage sheet: contractor,
 * address, wage month and site on top; per employee the attendance, salary
 * structure (rates), earnings, OT, PH, deductions, arrear, net payable,
 * employer PF / ESIC and CTC, and the bank details; then a total row.
 */
class WageSheet
{
    /** The row the column headings are on (group names on the row above, beside the site name). */
    private const HEADING_ROW = 6;

    /** Earning keys with columns of their own; every other salary element gets one only when someone has it. */
    private const MAIN = ['basic', 'hra', 'conveyance'];

    /** The headings' blue, as on the TOESL wages sheet (Excel's light "Aqua, Accent 5" under the group names). */
    public const HEADING_FILL = 'DBEEF4';

    public const GROUP_FILL = 'B7DEE8';

    public static function download(SalarySheet $sheet): StreamedResponse
    {
        // Daramic gets its own sheet, laid out as theirs (it is on the wage register too, but not a TOESL site).
        if (DaramicWageSheet::applies($sheet)) {
            return DaramicWageSheet::download($sheet);
        }
        // A TOESL site whose salary follows the wage register (Amneal, Songwon …) gets the TOESL wages sheet, laid out and printing as theirs.
        if (\App\Services\Finance\ExpenseSheet::group($sheet->company) === 'Toesl'
            && \App\Models\PayrollSetting::firstOrNew(['company_id' => $sheet->company_id])->usesWageRegister()) {
            return ToeslWageSheet::download($sheet);
        }
        ['groups' => $groups, 'lines' => $lines, 'totals' => $totals, 'width' => $width] = self::table($sheet);

        $company = $sheet->company;
        $firm = Firm::query()->first();
        $file = 'wage-sheet-'.$sheet->month->format('Y-m').'-'.Str::slug($company->establishment_name).'.xlsx';
        Activity::record('exported', $sheet, $file);

        return self::stream($sheet, $groups, $lines, $totals, $width, $company, $firm, $file);
    }

    /**
     * The register's column groups (group => headings), one line per employee (values in heading order) and the
     * total row; shared by the Excel download and the Compliance › Form 17 page.
     *
     * @return array{groups: array<string, list<string>>, lines: \Illuminate\Support\Collection<int, list<mixed>>, totals: list<mixed>, width: int, money: list<int>}
     */
    public static function table(SalarySheet $sheet): array
    {
        $sheet->load(['company', 'payslips.employee.position', 'payslips.employee.salaryElements', 'payslips.employee.department', 'payslips.employee.subDepartment']);
        $payslips = $sheet->payslips->sortBy(fn (Payslip $p) => $p->employee->employee_code)->values();

        $sum = fn (array $lines, \Closure $match) => round(collect($lines)->filter(fn ($l) => $match(explode(':', $l['key'])[0], $l))->sum('amount'), 2);
        $key = fn (string ...$keys) => fn (string $k) => in_array($k, $keys, true);

        // Holiday work from the attendance sheet: a PH day with hours in the OT row, a PH marked worked, or 2PH.
        $holidayDays = AttendanceDay::whereIn('employee_id', $payslips->pluck('employee_id'))
            ->whereDate('work_date', '>=', $sheet->month)->whereDate('work_date', '<=', $sheet->month->endOfMonth())
            ->where(fn ($q) => $q->where('holiday_worked', true)->orWhere('code', '2PH')->orWhere(fn ($q) => $q->where('code', 'PH')->where('ot_hours', '>', 0)))
            ->get()->groupBy('employee_id');

        // Salary elements besides basic / HRA / conveyance that anyone on the sheet has (DA, special allowance, washing …).
        $bonusKeys = ['bonus', 'bonus_amount'];
        $extra = collect(config('employee.gross_salary_elements'))
            ->reject(fn ($e) => in_array($e, [...self::MAIN, ...$bonusKeys], true))
            ->filter(fn ($e) => $payslips->contains(fn (Payslip $p) => $sum($p->earnings, $key($e)) > 0 || (float) ($p->employee->salaryElements->firstWhere('element', $e)?->{$p->pay_frequency === 'daily' ? 'daily' : 'monthly'} ?? 0) > 0))
            ->values()->all();
        $elements = [...self::MAIN, ...$extra];
        $name = fn (string $e) => match ($e) { 'basic' => 'Basic', 'hra' => 'HRA', 'conveyance' => 'Conveyance', default => Str::headline(str_replace('_allowance', '', $e)) };

        $daily = $payslips->every(fn (Payslip $p) => $p->pay_frequency === 'daily');
        $monthly = $payslips->every(fn (Payslip $p) => $p->pay_frequency !== 'daily');
        $per = $daily ? ' Per Day' : ($monthly ? ' Per Month' : ' Rate');

        // Deductions without a column of their own (advance, loan, TDS, others) go in "Other Deductions" when anyone has one.
        $known = ['pf', 'pt', 'esi', 'lwf'];
        $isPfAdjustment = fn (string $k, array $l) => $k === 'vpf' || ($k === 'adjustment' && preg_match('/\bP\.?F\b/i', $l['label']));
        // Lechler's sheet has a Canteen column next to ESIC: the month's canteen deductions (Payroll › Salary adjustments).
        $hasCanteen = (bool) preg_match('/lechler/i', (string) $sheet->company->establishment_name);
        $isCanteen = fn (string $k, array $l) => $hasCanteen && $k === 'adjustment' && stripos((string) $l['label'], 'canteen') !== false;
        // A salary adjustment deducted (Payroll › Salary adjustments) gets a column headed with its own name, e.g. "Canteen Deduction".
        $adjustmentName = fn (array $l) => mb_strtolower(trim((string) $l['label']));
        $isAdjustment = fn (string $k, array $l) => $k === 'adjustment' && ! $isPfAdjustment($k, $l) && ! $isCanteen($k, $l) && trim((string) $l['label']) !== '';
        $adjustments = $payslips->flatMap(fn (Payslip $p) => collect($p->deductions)->filter(fn ($l) => $isAdjustment(explode(':', $l['key'])[0], $l) && (float) $l['amount'] != 0))
            ->reduce(fn (array $names, $l) => $names + [$adjustmentName($l) => trim((string) $l['label'])], []); // as first written
        $otherDeduction = fn (string $k, array $l) => ! in_array($k, $known, true) && ! $isPfAdjustment($k, $l) && ! $isCanteen($k, $l) && ! $isAdjustment($k, $l);
        $hasOther = $payslips->contains(fn (Payslip $p) => $sum($p->deductions, $otherDeduction) > 0);

        $groups = [
            '' => ['Sr. No.', 'Emp Code', 'Employee Name', 'Department', 'Designation', 'D.O.J', 'Present Days', 'PH Taken', 'EL', 'Payable Day'],
            'Salary Structure' => [...array_map(fn ($e) => $name($e).$per, $elements), 'Bonus'.$per, 'Gross'.$per],
            'Earnings' => [...array_map($name, $elements), 'Gross Salary', 'Adv Bonus', 'Gross Salary With Advance', 'PF Gross', 'ESIC Gross'],
            'OT' => ['OT Per Hours', 'OT Hours', 'OT Earnings'],
            'PH' => ['PH', 'PH OT', 'PH Wages'],
            'Deductions' => ['PF', 'PT', 'Employee ESIC (0.75%)', ...($hasCanteen ? ['Canteen'] : []), 'PF Adjustment', 'LWF', ...array_values($adjustments), ...($hasOther ? ['Other Deductions'] : []), 'Total Deduction'],
            ' ' => ['Arrear', 'Net Payable', 'PF 13%', 'ESIC 3.25%', 'PF 13% Adjustment Claim in Invoice', 'CTC'],
            'Bank Details' => ['UAN', 'ESIC No', 'A/C No', 'IFSC Code', 'Bank Name', 'Contact No', 'Email ID', 'FIRST NAME', 'LAST NAME', 'NAME'],
        ];

        $lines = $payslips->map(function (Payslip $p, int $i) use ($holidayDays, $elements, $sum, $key, $bonusKeys, $isPfAdjustment, $otherDeduction, $hasOther, $hasCanteen, $isCanteen, $adjustments, $isAdjustment, $adjustmentName) {
            $e = $p->employee;
            $a = $p->attendance;
            $isDaily = $p->pay_frequency === 'daily';
            $column = $isDaily ? 'daily' : 'monthly';
            $rate = fn (string $el) => (float) ($e->salaryElements->firstWhere('element', $el)?->{$column} ?? 0)
                ?: ($el === 'basic' && $isDaily ? (float) $e->daily_rate : 0.0);
            $rates = array_map(fn ($el) => round($rate($el), 2), $elements);

            $paid = (float) ($a['paid_days'] ?? 0);
            $earned = array_map(fn ($el) => $sum($p->earnings, $key($el)), $elements);
            $bonus = $sum($p->earnings, $key(...$bonusKeys));
            $bonusRate = ($rate('bonus_amount') + $rate('basic') * (float) ($e->salaryElements->firstWhere('element', 'bonus')?->monthly ?? 0) / 100)
                ?: ($bonus > 0 && $paid > 0 && $isDaily ? $bonus / $paid : 0);
            $gross = round(array_sum($earned) + $sum($p->earnings, $key('round_off')), 2);
            $ot = $sum($p->earnings, $key('overtime'));
            $otHours = (float) ($a['ot_hours'] ?? 0);
            // PH: holidays worked (days); PH OT: the hours worked on them. Hours the payslip counted as overtime
            // because the sheet marked the day PH with hours in the OT row come out of OT Hours.
            $worked = $holidayDays[$e->id] ?? collect();
            $phDays = (float) ($a['ph_days'] ?? 0) ?: (float) $worked->sum(fn (AttendanceDay $d) => $d->code === '2PH' ? 2 : 1);
            if ((float) ($a['ph_hours'] ?? 0) > 0) {
                $phOt = (float) $a['ph_hours'];
            } else {
                $phOt = (float) $worked->sum('ot_hours');
                $otHours = max(0, round($otHours - $worked->where('code', 'PH')->where('holiday_worked', false)->sum('ot_hours'), 2));
            }
            $basicDa = $rate('basic') + $rate('da');
            $otRate = $otHours > 0 && $ot > 0 ? $ot / $otHours : ($isDaily ? $basicDa : $basicDa / 26) / (float) ($e->daily_hour ?: 8) * 2;
            $ph = $sum($p->earnings, $key('ph_wages'));
            $esi = $sum($p->deductions, $key('esi'));
            $employerPf = $sum($p->employer, $key('employer_eps', 'employer_epf', 'employer_pf_admin'));
            $employerEsi = $sum($p->employer, $key('employer_esi'));
            $employerOther = round((float) collect($p->employer)->sum('amount') - $employerPf - $employerEsi, 2);
            $arrear = $sum($p->earnings, fn ($k) => $k === 'adjustment');

            return [
                $i + 1, $e->employee_code, $e->full_name, $e->subDepartment?->name ?? $e->department?->name, $e->position?->name, $e->date_of_joining?->format('d-m-Y'),
                ($a['present'] ?? 0) + ($a['half_days'] ?? 0) / 2, (float) ($a['holidays'] ?? 0), (float) ($a['paid_leave'] ?? 0), $paid,
                ...$rates, round($bonusRate, 2), round(array_sum($rates) + $bonusRate, 2),
                ...$earned, $gross, $bonus, round($gross + $bonus, 2), round($earned[0] + $sum($p->earnings, $key('da')), 2),
                $esi > 0 ? round($earned[0] + $sum($p->earnings, $key('da')) + $ot + $ph, 2) : 0,
                round($otRate, 2), $otHours, $ot,
                $phDays, $phOt, $ph,
                $sum($p->deductions, $key('pf')), $sum($p->deductions, $key('pt')), $esi, ...($hasCanteen ? [$sum($p->deductions, $isCanteen)] : []), $sum($p->deductions, $isPfAdjustment), $sum($p->deductions, $key('lwf')),
                ...array_map(fn (string $name) => $sum($p->deductions, fn ($k, $l) => $isAdjustment($k, $l) && $adjustmentName($l) === $name), array_keys($adjustments)),
                ...($hasOther ? [$sum($p->deductions, $otherDeduction)] : []), (float) $p->total_deductions,
                $arrear, (float) $p->net_pay, $employerPf, $employerEsi, $employerOther ?: 0, round((float) $p->gross_earnings + (float) collect($p->employer)->sum('amount'), 2),
                $e->uan_code, $e->ip_number, $e->account_number, $e->ifsc_code, $e->bank_name, $e->phone, $e->email,
                Str::upper(trim($e->first_name.' '.$e->middle_name)), Str::upper((string) $e->last_name), Str::upper(trim($e->first_name.' '.$e->last_name)),
            ];
        });

        // The total row: every number column except Sr. No., the rates, the OT rate and the bank details.
        $width = array_sum(array_map('count', $groups));
        $rateFrom = count($groups['']);
        $rateTo = $rateFrom + count($groups['Salary Structure']) - 1;
        $otRateColumn = $rateTo + count($groups['Earnings']) + 1;
        $detailsFrom = $width - count($groups['Bank Details']);
        $totals = array_map(function (int $col) use ($lines, $rateFrom, $rateTo, $otRateColumn, $detailsFrom) {
            if ($col === 2) {
                return __('Total');
            }
            if ($col < 6 || ($col >= $rateFrom && $col <= $rateTo) || $col === $otRateColumn || $col >= $detailsFrom) {
                return null;
            }

            return round($lines->sum(fn ($line) => is_numeric($line[$col]) ? $line[$col] : 0), 2);
        }, range(0, $width - 1));

        // Amount columns (shown with two decimals on the page): everything from the rates to CTC except the OT and PH day / hour counts.
        $otHoursColumn = $otRateColumn + 1;
        $phColumn = $otRateColumn + 3;
        $money = array_values(array_diff(range($rateFrom, $detailsFrom - 1), [$otHoursColumn, $phColumn, $phColumn + 1]));

        return ['groups' => $groups, 'lines' => $lines, 'totals' => $totals, 'width' => $width, 'money' => $money];
    }

    private static function stream(SalarySheet $sheet, array $groups, $lines, array $totals, int $width, $company, ?Firm $firm, string $file): StreamedResponse
    {
        return response()->streamDownload(function () use ($groups, $lines, $totals, $company, $firm, $sheet, $width) {
            $bold = (new Style)->withFontBold(true);
            $head = (new Style)->withFontBold(true)->withShouldWrapText(true)->withBackgroundColor(self::HEADING_FILL)->withCellAlignment(CellAlignment::CENTER);
            $group = (new Style)->withFontBold(true)->withBackgroundColor(self::GROUP_FILL)->withCellAlignment(CellAlignment::CENTER);

            $writer = SheetImport::writer(function (Options $options) use ($groups, $width) {
                $options->mergeCells(0, 1, $width - 1, 1);
                $col = 0;
                foreach ($groups as $title => $columns) {
                    if (trim($title) !== '' && count($columns) > 1) {
                        $options->mergeCells($col, self::HEADING_ROW - 1, $col + count($columns) - 1, self::HEADING_ROW - 1);
                    }
                    $col += count($columns);
                }
            });
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName($sheet->month->format('M y'));
            $writer->getCurrentSheet()->setSheetView((new SheetView)->withFreezeRow(self::HEADING_ROW + 1)->withFreezeColumn('D'));

            $text = fn (?string $value, ?Style $style = null) => new StringCell((string) $value, $style);
            $site = collect([$company->address_line_1, $company->address_line_2, $company->village, $company->city, $company->district, $company->state, $company->pincode])->filter()->unique()->implode(', ');
            $writer->addRow(new Row([$text(__('Form 17 Register of Wages'), (new Style)->withFontBold(true)->withFontSize(14)->withCellAlignment(CellAlignment::CENTER))]));
            $writer->addRow(new Row([$text(__('CONTRACTOR NAME :'), $bold), $text(''), $text($firm?->establishment_name ?? '')]));
            $writer->addRow(new Row([$text(__('ADDRESS :'), $bold), $text(''), $text($firm?->address() ?? '')]));
            $writer->addRow(new Row([$text(__('WAGE MONTH :'), $bold), $text(''), $text(\App\Support\PayCycle::label($sheet->company_id, $sheet->month))]));

            // Site name on the left of the group row, the group names over their columns.
            $groupRow = [];
            foreach ($groups as $title => $columns) {
                foreach ($columns as $i => $_) {
                    $groupRow[] = $text($i === 0 ? trim($title) : '', trim($title) === '' ? null : $group);
                }
            }
            $groupRow[0] = $text(__('Site Name:'), $bold);
            $groupRow[2] = $text($company->establishment_name.($site ? ', '.$site : ''));
            $writer->addRow(new Row($groupRow));
            $writer->addRow(new Row(array_map(fn ($h) => $text($h, $head), array_merge(...array_values($groups))), 45));

            $cell = fn ($value, ?Style $style = null) => is_string($value) ? new StringCell($value, $style) : Cell::fromValue($value, $style);
            foreach ($lines as $line) {
                $writer->addRow(new Row(array_map($cell, $line)));
            }
            $writer->addRow(new Row(array_map(fn ($v) => $cell($v, $bold), $totals)));

            $writer->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
