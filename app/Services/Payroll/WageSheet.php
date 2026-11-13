<?php

namespace App\Services\Payroll;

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
 * A month's generated salary as the Form 17 wage sheet the sites are sent
 * (Excel): the firm and site on top, then per employee the attendance, wage
 * rates, earnings, deductions, net pay, employer cost (CTC) and the UAN, ESIC,
 * bank and Aadhar details, with a total row.
 */
class WageSheet
{
    /** The row the column headings are on (group names on the row above). */
    private const HEADING_ROW = 7;

    public static function download(SalarySheet $sheet): StreamedResponse
    {
        $chart = SalaryChart::for($sheet);
        $sheet->loadMissing('payslips.employee.salaryElements', 'payslips.employee.department', 'payslips.employee.subDepartment');
        $rows = $chart['rows']->values();
        $rates = $rows->map(fn ($row) => WageSlip::rates($row['payslip']));
        $rateLabels = $rates->flatMap(fn ($r) => array_column($r['lines'], 'label'))->unique()->values()->all();

        // Group => column headings; each row below fills them in the same order.
        $groups = [
            '' => ['Sr No', 'Name', 'Emp. Code', 'Department', 'Designation', 'DOJ'],
            'Attendance' => ['Days in month', 'Present days', 'Week offs', 'Holidays', 'LOP', 'Paid days', 'OT hrs'],
            'Salary Structure (rate)' => ['Rate per', ...$rateLabels, 'Bonus', 'Gross rate'],
            'Earnings' => [...$chart['earnings'], 'Gross Salary'],
            'Deductions' => [...$chart['deductions'], 'Total Deductions'],
            'Net Payable' => ['Net Payable'],
            'CTC' => [...$chart['employer'], 'CTC'],
            'Employee details' => ['UAN', 'ESIC No', 'Bank A/C No', 'IFSC Code', 'Bank Name', 'Email ID', 'Contact No', 'Aadhar No'],
        ];

        $lines = $rows->map(function (array $row, int $i) use ($chart, $rates, $rateLabels) {
            /** @var Payslip $p */
            $p = $row['payslip'];
            $e = $p->employee;
            $a = $p->attendance;
            $rate = $rates[$i];
            $byLabel = collect($rate['lines'])->pluck('amount', 'label');
            $employer = array_sum($row['employer']);

            return [
                $i + 1, $e->full_name, $e->employee_code, $e->subDepartment?->name ?? $e->department?->name, $e->position?->name, $e->date_of_joining?->format('d-m-Y'),
                $a['days_in_month'] ?? null, ($a['present'] ?? 0) + ($a['half_days'] ?? 0) / 2, $a['week_offs'] ?? 0, $a['holidays'] ?? 0,
                ($a['lop'] ?? 0) + ($a['unpaid_leave'] ?? 0), $a['paid_days'] ?? 0, $a['ot_hours'] ?? 0,
                $rate['per'] === __('per day') ? 'Day' : 'Month',
                ...array_map(fn ($label) => isset($byLabel[$label]) ? round($byLabel[$label], 2) : null, $rateLabels),
                round($rate['total'] - array_sum($byLabel->all()), 2) ?: null, round($rate['total'], 2),
                ...array_map(fn ($l) => $row['earnings'][$l] ?? null, $chart['earnings']), $row['gross'],
                ...array_map(fn ($l) => $row['deductions'][$l] ?? null, $chart['deductions']), $row['total_deductions'],
                $row['net'],
                ...array_map(fn ($l) => $row['employer'][$l] ?? null, $chart['employer']), round($row['gross'] + $employer, 2),
                $e->uan_code, $e->ip_number, $e->account_number, $e->ifsc_code, $e->bank_name, $e->email, $e->phone, $e->aadhar_card_no,
            ];
        });

        // The total row: the sum of every number column except Sr No, the days in month and the rates.
        $width = array_sum(array_map('count', $groups));
        $noTotal = [0, 6];
        $start = count($groups['']) + count($groups['Attendance']);
        $noTotal = [...$noTotal, ...range($start, $start + count($groups['Salary Structure (rate)']) - 1)];
        $detailsFrom = $width - count($groups['Employee details']);
        $totals = array_map(function (int $col) use ($lines, $noTotal, $detailsFrom) {
            if ($col === 1) {
                return __('Total');
            }
            if (in_array($col, $noTotal, true) || $col >= $detailsFrom || $col < 6) {
                return null;
            }

            return round($lines->sum(fn ($line) => is_numeric($line[$col]) ? $line[$col] : 0), 2);
        }, range(0, $width - 1));

        $company = $sheet->company;
        $firm = Firm::query()->first();
        $name = 'wage-sheet-'.$sheet->month->format('Y-m').'-'.Str::slug($company->establishment_name).'.xlsx';
        Activity::record('exported', $sheet, $name);

        return response()->streamDownload(function () use ($groups, $lines, $totals, $company, $firm, $sheet, $width) {
            $bold = (new Style)->withFontBold(true);
            $head = (new Style)->withFontBold(true)->withShouldWrapText(true)->withBackgroundColor('F2F2F2')->withCellAlignment(CellAlignment::CENTER);
            $group = (new Style)->withFontBold(true)->withBackgroundColor('D9D9D9')->withCellAlignment(CellAlignment::CENTER);

            $writer = SheetImport::writer(function (Options $options) use ($groups, $width) {
                $options->mergeCells(0, 1, $width - 1, 1);
                $col = 0;
                foreach ($groups as $title => $columns) {
                    if ($title !== '' && count($columns) > 1) {
                        $options->mergeCells($col, self::HEADING_ROW - 1, $col + count($columns) - 1, self::HEADING_ROW - 1);
                    }
                    $col += count($columns);
                }
            });
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName($sheet->month->format('M Y'));
            $writer->getCurrentSheet()->setSheetView((new SheetView)->withFreezeRow(self::HEADING_ROW + 1)->withFreezeColumn('D'));

            $text = fn (?string $value, ?Style $style = null) => new StringCell((string) $value, $style);
            $site = collect([$company->address_line_1, $company->address_line_2, $company->village, $company->district, $company->state, $company->pin_code])->filter()->implode(', ');
            $writer->addRow(new Row([$text(__('Form 17 Wage Sheet'), (new Style)->withFontBold(true)->withFontSize(14)->withCellAlignment(CellAlignment::CENTER))]));
            $writer->addRow(new Row([$text(''), $text(__('Establishment:'), $bold), $text($firm?->establishment_name ?? ''), $text(''), $text(''), $text(__('Site name:'), $bold), $text($company->establishment_name)]));
            $writer->addRow(new Row([$text(''), $text(__('Address:'), $bold), $text($firm?->address() ?? ''), $text(''), $text(''), $text(__('Site address:'), $bold), $text($site)]));
            $writer->addRow(new Row([$text(''), $text(__('Wage period:'), $bold), $text($sheet->month->format('F Y')), $text(''), $text(''), $text(__('Status:'), $bold),
                $text($sheet->isApproved() ? __('Approved :date', ['date' => $sheet->approved_at?->format('d-m-Y')]) : __('Draft — not approved yet'))]));
            $writer->addRow(new Row([]));

            $groupRow = [];
            foreach ($groups as $title => $columns) {
                foreach ($columns as $i => $_) {
                    $groupRow[] = $text($i === 0 ? $title : '', $title === '' ? null : $group);
                }
            }
            $writer->addRow(new Row($groupRow));
            $writer->addRow(new Row(array_map(fn ($h) => $text($h, $head), array_merge(...array_values($groups))), 45));

            $cell = fn ($value, ?Style $style = null) => is_string($value) ? new StringCell($value, $style) : Cell::fromValue($value, $style);
            foreach ($lines as $line) {
                $writer->addRow(new Row(array_map($cell, $line)));
            }
            $writer->addRow(new Row(array_map(fn ($v) => $cell($v, $bold), $totals)));

            $writer->close();
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
