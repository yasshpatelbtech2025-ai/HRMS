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
    private const CODE_HEADINGS = ['emp code', 'employee code', 'emp no', 'employee no', 'emp id', 'employee id', 'card no', 'token no',
        // TOESL's attendance register: "Employe ID No".
        'employe id no', 'employee id no', 'emp id no', 'employe id', 'employe code'];

    /** A sheet without codes (Asian Paints) names its employees. */
    private const NAME_HEADINGS = ['name', 'names', 'employee name', 'emp name', 'name of employee', 'name of the employee'];

    /** Other ways sheets write a code: W/Off (TOESL) is a weekly off, HD a half day. */
    private const ALIASES = ['WOFF' => 'WO', 'WEEKLYOFF' => 'WO', 'HD' => 'H', 'HALFDAY' => 'H', 'COFF' => 'CO', 'COMPOFF' => 'CO'];

    /** Row labels as TOESL (SSCPL) writes them => the label they are: the day codes, the overtime, and the hours worked on holidays (read like the "PH OT" row). */
    private const LABELS = ['PRESENT' => 'DAY', 'OVERTIME' => 'OT', 'PHWORKINGOT' => 'PHOT'];

    /** Rows searched, on each sheet, for the heading row. */
    private const HEADING_SEARCH_ROWS = 15;

    /**
     * @return array{sheets: list<array{name: string, by: 'code'|'name', dates: list<string>, employees: array<string, array{row: int, days: array<string, string>, holidays: array<string, true>, ot: array<string, float>}>}>, errors: list<string>}
     *               employees by code as on the sheet (by their name on a sheet without codes); days: date => code (P, EL…), only the days filled in
     */
    public static function read(string $path, string $extension, ?CarbonImmutable $fallbackMonth = null, int $cycleStart = 1): array
    {
        $reader = $extension === 'csv' ? new CsvReader : SheetImport::reader();
        $reader->open($path);
        $sheets = [];
        $errors = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $name = trim($sheet->getName());
            $dates = null; // column => date
            $codeColumn = null;
            $nameColumn = false;
            $by = 'code';
            $titles = []; // the text above the heading row ("ATTENDANCE OCTOBER-2026"), for the month of day numbers
            $employees = [];
            $current = null; // the code of the employee whose rows these are
            $heading = null; // [code column, name column] of a heading row whose dates are on the row under it (TOESL)
            $pairRow = false; // the row under an employee's first row, unlabelled: their overtime hours (TOESL)

            foreach ($sheet->getRowIterator() as $number => $row) {
                $values = array_map(fn ($cell) => $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue(), $row->cells);

                if ($dates === null) {
                    $codeColumn = self::column($values, self::CODE_HEADINGS);
                    $nameColumn = self::column($values, self::NAME_HEADINGS);
                    $under = $codeColumn === false && $nameColumn === false && $heading;
                    if ($under) {
                        [$codeColumn, $nameColumn] = $heading;
                    }
                    $found = array_filter(array_map(self::date(...), $values));
                    // Or the dates as day numbers 1, 2, 3… of the month in the title ("Wages period from 01-10-2026") or the sheet name, or the one chosen on import.
                    if (count($found) < 7 && ($month = self::monthIn([...$titles, $name]) ?? self::monthOfDateIn($titles, $cycleStart) ?? $fallbackMonth)) {
                        $found = self::dayNumbers($values, $month, $cycleStart);
                    }
                    if (($codeColumn !== false || $nameColumn !== false) && count($found) >= 7) {
                        // The sheet is one run of days (a month, or a pay cycle such as 26 Sep – 25 Oct): a heading
                        // mistyped out of the run (01-12-2026 for 31-10-2026) is not a day of it.
                        $dates = self::consecutive($found);
                        if ($codeColumn === false) {
                            [$codeColumn, $by] = [$nameColumn, 'name'];
                            $nameColumn = false;
                        }
                    } elseif ($under && count(self::dayNumbers($values, CarbonImmutable::create(2000, 1, 1))) >= 7) {
                        // Day numbers under the headings but no month anywhere.
                        $errors[] = __('Sheet ":sheet": the month is not written on the sheet. Fill in "Wages period from" (for example 01-10-2026), or choose the month in the import box.', ['sheet' => $name]);
                        break;
                    } elseif ($number >= self::HEADING_SEARCH_ROWS) {
                        break;
                    } else {
                        $heading = $under ? null : ($codeColumn !== false || $nameColumn !== false ? [$codeColumn, $nameColumn] : null);
                    }
                    $titles[] = implode(' ', array_map(self::text(...), $values));

                    continue;
                }

                $where = __(':sheet row :row', ['sheet' => $name, 'row' => $number]);
                $code = self::text($values[$codeColumn] ?? null);
                $person = $nameColumn !== false ? self::text($values[$nameColumn] ?? null) : '';
                $rowBy = $by;
                // TOESL: no ID typed in for this worker, only their name.
                if ($code === '' && $person !== '' && $by === 'code') {
                    [$code, $rowBy] = [$person, 'name'];
                }
                // The row's label ("Day", "PH(P)", "OT") is left of the dates.
                $label = collect(array_slice($values, 0, min(array_keys($dates)), true))->except($codeColumn)
                    ->map(fn ($value) => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', self::text($value))))
                    ->first(fn ($value) => in_array($value, ['DAY', 'DAYS', 'OT', 'PHP', 'PH', 'PHOT', ...array_keys(self::LABELS)], true));
                // TOESL (SSCPL): "Present", "Overtime" and "PH Working OT" rows.
                $label = self::LABELS[$label] ?? $label;
                // "PH OT" (Asian Paints) marks the holidays worked with PH, as PH(P), and overtime hours, as OT.
                $phOt = $label === 'PHOT';

                // TOESL: each worker has two rows, the day codes and under them, unlabelled, the overtime hours.
                $overtimeUnder = $label === null && $pairRow && $current !== null && collect($dates)->keys()
                    ->map(fn ($column) => strtoupper(self::text($values[$column] ?? null)))
                    ->every(fn ($value) => $value === '' || $value === 'PH' || is_numeric($value));
                $pairRow = false;

                if ($code !== '') {
                    if (isset($employees[$code])) {
                        $errors[] = $rowBy === 'name'
                            ? __(':where: :name is in the sheet twice.', ['where' => $where, 'name' => $code])
                            : __(':where: employee code :code is in the sheet twice.', ['where' => $where, 'code' => $code]);
                        $current = null;

                        continue;
                    }
                    $current = $code;
                    $employees[$code] = ['row' => $number, 'by' => $rowBy, 'name' => $person, 'days' => [], 'holidays' => [], 'ot' => []];
                    // Only an employee row with no "Day" label can have its overtime on the unlabelled row under it.
                    $pairRow = $label === null;
                    $label = 'DAY';
                } elseif ($overtimeUnder) {
                    $label = 'OT';
                } elseif ($current === null || ! in_array($label, ['OT', 'PHP', 'PH', 'PHOT'], true)) {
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

                    if ($phOt) {
                        $label = is_numeric($value) ? 'OT' : 'PHP';
                    }
                    if ($label === 'PH' && ($employees[$current]['days'][$date] ?? null) === 'PH') {
                        // A row labelled just "PH" (Rallis C44) marks the month's holidays for everyone: the day row
                        // says who worked them (P) and who had the holiday off (PH), so a PH day is not worked.
                        continue;
                    }
                    if ($label === 'PHP' || $label === 'PH' || ($label === 'OT' && $value === 'PH')) {
                        // Older months mark a holiday worked with PH in the OT row.
                        $employees[$current]['holidays'][$date] = true;
                    } elseif ($label === 'OT') {
                        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 24) {
                            $errors[] = __(':cell: overtime ":value" is not a number of hours.', ['cell' => $cell, 'value' => $value]);
                        } elseif ((float) $value > 0) {
                            // Overtime and PH working hours on the same day add up.
                            $employees[$current]['ot'][$date] = ($employees[$current]['ot'][$date] ?? 0) + (float) $value;
                        }
                    } elseif (! isset(AttendanceDay::CODES[$value = self::ALIASES[$raw = str_replace(["/", ".", " "], "", $value)] ?? $raw])) { // W/O is WO
                        $errors[] = __(':cell: ":value" is not an attendance code. Use :codes.', ['cell' => $cell, 'value' => $value, 'codes' => implode(', ', array_keys(AttendanceDay::CODES))]);
                    } else {
                        $employees[$current]['days'][$date] = $value;
                    }
                }
            }

            if ($dates !== null && $employees !== []) {
                $sheets[] = ['name' => $name, 'by' => $by, 'dates' => array_values($dates), 'employees' => $employees];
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

    /** @return int|false the column whose heading is one of these */
    private static function column(array $values, array $headings): int|false
    {
        return collect($values)->search(fn ($value) => is_string($value) && in_array(self::key($value), $headings, true));
    }

    /** The month named in the title or the sheet name ("ATTENDANCE OCTOBER-2026", "Oct 26"), or null. */
    private static function monthIn(array $texts): ?CarbonImmutable
    {
        foreach ($texts as $text) {
            if (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?[\s\'-]*(\d{4}|\d{2})(?!\d)/i', $text, $m)) {
                $month = array_search(strtolower($m[1]), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true) + 1;

                return CarbonImmutable::create(strlen($m[2]) === 2 ? 2000 + (int) $m[2] : (int) $m[2], $month, 1);
            }
        }

        return null;
    }

    /**
     * The month of the first date written in the title ("Wages period from 01-10-2026 To 31-10-2026"), or null.
     * On a pay cycle a period from the 26th (or 21st) is the next month's: from 26-09-2026 is October.
     */
    private static function monthOfDateIn(array $texts, int $cycleStart = 1): ?CarbonImmutable
    {
        $month = function (int $year, int $month, int $day) use ($cycleStart) {
            $date = CarbonImmutable::create($year, $month, 1);

            return $cycleStart > 1 && $day >= $cycleStart ? $date->addMonthNoOverflow() : $date;
        };
        foreach ($texts as $text) {
            if (preg_match('/(?<!\d)(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})(?!\d)/', $text, $m) && checkdate((int) $m[2], (int) $m[1], $year = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3])) {
                return $month($year, (int) $m[2], (int) $m[1]);
            }
            // A date cell (read as 2026-10-01).
            if (preg_match('/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $month((int) $m[1], (int) $m[2], (int) $m[3]);
            }
        }

        return null;
    }

    /**
     * The dates that run on one after another across the headings (the most of them): a month,
     * or a pay cycle such as 26 Sep – 25 Oct. Others are headings typed wrong.
     *
     * @param  array<int, string>  $found  column => date
     * @return array<int, string>
     */
    private static function consecutive(array $found): array
    {
        // Headings dragged in Excel as dd/mm/yyyy text run the year on too (23/09/2026, 24/09/2027, 25/09/2028…, Laxmi):
        // when the days and months run on day by day from the first date, the year is the first one's.
        $values = array_values($found);
        $first = CarbonImmutable::parse($values[0]);
        $dragged = count($values) >= 7 && collect($values)->every(fn ($date, $i) => substr($date, 5) === $first->addDays($i)->format('m-d'))
            && collect($values)->contains(fn ($date, $i) => $date !== $first->addDays($i)->toDateString());
        if ($dragged) {
            $i = 0;
            foreach ($found as $column => $date) {
                $found[$column] = $first->addDays($i++)->toDateString();
            }
        }
        $offset = fn (string $date, int $i) => CarbonImmutable::parse($date)->subDays($i)->toDateString();
        $keys = [];
        foreach (array_values($found) as $i => $date) {
            $keys[] = $offset($date, $i);
        }
        $run = collect($keys)->countBy()->sortDesc()->keys()->first();
        $dates = [];
        foreach (array_keys($found) as $i => $column) {
            if ($keys[$i] === $run) {
                $dates[$column] = $found[$column];
            }
        }
        // A day left out of the headings (…14, 16…) breaks the run but not the sheet: the other dates count too,
        // as long as the whole sheet stays within 31 days and no date is there twice.
        foreach ($found as $column => $date) {
            if (isset($dates[$column]) || in_array($date, $dates, true)) {
                continue;
            }
            $span = [min([...$dates, $date]), max([...$dates, $date])];
            if (CarbonImmutable::parse($span[0])->diffInDays(CarbonImmutable::parse($span[1])) <= 30) {
                $dates[$column] = $date;
            }
        }
        ksort($dates);

        return $dates;
    }

    /**
     * Headings that are day numbers: 1, 2, 3… for the calendar month, or on a pay cycle 26, 27… 30, 1… 25
     * (21… 20) for the cycle ending in the month.
     *
     * @return array<int, string> column => date
     */
    private static function dayNumbers(array $values, CarbonImmutable $month, int $cycleStart = 1): array
    {
        [$next, $last] = \App\Support\PayCycle::rangeFor($cycleStart, $month);
        $dates = [];
        foreach ($values as $column => $value) {
            $day = is_numeric($value) && floor((float) $value) == $value ? (int) $value : null;
            if ($day !== null && $next->lte($last) && $day === $next->day) {
                $dates[$column] = $next->format('Y-m-d');
                $next = $next->addDay();
            }
        }

        return $dates;
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            // A number in a date-formatted cell (TOESL's register: 3 hours of overtime reads as 02-01-1900): the number back.
            $value instanceof DateTimeInterface && (int) $value->format('Y') <= 1900 => rtrim(rtrim(sprintf('%.2f',
                (CarbonImmutable::instance($value)->getTimestamp() - CarbonImmutable::create(1899, 12, 30, 0, 0, 0, $value->getTimezone())->getTimestamp()) / 86400), '0'), '.'),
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
