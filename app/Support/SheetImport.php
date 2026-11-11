<?php

namespace App\Support;

use DateInterval;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reading an uploaded .xlsx/.csv into rows keyed by heading, and a blank
 * template to fill in. Used by the company and attendance bulk uploads.
 */
class SheetImport
{
    /** Rows searched, on each sheet, for the heading row. */
    private const HEADING_SEARCH_ROWS = 10;

    /**
     * Rows under the first heading row found on any sheet: the first row
     * that has the first heading. Headings match loosely ("Connected Company
     * (if any)" is "Connected company"); columns not asked for are ignored.
     *
     * @param  list<string|list<string>>  $headings  the expected headings, in template order; a list gives other names for one column
     * @return array<int, array<string, string>> heading (its first name) => cell text, by sheet row number
     */
    public static function read(string $path, string $extension, array $headings): array
    {
        return self::sheets($path, $extension, $headings, firstOnly: true)[0]['rows'] ?? [];
    }

    /**
     * Every sheet that has a heading row (see read()), with how many of the
     * headings it has.
     *
     * @param  list<string|list<string>>  $headings
     * @param  list<string>|null  $detect  headings any of which marks the heading row (default: the first heading's names)
     * @return list<array{name: string, matched: int, found: list<string>, positions: array<string, int>, rows: array<int, array<string, string>>}> found: the headings (first names) the sheet has; positions: their columns (0 is A)
     */
    public static function sheets(string $path, string $extension, array $headings, bool $firstOnly = false, ?array $detect = null): array
    {
        $reader = $extension === 'csv' ? new CsvReader : self::reader();
        $reader->open($path);
        $names = array_map(fn ($heading) => (array) $heading, $headings);
        $wanted = array_map(fn ($aliases) => array_map(self::key(...), $aliases), $names);
        $detect = $detect === null ? $wanted[0] : array_map(self::key(...), $detect);
        $sheets = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $columns = null;
            $rows = [];

            foreach ($sheet->getRowIterator() as $number => $row) {
                // A formula's value as Excel last worked it out (a wage sheet's "=K7*J7").
                $values = array_map(fn ($cell) => self::text($cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue()), $row->cells);

                if ($columns === null) {
                    $found = array_map(self::key(...), $values);
                    if (array_intersect($detect, $found)) {
                        $columns = array_map(fn ($aliases) => collect($aliases)->map(fn ($key) => array_search($key, $found, true))->first(fn ($column) => $column !== false, false), $wanted);
                    } elseif ($number >= self::HEADING_SEARCH_ROWS) {
                        break;
                    }

                    continue;
                }

                if (collect($values)->filter(fn ($value) => $value !== '')->isEmpty()) {
                    continue;
                }

                foreach ($names as $i => $aliases) {
                    $rows[$number][$aliases[0]] = $columns[$i] === false ? '' : ($values[$columns[$i]] ?? '');
                }
            }

            if ($columns !== null) {
                $found = array_values(array_map(fn ($i) => $names[$i][0], array_keys(array_filter($columns, fn ($column) => $column !== false))));
                $positions = array_combine($found, array_values(array_filter($columns, fn ($column) => $column !== false)));
                $sheets[] = ['name' => $sheet->getName(), 'matched' => count($found), 'found' => $found, 'positions' => $positions, 'rows' => $rows];
                if ($firstOnly) {
                    break;
                }
            }
        }

        $reader->close();

        return $sheets;
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $examples
     */
    public static function template(string $filename, array $headings, array $examples = []): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $examples) {
            $writer = self::writer();
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues($headings));

            foreach ($examples as $example) {
                $writer->addRow(TableExport::row($example));
            }

            $writer->close();
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * An .xlsx reader / writer working in storage: the web server's account
     * can't use the system temp folder (C:\Windows\Temp).
     */
    public static function reader(): XlsxReader
    {
        return new XlsxReader(new ReaderOptions(tempFolder: self::tempFolder()));
    }

    /** @param  (callable(WriterOptions): void)|null  $configure  e.g. column widths */
    public static function writer(?callable $configure = null): Writer
    {
        $options = new WriterOptions(tempFolder: self::tempFolder());
        if ($configure) {
            $configure($options);
        }

        return new Writer($options);
    }

    private static function tempFolder(): string
    {
        $folder = storage_path('app/sheet-tmp');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        return $folder;
    }

    /** "Establishment Name *", "Connected Company (if any)", "Aadhar No.", "Bonus %" → "establishment name", "connected company", "aadhar no", "bonus percent". */
    private static function key(string $heading): string
    {
        return trim(preg_replace(['/\(.*?\)/u', '/%/u', '/[^\p{L}\p{N}]+/u'], ['', ' percent ', ' '], mb_strtolower($heading)));
    }

    /** A cell as text; whole numbers in full (an account number, not 1.38E+11). */
    private static function text(mixed $cell): string
    {
        return match (true) {
            $cell instanceof DateTimeInterface => $cell->format('Y-m-d H:i'),
            $cell instanceof DateInterval => $cell->format("%h:%I"),
            is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15 => sprintf('%.0f', $cell),
            default => trim((string) $cell),
        };
    }
}
