<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Finance › Status Invoice as Excel, in the format of the company's own bill tracker
 * (resources/templates/bill-tracker.xlsx, from "Invoice Sheet.xlsx"): the "BILL TRACKER yy-yy" title, the totals
 * row above the headings, the headings, then a row per invoice with the sheet's own styles, number and date formats,
 * filter, hidden columns and its status colours (Received green, Pending red, Cancelled grey). GST, TDS, receivable
 * and pending amounts are formulas, as on the sheet.
 */
class BillTracker
{
    /** The style of each column on an invoice row, as on the sheet. */
    private const STYLES = ['A' => 27, 'B' => 28, 'C' => 29, 'D' => 27, 'E' => 30, 'F' => 31, 'G' => 32, 'H' => 33, 'I' => 34, 'J' => 34, 'K' => 34,
        'L' => 34, 'M' => 34, 'N' => 34, 'O' => 34, 'P' => 34, 'Q' => 34, 'R' => 34, 'S' => 35, 'T' => 36, 'U' => 36, 'V' => 39, 'W' => 6];

    /**
     * @param  Collection<int, array<string, mixed>>  $rows  FinanceStatusController::row() rows, with 'no'
     */
    public static function download(Collection $rows, string $year, string $filename, ?string $note = null): StreamedResponse
    {
        $xlsx = self::make($rows, $year, $note);

        return response()->streamDownload(fn () => print ($xlsx), $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** The workbook's bytes. $year: e.g. "26-27", in the title and the sheet name; $note: a line under the headings when there are no rows. */
    public static function make(Collection $rows, string $year, ?string $note = null): string
    {
        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $path = $dir.DIRECTORY_SEPARATOR.Str::random(20).'.xlsx';
        File::copy(resource_path('templates/bill-tracker.xlsx'), $path);

        try {
            $zip = new ZipArchive;
            $zip->open($path);
            $last = max(6, 5 + $rows->count());

            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            // The totals row: each total over the invoice rows.
            // The totals row: each money column added up over the invoice rows (the received date is not added up).
            $sheet = preg_replace_callback('~<c r="([A-Z]+)4" s="(\d+)"><f[^>]*?(?:/>|>[^<]*</f>)<v>[^<]*</v></c>~', function ($m) use ($rows, $last) {
                $sum = ['I' => 'base', 'K' => 'igst', 'L' => 'cgst', 'M' => 'sgst', 'N' => 'total', 'P' => 'tds', 'Q' => 'credit_note', 'R' => 'receivable', 'T' => 'received', 'U' => 'pending'][$m[1]] ?? null;

                return $sum ? "<c r=\"{$m[1]}4\" s=\"{$m[2]}\"><f>SUM({$m[1]}6:{$m[1]}{$last})</f><v>".round($rows->sum($sum), 2).'</v></c>' : "<c r=\"{$m[1]}4\" s=\"{$m[2]}\"/>";
            }, $sheet);

            $body = $rows->values()->map(fn (array $r, int $i) => self::row($r, 6 + $i))->implode('');
            if ($rows->isEmpty() && $note) {
                $body = '<row r="6" spans="1:23"><c r="B6" t="inlineStr"><is><t>'.htmlspecialchars($note, ENT_XML1).'</t></is></c></row>';
            }
            $sheet = str_replace('<!--ROWS-->', $body, $sheet);
            $sheet = str_replace('<!--CF-->', self::colours($last), $sheet);
            $sheet = preg_replace('~<dimension ref="[^"]*"/>~', '<dimension ref="A1:W'.$last.'"/>', $sheet);
            $sheet = preg_replace('~<autoFilter ref="[^"]*"/>~', '<autoFilter ref="A5:W'.$last.'"/>', $sheet);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);

            $name = 'INVOICE-'.$year;
            $workbook = $zip->getFromName('xl/workbook.xml');
            $workbook = preg_replace('~<sheet name="[^"]*"~', '<sheet name="'.$name.'"', $workbook);
            // The filter's range ($ here is Excel's, so not a preg_replace replacement).
            $workbook = preg_replace_callback('~(<definedName name="_xlnm._FilterDatabase"[^>]*>)[^<]*~', fn ($m) => $m[1]."'{$name}'!\$A\$5:\$W\${$last}", $workbook);
            $zip->addFromString('xl/workbook.xml', $workbook);
            $zip->addFromString('xl/sharedStrings.xml', str_replace('BILL TRACKER 26-27', 'BILL TRACKER '.e($year), $zip->getFromName('xl/sharedStrings.xml')));
            $zip->close();

            return File::get($path);
        } finally {
            File::delete($path);
        }
    }

    /** One invoice row, as the sheet's: values, dates as dates, and its formulas. */
    private static function row(array $r, int $n): string
    {
        $invoice = $r['invoice'] ?? null;
        $cells = [
            'A' => $r['no'], 'B' => (string) $r['company'], 'C' => (string) $r['cp'], 'D' => (string) $r['invoice_no'],
            'E' => self::serial($invoice?->invoice_date), 'F' => (string) $r['status'], 'G' => self::serial($invoice?->invoice_date?->copy()->startOfMonth()),
            // GST (%) and IGST as 0 when there is none, as on the sheet.
            'H' => (string) $r['gst_no'], 'I' => $r['base'], 'J' => (float) $r['gst_rate'],
            'K' => $r['igst'] ? ['f' => "I{$n}*J{$n}%", 'v' => $r['igst']] : 0,
            'L' => $r['cgst'] ? ['f' => "I{$n}*J{$n}%/2", 'v' => $r['cgst']] : null,
            'M' => $r['sgst'] ? ['f' => "I{$n}*J{$n}%/2", 'v' => $r['sgst']] : null,
            // Total as the invoice has it (its own rounding), then the sheet's own formulas.
            'N' => $r['total'], 'O' => $r['tds_rate'] ?: null,
            'P' => ['f' => "I{$n}*O{$n}%", 'v' => $r['tds']], 'Q' => $r['credit_note'] ?: null,
            'R' => ['f' => "N{$n}-P{$n}-Q{$n}", 'v' => $r['receivable']],
            'S' => self::serial($invoice?->received_on), 'T' => $r['received'] ?: null,
            'U' => ['f' => "R{$n}-T{$n}", 'v' => $r['pending']],
            'V' => (string) $r['details'], 'W' => (string) $r['remarks'],
        ];
        // A cancelled invoice counts nothing (no GST, TDS or pending).
        if (($r['status'] ?? '') === 'Cancelled') {
            $cells['L'] = $cells['M'] = null;
            $cells['K'] = 0;
            $cells['P'] = $cells['R'] = $cells['U'] = 0;
        }

        $xml = '';
        foreach ($cells as $column => $value) {
            $ref = $column.$n;
            $style = self::STYLES[$column];
            $xml .= match (true) {
                $value === null || $value === '' => "<c r=\"{$ref}\" s=\"{$style}\"/>",
                is_array($value) => "<c r=\"{$ref}\" s=\"{$style}\"><f>{$value['f']}</f><v>".round((float) $value['v'], 2).'</v></c>',
                is_int($value) || is_float($value) => "<c r=\"{$ref}\" s=\"{$style}\"><v>".round($value, 2).'</v></c>',
                default => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".htmlspecialchars(self::clean($value), ENT_XML1).'</t></is></c>',
            };
        }

        return "<row r=\"{$n}\" spans=\"1:23\" ht=\"15.75\">{$xml}</row>";
    }

    /** The status colours, as on the sheet (and "Cancelled" as well as its "Canceled"). */
    private static function colours(int $last): string
    {
        $rule = fn (string $text, int $dxf, int $priority) => "<cfRule type=\"containsText\" dxfId=\"{$dxf}\" priority=\"{$priority}\" operator=\"containsText\" text=\"{$text}\"><formula>NOT(ISERROR(SEARCH(\"{$text}\",F6)))</formula></cfRule>";

        return "<conditionalFormatting sqref=\"F6:F{$last}\">".$rule('Cancel', 29, 1).$rule('Pending', 28, 2).$rule('Received', 27, 3).'</conditionalFormatting>';
    }

    /** A date as Excel's day number (null for none). */
    private static function serial(?CarbonInterface $date): ?int
    {
        return $date ? (int) $date->copy()->startOfDay()->diffInDays(\Carbon\CarbonImmutable::create(1899, 12, 30), true) : null;
    }

    /** Text without characters XML cannot hold. */
    private static function clean(string $text): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '';
    }
}
