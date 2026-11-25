<?php

namespace App\Services\Finance;

use App\Support\SheetImport;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell\FormulaCell;

/**
 * Reads invoices kept as printed Excel invoices (the client formats: TOESL, Laxmi, GNAL, Rallis, Godrej,
 * Trustin, WWSS…), one invoice per sheet tab: the "Invoice No :" and "Date :" on the right of the header,
 * the purchaser's name, address, GST, state code and PO on the left, then the table of charges (a
 * Description or name column and an Amount / Total column, with Designation, Attendance, Rate…), and
 * under it Sub Total, Service Charges @ x%, more charges, Total, the GST rows and Grand Total.
 *
 * Charges above a "Sub Total" that is followed by "Service Charges @ x%" are the ones the service charge
 * is on; charges after it are other charges. The tax is read from the IGST / CGST / G.S.T rows (an "SEZ
 * Exemption" row makes it SEZ; none at all, no tax). The grand total worked out is checked against the sheet's.
 */
class PrintedInvoice
{
    /** Labels in the purchaser block that are not part of the name or address. */
    private const LABELS = '/^(tax invoice|customer name|purchaser\'?s name( & address)?|to,?|address\s*:?|bill to\s*:?-?|ship to\s*:?-?)$/i';

    /**
     * The invoices in a file: one per sheet that has an "Invoice No :" label. Sheets without one are skipped.
     *
     * @return list<array{sheet: string, number: string, date: ?CarbonImmutable, values: array<string, mixed>, sheet_total: ?float, errors: list<string>, warnings: list<string>}>
     */
    public static function read(string $path): array
    {
        $reader = SheetImport::reader();
        $reader->open($path);
        $invoices = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $grid = [];
            foreach ($sheet->getRowIterator() as $number => $row) {
                $cells = array_map(fn ($c) => $c instanceof FormulaCell ? $c->getComputedValue() : $c->getValue(), $row->cells);
                if (collect($cells)->contains(fn ($v) => trim(self::text($v)) !== '')) {
                    $grid[$number] = $cells;
                }
                if ($number > 300) {
                    break;
                }
            }
            if ($invoice = self::invoice($sheet->getName(), $grid)) {
                $invoices[] = $invoice;
            }
        }
        $reader->close();

