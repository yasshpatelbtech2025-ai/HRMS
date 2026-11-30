<?php

namespace App\Support;

use App\Services\Finance\ExpenseSheet;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Finance › Expense Sheet as the firm's own "EXP Sheet" Excel (resources/templates/expense-sheet.xlsx, from
 * "Exp_Sheet_Oct_26.xlsx"): the title, the headings, a row per client with its group, the totals row, then
 * "Office Exp" with its total and the month's net. Net sales, total expense, gross profit and the totals are
 * formulas, as on the sheet; an amount typed as a sum ("166581+23674+11200") stays one.
 */
class ExpenseSheetExcel
{
    /** Each column of a client row: [field, style for Contract / Toesl, style for WWSS]. */
    private const COLUMNS = [
        'A' => ['group', 11, 11], 'B' => ['no', 11, 11], 'C' => ['name', 12, 12], 'D' => ['sales', 13, 40], 'E' => ['credit', 14, 14],
        'F' => ['net_sales', 14, 14], 'G' => [null, 15, 15], 'H' => ['salary', 14, 14], 'I' => ['bonus', 11, 17], 'J' => ['wc', 11, 11],
        'K' => ['esic', 11, 11], 'L' => ['pf', 16, 16], 'M' => ['pt', 11, 11], 'N' => ['medical', 11, 11], 'O' => ['pv', 11, 11],
        'P' => ['canteen', 11, 11], 'Q' => ['ppe', 11, 11], 'R' => ['rent', 11, 11], 'S' => [null, 14, 14], 'T' => ['total', 14, 14], 'U' => ['profit', 14, 14],
    ];

