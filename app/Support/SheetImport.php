<?php

namespace App\Support;

use DateTimeInterface;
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
     * @param  list<string>  $headings  the expected headings, in template order
     * @return array<int, array<string, string>> heading => cell text, by sheet row number
     */
    public static function read(string $path, string $extension, array $headings): array
    {
        $reader = $extension === 'csv' ? new CsvReader : self::reader();
        $reader->open($path);
        $wanted = array_map(self::key(...), $headings);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $columns = null;

            foreach ($sheet->getRowIterator() as $number => $row) {
                $values = array_map(fn ($cell) => $cell instanceof DateTimeInterface ? $cell->format('Y-m-d H:i') : trim((string) $cell), $row->toArray());

                if ($columns === null) {
                    $found = array_map(self::key(...), $values);
                    if (in_array($wanted[0], $found, true)) {
                        $columns = array_map(fn ($key) => array_search($key, $found, true), $wanted);
                    } elseif ($number >= self::HEADING_SEARCH_ROWS) {
                        break;
                    }

                    continue;
                }

                if (collect($values)->filter(fn ($value) => $value !== '')->isEmpty()) {
                    continue;
                }

                foreach ($headings as $i => $heading) {
                    $rows[$number][$heading] = $columns[$i] === false ? '' : ($values[$columns[$i]] ?? '');
                }
            }

            if ($columns !== null) {
                break;
            }
        }

        $reader->close();

        return $rows;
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

    public static function writer(): Writer
    {
        return new Writer(new WriterOptions(tempFolder: self::tempFolder()));
    }

    private static function tempFolder(): string
    {
        $folder = storage_path('app/sheet-tmp');
        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        return $folder;
    }

    /** "Establishment Name *", "Connected Company (if any)" → "establishment name", "connected company". */
    private static function key(string $heading): string
    {
        return trim(preg_replace(['/\(.*?\)|\*/u', '/\s+/u'], ['', ' '], mb_strtolower($heading)));
    }
}