        return $invoices;
    }

    /** Whether a file is a printed invoice rather than the import template. */
    public static function looksPrinted(string $path): bool
    {
        return rescue(fn () => self::read($path) !== [], false, false);
    }

    /**
     * @param  array<int, array<int, mixed>>  $grid  sheet row => cells (0 is A)
     */
    private static function invoice(string $name, array $grid): ?array
    {
        // "Invoice No :" with the number on its right.
        $label = null;
        foreach ($grid as $r => $cells) {
            foreach ($cells as $c => $v) {
                if (preg_match('/^invoice\s*no\.?\s*:/i', trim(self::text($v))) && ($number = self::right($cells, $c)) !== null) {
                    $label = [$r, $c, $number];
                    break 2;
                }
            }
        }
        if (! $label) {
            return null;
        }
        [$labelRow, $labelCol, $number] = $label;
        $errors = [];

        // Date : on the right of the header.
        $date = null;
        foreach ($grid as $r => $cells) {
            if ($r >= $labelRow && preg_match('/^date\s*:?$/i', trim(self::text($cells[$labelCol] ?? ''))) && ($d = self::right($cells, $labelCol, raw: true)) !== null) {
                $date = self::date($d);
                if (! $date) {
                    $errors[] = __('":value" is not a date.', ['value' => self::text($d)]);
                }
                break;
            }
        }

        // The table's heading row: a row under the header with an Amount / Total column.
        $head = null;
        foreach ($grid as $r => $cells) {
            if ($r <= $labelRow) {
                continue;
            }
            $texts = array_map(fn ($v) => mb_strtolower(trim(self::text($v))), $cells);
            $amountCol = null;
            foreach ($texts as $c => $t) {
                if (preg_match('/amount|total amt|total salary/', $t) && ! str_contains($t, 'amount of unit')) {
                    $amountCol = $c;
                }
            }
            if ($amountCol !== null && count(array_filter($texts)) >= 2 && $amountCol > 0) {
                $head = [$r, $texts, $amountCol];
                break;
            }
        }
        if (! $head) {
            return ['sheet' => $name, 'number' => $number, 'date' => $date, 'values' => MasterInvoice::normalize([]), 'sheet_total' => null,
                'errors' => [__('no table of charges was found (a heading row with Description and Amount).')], 'warnings' => []];
        }
        [$headRow, $heads, $amountCol] = $head;

        // Columns: the description is the first after the serial number; the others by their heading.
        $descCol = preg_match('/^(sr\.?\s*)?no\.?$/', $heads[0] ?? '') || ($heads[0] ?? '') === '' ? 1 : 0;
        $find = fn (string $pattern) => collect($heads)->filter(fn ($t, $c) => $c !== $amountCol && $c !== $descCol && $t !== '' && preg_match($pattern, $t))->keys()->first();
        $qtyCol = $find('/attendance|days|qty|quantity/');
        $rateCol = $find('/rate/');
        $unitCol = $find('/unit|uom/');
        $detailCols = collect($heads)->filter(fn ($t, $c) => ! in_array($c, [$amountCol, $descCol, $qtyCol, $rateCol, $unitCol], true) && $c > 0 && $t !== ''
            && preg_match('/designa|location|month|category|site/', $t))->keys()->all();
        // A heading that describes every line (GNAL: "Charges for manpower supply services at … (Oct - 26)").
        $descHead = trim(preg_replace('/\s+/', ' ', self::text($grid[$headRow][$descCol] ?? '')));
        $heading = mb_strlen($descHead) > 30 ? $descHead : '';

        // The purchaser: the cells left of the "Invoice No" column, from the top to the table.
        $lines = [];
        foreach ($grid as $r => $cells) {
            if ($r >= $headRow) {
                break;
            }
            $text = trim(implode(' ', array_filter(array_map(fn ($v) => trim(self::text($v)), array_slice($cells, 0, $labelCol)), fn ($t) => $t !== '')));
            if ($text !== '') {
                $lines[] = $text;
            }
        }
        $values = ['bill_name' => '', 'bill_address' => '', 'bill_gst' => '', 'bill_state' => '', 'ship_to' => '', 'po_no' => '', 'items' => [], 'other_items' => [], 'service_rate' => 0, 'tax_mode' => 'none', 'tax_rate' => (float) config('invoice.gst_rate')];
        $address = $ship = [];
        $shipping = false;
        $code = null;
        $duration = '';
        foreach ($lines as $line) {
            if (preg_match('/\b(\d{2}[A-Z]{5}\d{4}[A-Z][0-9A-Z]Z[0-9A-Z])\b/i', $line, $m) && preg_match('/gst/i', $line)) {
                $values['bill_gst'] = strtoupper($m[1]);
                continue;
            }
            if (preg_match('/p\.?\s*o\.?\s*(no|number)\.?\s*[:\-\s]*([A-Z0-9\/\-]*\d[A-Z0-9\/\-]*)/i', $line, $m)) {
                $values['po_no'] = $m[2];
                continue;
            }
            if (preg_match('/state\s*code\s*[:\-\s]*(\d{1,2})/i', $line, $m)) {
                $code = str_pad($m[1], 2, '0', STR_PAD_LEFT);
                continue;
            }
            if (preg_match('/^duration\s*:?\s*(.+)$/i', $line, $m)) {
                $duration = trim($m[1]);
                continue;
            }
            if (preg_match('/^(lut\s*no|state\s*-|sac\s*code)/i', $line)) {
                continue;
            }
            if (preg_match('/^ship\s*to\s*:?-?\s*(.*)$/i', $line, $m)) {
                $shipping = true;
                if (trim($m[1]) !== '') {
                    $ship[] = trim($m[1]);
                }
                continue;
            }
            $line = trim(preg_replace('/^(bill\s*to\s*:?-?|to,|address\s*:)\s*/i', '', $line));
            if ($line === '' || preg_match(self::LABELS, $line)) {
                continue;
            }
            if ($shipping) {
                $ship[] = $line;
            } elseif ($values['bill_name'] === '') {
                $values['bill_name'] = $line;
            } else {
                $address[] = $line;
            }
        }
        $values['bill_address'] = implode(', ', $address);
        $values['ship_to'] = implode(', ', $ship);
        // The GST number's state code wins over a "State Code" line (a sheet copied from another customer may keep the old one).
        $code = $values['bill_gst'] !== '' ? substr($values['bill_gst'], 0, 2) : $code;
        if ($code) {
            $state = config('invoice.state_names.'.$code);
            $values['bill_state'] = $state ? "{$state} ({$code})" : __('State code :code', ['code' => $code]);
        }

        // The charges and the summary rows under them.
        $service = false;      // a Service Charges row was read: later charges are other charges
        $subTotal = false;
        $sheetTotal = null;
        $taxed = false;
        foreach ($grid as $r => $cells) {
            if ($r <= $headRow) {
                continue;
            }
            $texts = array_map(fn ($v) => trim(self::text($v)), $cells);
            $label = collect($texts)->first(fn ($t, $c) => $c !== $amountCol && $t !== '' && ! is_numeric($t)) ?? '';
            $lower = mb_strtolower($label);
            $amount = MasterInvoice::number($texts[$amountCol] ?? '');
            if (preg_match('/^(for srympex|terms|declaration|authori[sz]ed)/', $lower)) {
                break;
            }
            if (preg_match('/grand\s*total|total\s*amount\s*rs|bill\s*amount/', $lower)) {
                $sheetTotal = $amount;
                continue;
            }
            if (preg_match('/sez|exemption/', $lower)) {
                $values['tax_mode'] = 'sez';
                continue;
            }
            if (preg_match('/\b(i\s*gst|cgst|sgst|g\.?\s*s\.?\s*t\.?)\b.*?([\d.]+)\s*%/', $lower, $m)) {
                if (! $taxed) {
                    $values['tax_mode'] = preg_match('/cgst|sgst/', $lower) ? 'cgst_sgst' : 'igst';
                    // CGST and SGST rows each carry half the rate.
                    $values['tax_rate'] = (float) $m[2] * ($values['tax_mode'] === 'cgst_sgst' ? 2 : 1);
                    $taxed = true;
                }
                continue;
            }
            if (preg_match('/service\s*charge.*?([\d.]+)\s*%/', $lower, $m)) {
                $values['service_rate'] = (float) $m[1];
                $service = true;
                continue;
            }
            if (preg_match('/sub\s*total/', $lower)) {
                $subTotal = true;
                continue;
            }
            if (preg_match('/^total|total\s*(attendance|ot|tax)/', $lower)) {
                continue;
            }

            $description = trim($texts[$descCol] ?? '');
            if ($amount === null || $amount == 0.0 || $description === '' || is_numeric($description)) {
                continue;
            }
            $qty = $qtyCol !== null ? MasterInvoice::number($texts[$qtyCol] ?? '') : null;
            $rate = $rateCol !== null ? MasterInvoice::number($texts[$rateCol] ?? '') : null;
            // Qty × rate only when it gives the amount (a total salary with OT is kept as the amount).
            $exact = $qty !== null && $rate !== null && abs(round($qty * $rate, 2) - $amount) < 0.05;
            // A deduction ("Less Canteen(-)", "(-) Travelling", "Less: Advance") is taken off, whatever sign the sheet shows.
            if (self::isDeduction($description)) {
                [$amount, $exact] = [-abs($amount), false];
            }
            $detail = collect($detailCols)->map(fn ($c) => self::detail($cells[$c] ?? null))->filter()->implode(', ');
            $values[$service ? 'other_items' : 'items'][] = [
                'description' => $description,
                'detail' => collect([$heading, $detail, $duration])->filter()->implode(', '),
                'qty' => $exact ? self::plain($qty) : '',
                'unit' => $exact && $unitCol !== null ? trim($texts[$unitCol] ?? '') : '',
                'rate' => $exact ? self::plain($rate) : '',
                'amount' => self::plain($amount),
            ];
        }
        if (! $service && $subTotal) {
            // A Sub Total without a service charge: every charge is a plain charge.
            $values['service_rate'] = 0;
        }

        $values = MasterInvoice::normalize($values);
        if ($values['bill_name'] === '') {
            $errors[] = __('the customer\'s name was not found.');
        }
        if (! $values['items'] && ! $values['other_items']) {
            $errors[] = __('no charges were found under the heading row.');
        }
        // A grand total that doesn't add up doesn't stop the invoice: it is imported, and named to be checked.
        $warnings = [];
        $worked = MasterInvoice::totals($values)['grand_total'];
        if ($sheetTotal !== null && abs($worked - $sheetTotal) > 1) {
            $warnings[] = __('imported as :no, but its charges and tax come to :worked while the sheet\'s grand total is :sheet. Open it and check the charges and the GST.',
                ['no' => $number, 'worked' => number_format($worked, 2), 'sheet' => number_format($sheetTotal, 2)]);
        }

        return ['sheet' => $name, 'number' => $number, 'date' => $date, 'values' => $values, 'sheet_total' => $sheetTotal, 'errors' => $errors, 'warnings' => $warnings];
    }

    /** The first filled cell right of a column. */
    private static function right(array $cells, int $col, bool $raw = false): mixed
    {
        foreach ($cells as $c => $v) {
            if ($c > $col && trim(self::text($v)) !== '') {
                return $raw ? $v : trim(self::text($v));
            }
        }

        return null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }
        if (is_numeric($value) && $value > 30000 && $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value);
        }
        $text = trim((string) $value);
        foreach (['!d-m-Y', '!d/m/Y', '!d.m.Y', '!d-M-Y', '!d-M-y', '!d M Y', '!Y-m-d'] as $format) {
            $date = rescue(fn () => CarbonImmutable::createFromFormat($format, $text), null, false);
            if ($date instanceof CarbonImmutable && $date->year >= 2000 && $date->year <= 2100) {
                return $date;
            }
        }

        return null;
    }

    /** A detail cell: a month written as a date (Trustin's 01-10-2026) as "Oct 26". */
    private static function detail(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('M y');
        }
        if (is_numeric($value) && $value > 30000 && $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->format('M y');
        }

        return trim(self::text($value));
    }

    private static function plain(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    private static function text(mixed $v): string
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('d-m-Y'),
            is_float($v) && floor($v) === $v && abs($v) < 1e15 => sprintf('%.0f', $v),
            is_scalar($v) => trim((string) $v),
            default => '',
        };
    }

    /** A charge line that is taken off: starts with "Less", or is marked (-). */
    public static function isDeduction(string $description): bool
    {
        return (bool) preg_match('/^\s*less\b|\(\s*-\s*\)|^\s*-\s*[a-z]/i', $description);
    }
}