    public static function download(array $sheet, string $filename): StreamedResponse
    {
        $xlsx = self::make($sheet);

        return response()->streamDownload(fn () => print ($xlsx), $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** The workbook's bytes for ExpenseSheet::build()'s sheet. */
    public static function make(array $sheet): string
    {
        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $path = $dir.DIRECTORY_SEPARATOR.Str::random(20).'.xlsx';
        File::copy(resource_path('templates/expense-sheet.xlsx'), $path);

        try {
            $zip = new ZipArchive;
            $zip->open($path);
            $month = $sheet['month'];
            // The sheet's columns, with any added cost columns after Room rent (the last ones moved along).
            $added = $sheet['columns'] ?? [];
            $columns = self::layout($added);
            $spans = '1:'.count($columns);
            $letter = array_flip(array_map(fn ($c) => (string) $c[0], $columns));
            [$T, $U] = [$letter['total'], $letter['profit']];
            $rows = '';
            $n = 3;
            foreach ($sheet['rows'] as $i => $row) {
                $rows .= self::clientRow($row, $i + 1, ++$n, $columns, $spans);
            }
            $first = 4;
            $last = max($first, $n);
            // The totals row.
            $total = ++$n;
            $cells = '<c r="A'.$total.'" s="20"/><c r="B'.$total.'" s="20"/><c r="C'.$total.'" s="20"/>';
            foreach (array_slice(array_keys($columns), 3) as $col) {
                $field = $columns[$col][0];
                $cells .= $field ? "<c r=\"{$col}{$total}\" s=\"21\"><f>SUM({$col}{$first}:{$col}{$last})</f><v>".round($sheet['totals'][$field] ?? 0, 2).'</v></c>' : "<c r=\"{$col}{$total}\" s=\"21\"/>";
            }
            $rows .= "<row r=\"{$total}\" spans=\"{$spans}\" s=\"22\" customFormat=\"1\">{$cells}</row>";

            // Office expenses, under the gross profit column, with their total and the month's net.
            $n += 3;
            $title = $n;
            $rows .= "<row r=\"{$title}\" spans=\"{$spans}\"><c r=\"{$T}{$title}\" s=\"24\" t=\"inlineStr\"><is><t>".self::xml('Office Exp -'.$month->format('M y')).'</t></is></c><c r="'.$U.$title.'" s="25"/></row>';
            $from = $n + 1;
            foreach ($sheet['office'] as $o) {
                $n++;
                $rows .= "<row r=\"{$n}\" spans=\"{$spans}\"><c r=\"{$T}{$n}\" s=\"26\" t=\"inlineStr\"><is><t>".self::xml($o['label']).'</t></is></c>'.self::amount($U.$n, 14, $o['amount']).'</row>';
            }
            $to = max($from, $n);
            $n += 2;
            $officeTotal = $n;
            $rows .= "<row r=\"{$n}\" spans=\"{$spans}\"><c r=\"{$T}{$n}\" s=\"33\" t=\"inlineStr\"><is><t>Total Exp</t></is></c><c r=\"{$U}{$n}\" s=\"34\"><f>SUM({$U}{$from}:{$U}{$to})</f><v>".round($sheet['office_total'], 2).'</v></c></row>';
            $n += 2;
            $rows .= "<row r=\"{$n}\" spans=\"{$spans}\"><c r=\"{$U}{$n}\" s=\"35\"><f>{$U}{$total}-{$U}{$officeTotal}</f><v>".round($sheet['net'], 2).'</v></c></row>';

            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($added) {
                $xml = self::widen($xml, $added);
            }
            $xml = str_replace(['<!--ROWS-->', '<!--MERGE-->'], [$rows, "<mergeCell ref=\"{$T}{$title}:{$U}{$title}\"/>"], $xml);
            $xml = preg_replace('~<dimension ref="[^"]*"/>~', '<dimension ref="A1:'.$U.$n.'"/>', $xml);
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
            $zip->addFromString('xl/sharedStrings.xml', str_replace('EXP Sheet - Oct 2026', self::xml('EXP Sheet - '.$month->format('M Y')), $zip->getFromName('xl/sharedStrings.xml')));
            $zip->addFromString('xl/workbook.xml', preg_replace('~<sheet name="[^"]*"~', '<sheet name="'.$month->format('M y').'"', $zip->getFromName('xl/workbook.xml')));
            $zip->close();

            return File::get($path);
        } finally {
            File::delete($path);
        }
    }

    /** One client: its group, number, name, the amounts (typed ones as typed) and the sheet's formulas. */
    private static function clientRow(array $row, int $no, int $n, array $columns, string $spans): string
    {
        $wwss = $row['group'] === 'WWSS';
        $xml = '';
        $letter = array_flip(array_map(fn ($c) => (string) $c[0], $columns));
        // Total EXP: every cost column, Salary (H) up to the gap before it.
        $costs = collect($columns)->filter(fn ($c, $col) => $c[0] !== null && self::index($col) >= self::index('H') && self::index($col) < self::index($letter['total']))->keys();
        foreach ($columns as $col => [$field, $style, $wwssStyle]) {
            $s = $wwss ? $wwssStyle : $style;
            $ref = $col.$n;
            $xml .= match ($field) {
                null => "<c r=\"{$ref}\" s=\"{$s}\"/>",
                'group', 'name' => "<c r=\"{$ref}\" s=\"{$s}\" t=\"inlineStr\"><is><t>".self::xml($row[$field]).'</t></is></c>',
                'no' => "<c r=\"{$ref}\" s=\"{$s}\"><v>{$no}</v></c>",
                'net_sales' => "<c r=\"{$ref}\" s=\"{$s}\"><f>D{$n}-E{$n}</f><v>".$row['amounts']['net_sales'].'</v></c>',
                'total' => "<c r=\"{$ref}\" s=\"{$s}\"><f>".$costs->map(fn ($c) => $c.$n)->implode('+').'</f><v>'.$row['amounts']['total'].'</v></c>',
                'profit' => "<c r=\"{$ref}\" s=\"{$s}\"><f>F{$n}-{$letter['total']}{$n}</f><v>".$row['amounts']['profit'].'</v></c>',
                default => self::amount($ref, $s, ($row['typed'][$field] ?? '') !== '' ? $row['typed'][$field] : $row['amounts'][$field]),
            };
        }

        return "<row r=\"{$n}\" spans=\"{$spans}\">{$xml}</row>";
    }

    /**
     * The columns, by letter: the sheet's own, with the added cost columns after Room rent (R), then the gap,
     * Total EXP and Gross Profit after them.
     *
     * @param  list<array{key: string, label: string}>  $added
     * @return array<string, array{?string, int, int}>
     */
    private static function layout(array $added): array
    {
        $own = array_values(self::COLUMNS);
        $cut = self::index('S') - 1;
        $all = [...array_slice($own, 0, $cut), ...array_map(fn ($c) => [$c['key'], 11, 11], $added), ...array_slice($own, $cut)];
        $out = [];
        foreach ($all as $i => $column) {
            $out[self::letter($i + 1)] = $column;
        }

        return $out;
    }

    /** The template's title, headings and column widths with the added columns put in after Room rent. */
    private static function widen(string $xml, array $added): string
    {
        $k = count($added);
        $from = self::index('S');
        $shift = fn (string $col) => self::index($col) >= $from ? self::letter(self::index($col) + $k) : $col;
        // Cells, and the title's merge, from column S on move along.
        $xml = preg_replace_callback('~ (r|ref)="([A-Z]+)(\d+)(?::([A-Z]+)(\d+))?"~',
            fn ($m) => ' '.$m[1].'="'.$shift($m[2]).$m[3].(($m[4] ?? '') !== '' ? ':'.$shift($m[4]).$m[5] : '').'"', $xml);
        $xml = preg_replace_callback('~<col min="(\d+)" max="(\d+)"~', fn ($m) => (int) $m[1] >= $from ? '<col min="'.($m[1] + $k).'" max="'.($m[2] + $k).'"' : $m[0], $xml);
        $xml = preg_replace_callback('~spans="1:(\d+)"~', fn ($m) => 'spans="1:'.($m[1] + $k).'"', $xml);
        $widths = $heads = $title = '';
        foreach ($added as $i => $c) {
            $col = self::letter($from + $i);
            $widths .= '<col min="'.($from + $i).'" max="'.($from + $i).'" width="14" customWidth="1"/>';
            $heads .= "<c r=\"{$col}3\" s=\"9\" t=\"inlineStr\"><is><t>".self::xml($c['label']).'</t></is></c>';
            $title .= "<c r=\"{$col}2\" s=\"5\"/>";
        }
        $xml = preg_replace('~<col min="'.($from + $k).'"~', $widths.'$0', $xml, 1);
        $xml = str_replace('<c r="R3" s="9" t="s"><v>16</v></c>', '<c r="R3" s="9" t="s"><v>16</v></c>'.$heads, $xml);

        return str_replace('<c r="R2" s="5"/>', '<c r="R2" s="5"/>'.$title, $xml);
    }

    /** A column's number from its letters (A = 1), and back. */
    private static function index(string $col): int
    {
        $n = 0;
        foreach (str_split($col) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }

        return $n;
    }

    private static function letter(int $n): string
    {
        $s = '';
        for (; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26).$s;
        }

        return $s;
    }

    /** An amount: a number, or a sum as typed ("166581+23674+11200") as that formula; blank when none. */
    private static function amount(string $ref, int $style, mixed $value): string
    {
        $text = str_replace([',', '₹', ' '], '', ltrim(trim((string) $value), '='));
        $number = ExpenseSheet::number($text);
        if ($number === null) {
            return "<c r=\"{$ref}\" s=\"{$style}\"/>";
        }
        if (preg_match('/\d[+\-]\d/', $text)) {
            return "<c r=\"{$ref}\" s=\"{$style}\"><f>{$text}</f><v>{$number}</v></c>";
        }

        return "<c r=\"{$ref}\" s=\"{$style}\"><v>".round($number, 2).'</v></c>';
    }

    private static function xml(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '', ENT_XML1);
    }
}
