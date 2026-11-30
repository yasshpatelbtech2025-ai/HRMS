<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * A workbook from a template made from one of the firm's own sheets (resources/templates): the template's heading
 * rows, styles and column widths, then the rows written here with the styles of the sheet's own rows. One template
 * sheet can become several (a tab per month or per site).
 *
 * The template's sheet (xl/worksheets/sheet.xml) has {{ROWS}}, {{DIMENSION}} and maybe {{FILTER}}; its workbook
 * {{SHEETS}}, its rels {{SHEET_RELS}} and its content types {{SHEET_TYPES}}.
 */
class XlsxTemplate
{
    /**
     * @param  list<array{name: string, rows: string, last: string, filter?: string, cells?: array<string, string|int|float|null>, transform?: callable(string): string}>  $sheets
     *                                                                                                                                                                         last: the bottom-right cell, e.g. "T43"
     */
    public static function make(string $template, array $sheets): string
    {
        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir);
        $path = $dir.DIRECTORY_SEPARATOR.Str::random(20).'.xlsx';
        File::copy(resource_path('templates/'.$template), $path);
        try {
            $zip = new ZipArchive;
            $zip->open($path);
            $base = $zip->getFromName('xl/worksheets/sheet.xml');
            $zip->deleteName('xl/worksheets/sheet.xml');
            $list = $rels = $types = '';
            $names = [];
            foreach (array_values($sheets) as $i => $sheet) {
                $n = $i + 1;
                $xml = $base;
                foreach ($sheet['cells'] ?? [] as $ref => $value) {
                    $xml = self::setCell($xml, $ref, $value);
                }
                if (isset($sheet['transform'])) {
                    $xml = ($sheet['transform'])($xml);
                }
                $xml = str_replace(['{{ROWS}}', '{{DIMENSION}}', '{{FILTER}}'], [$sheet['rows'], 'A1:'.$sheet['last'], $sheet['filter'] ?? 'A1:'.$sheet['last']], $xml);
                // Only the first tab is selected.
                $xml = preg_replace('~ tabSelected="1"~', '', $xml);
                if ($i === 0) {
                    $xml = preg_replace('~<sheetView ~', '<sheetView tabSelected="1" ', $xml, 1);
                }
                $zip->addFromString("xl/worksheets/sheet{$n}.xml", $xml);
                $name = self::sheetName($sheet['name'], $names);
                $list .= '<sheet name="'.self::xml($name).'" sheetId="'.$n.'" r:id="rIdSheet'.$n.'"/>';
                $rels .= '<Relationship Id="rIdSheet'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$n.'.xml"/>';
                $types .= '<Override PartName="/xl/worksheets/sheet'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            }
            $zip->addFromString('xl/workbook.xml', str_replace('{{SHEETS}}', $list, $zip->getFromName('xl/workbook.xml')));
            $zip->addFromString('xl/_rels/workbook.xml.rels', str_replace('{{SHEET_RELS}}', $rels, $zip->getFromName('xl/_rels/workbook.xml.rels')));
            $zip->addFromString('[Content_Types].xml', str_replace('{{SHEET_TYPES}}', $types, $zip->getFromName('[Content_Types].xml')));
            $zip->close();

            return File::get($path);
        } finally {
            File::delete($path);
        }
    }

    /** A cell: empty (styled), a number, a formula ("=…", with its value when known) or text. */
    public static function cell(string $ref, int $style, string|int|float|null $value, string|int|float|null $cached = null): string
    {
        return match (true) {
            $value === null || $value === '' => "<c r=\"{$ref}\" s=\"{$style}\"/>",
            is_int($value) || is_float($value) => "<c r=\"{$ref}\" s=\"{$style}\"><v>".self::number($value).'</v></c>',
            str_starts_with($value, '=') => "<c r=\"{$ref}\" s=\"{$style}\"><f>".self::xml(substr($value, 1)).'</f>'.($cached !== null ? '<v>'.self::number((float) $cached).'</v>' : '').'</c>',
            default => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::xml($value).'</t></is></c>',
        };
    }

    /** @param  string  $attributes  e.g. ' ht="15.75" customHeight="1"' */
    public static function row(int $n, string $cells, string $attributes = ''): string
    {
        return "<row r=\"{$n}\"{$attributes}>{$cells}</row>";
    }

    /** Puts a value in one of the template's cells, keeping its style. */
    public static function setCell(string $xml, string $ref, string|int|float|null $value): string
    {
        return preg_replace_callback('~<c r="'.$ref.'"(?: s="(\d+)")?(?: t="[a-zA-Z]+")?(?:/>|>.*?</c>)~s', function ($m) use ($ref, $value) {
            $cell = self::cell($ref, (int) ($m[1] ?? 0), $value);

            return ($m[1] ?? '') !== '' ? $cell : str_replace(' s="0"', '', $cell);
        }, $xml, 1);
    }

    /** An Excel date (days since 30 Dec 1899). */
    public static function date(\DateTimeInterface $date): int
    {
        return (int) round(((new \DateTimeImmutable($date->format('Y-m-d').' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp() / 86400) + 25569);
    }

    /** A column's letters from its number (1 = A) and back. */
    public static function letter(int $n): string
    {
        $s = '';
        for (; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26).$s;
        }

        return $s;
    }

    public static function index(string $col): int
    {
        $n = 0;
        foreach (str_split($col) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }

        return $n;
    }

    public static function xml(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $text) ?? '', ENT_XML1);
    }

    private static function number(int|float $value): string
    {
        return is_int($value) ? (string) $value : rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
    }

    /** A tab name Excel accepts: no []:*?/\, at most 31 characters, not used twice. */
    private static function sheetName(string $name, array &$used): string
    {
        $name = Str::limit(trim(preg_replace('~[\[\]:*?/\\\\]~', ' ', $name) ?? '') ?: 'Sheet', 31, '');
        $try = $name;
        for ($i = 2; in_array(mb_strtolower($try), $used, true); $i++) {
            $try = Str::limit($name, 27, '').' ('.$i.')';
        }
        $used[] = mb_strtolower($try);

        return $try;
    }
}
