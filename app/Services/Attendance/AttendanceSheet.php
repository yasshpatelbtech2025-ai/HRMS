<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDay;
use App\Support\SheetImport;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use Throwable;

/**
 * Reads the Form 16 attendance sheet: on each month's sheet, a heading row
 * with "EMP Code" and a column per date, then per employee a "Day" row of
 * attendance codes (P, H, EL, WO, PH, A…), and under it an optional
 * "PH(P)" row marking the holidays they worked and an "OT" row of overtime
 * hours (where older months mark a holiday worked with PH). The sheet's totals (present days, payable days…) are its own
 * formulas and are not read.
 */
class AttendanceSheet
{
    private const CODE_HEADINGS = ['emp code', 'employee code', 'emp no', 'employee no', 'emp id', 'employee id', 'card no', 'token no'];

    /** Rows searched, on each sheet, for the heading row. */
    private const HEADING_SEARCH_ROWS = 15;

    /**
     * @return array{sheets: list<array{name: string, dates: list<string>, employees: array<string, array{row: int, days: array<string, string>, holidays: array<string, true>, ot: array<string, float>}>}>, errors: list<string>}
     *               employees by code as on the sheet; days: date => code (P, EL…), only the days filled in
     */
    public static function read(string $path, string $extension): array
    {
        $reader = $extension === 'csv' ? new CsvReader : SheetImport::reader();
        $reader->open($path);
        $sheets = [];
        $errors = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $name = trim($sheet->getName());
            $dates = null; // column => date
            $codeColumn = null;
            $employees = [];
            $current = null; // the code of the employee whose rows these are

            foreach ($sheet->getRowIterator() as $number => $row) {
                $values = array_map(fn ($cell) => $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue(), $row->cells);

                if ($dates === null) {
                    $codeColumn = collect($values)->search(fn ($value) => is_string($value) && in_array(self::key($value), self::CODE_HEADINGS, true));
                    $found = array_filter(array_map(self::date(...), $values));
                    if ($codeColumn !== false && count($found) >= 7) {
                        $dates = $found;
                    } elseif ($number >= self::HEADING_SEARCH_ROWS) {
                        break;
                    }

                    continue;
                }

                $where = __(':sheet row :row', ['sheet' => $name, 'row' => $number]);
                $code = self::text($values[$codeColumn] ?? null);
                // The row's label ("Day", "PH(P)", "OT") is left of the dates.
                $label = collect(array_slice($values, 0, min(array_keys($dates)), true))->except($codeColumn)
                    ->map(fn ($value) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', self::text($value))))
                    ->first(fn ($value) => in_array($value, ['DAY', 'DAYS', 'OT', 'PHP', 'PH'], true));

                if ($code !== '') {
                    if (isset($employees[$code])) {
                        $errors[] = __(':where: employee code :code is in the sheet twice.', ['where' => $where, 'code' => $code]);
                        $current = null;

                        continue;
                    }
                    $current = $code;
                    $employees[$code] = ['row' => $number, 'days' => [], 'holidays' => [], 'ot' => []];
                    $label = 'DAY';
                } elseif ($current === null || ! in_array($label, ['OT', 'PHP', 'PH'], true)) {
                    // The totals under the employees, or a blank row.
                    if (collect($values)->filter(fn ($value) => self::text($value) !== '')->isNotEmpty()) {
                        $current = null;
                    }

                    continue;
                }

                foreach ($dates as $column => $date) {
                    $value = strtoupper(self::text($values[$column] ?? null));
                    if ($value === '' || str_starts_with($value, '=')) {
                        continue;
                    }
                    $cell = __(':where, :date', ['where' => $where, 'date' => CarbonImmutable::parse($date)->format('d M')]);

                    if ($label === 'PHP' || $label === 'PH' || ($label === 'OT' && $value === 'PH')) {
                        // Older months mark a holiday worked with PH in the OT row.
                        $employees[$current]['holidays'][$date] = true;
                    } elseif ($label === 'OT') {
                        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 24) {
                            $errors[] = __(':cell: overtime ":value" is not a number of hours.', ['cell' => $cell, 'value' => $value]);
                        } elseif ((float) $value > 0) {
                            $employees[$current]['ot'][$date] = (float) $value;
                        }
                    } elseif (! isset(AttendanceDay::CODES[$value])) {
                        $errors[] = __(':cell: ":value" is not an attendance code. Use :codes.', ['cell' => $cell, 'value' => $value, 'codes' => implode(', ', array_keys(AttendanceDay::CODES))]);
                    } else {
                        $employees[$current]['days'][$date] = $value;
                    }
                }
            }

            if ($dates !== null && $employees !== []) {
                $sheets[] = ['name' => $name, 'dates' => array_values($dates), 'employees' => $employees];
            }
        }

        $reader->close();

        return ['sheets' => $sheets, 'errors' => $errors];
    }

    /** A heading cell's date: an Excel date (or its serial number), or text such as 2026-10-01 or 01-10-2026. */
    private static function date(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if ((is_int($value) || is_float($value)) && $value >= 40000 && $value < 60000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->format('Y-m-d');
        }
        if (! is_string($value) || ! preg_match('/^\d{1,4}[-\/.]\d{1,2}[-\/.]\d{1,4}$/', trim($value))) {
            return null;
        }

        try {
            $text = trim($value);

            return (preg_match('/^\d{4}/', $text) ? CarbonImmutable::parse($text) : CarbonImmutable::createFromFormat('!d-m-Y', str_replace(['/', '.'], '-', $text)))->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value => sprintf('%.0f', $value),
            is_object($value) => '',
            default => trim((string) $value),
        };
    }

    private static function key(string $heading): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($heading)));
    }
}
