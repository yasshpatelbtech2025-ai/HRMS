<?php

namespace App\Services\Finance;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\Invoice;
use App\Services\Invoice\PayrollInvoiceLines;
use App\Support\Letters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Finance › Invoice: the one invoice for every company. The customer (bill to / ship to), the
 * charges (with the service charge on them, if any), other charges (no service charge), and the tax:
 * IGST, CGST + SGST, SEZ (IGST shown and taken off) or none.
 *
 * Values: bill_name, bill_address, bill_gst, bill_state, ship_to, po_no (the customer's GST and PO from the company),
 * issuer (Srympex's SAC, HSN, LUT, MSME and service category from Firm details, kept as they were when saved),
 * items / other_items (lists of description, detail, qty, unit, rate, amount),
 * service_rate, tax_mode, tax_rate. A line's amount is qty × rate when both are given.
 */
class MasterInvoice
{
    public const TAX_MODES = ['igst' => 'IGST (other state)', 'cgst_sgst' => 'CGST + SGST (same state)', 'sez' => 'SEZ / LUT (IGST exempted)', 'none' => 'No tax'];

    public const LINE = ['description' => '', 'detail' => '', 'qty' => '', 'unit' => '', 'rate' => '', 'amount' => ''];

    /** The values with every key there, numbers as numbers, empty lines left out. */
    public static function normalize(array $v): array
    {
        $lines = fn ($list) => collect($list ?? [])->map(fn ($l) => array_map(fn ($x) => trim((string) $x), array_intersect_key((array) $l + self::LINE, self::LINE)))
            ->reject(fn ($l) => collect($l)->every(fn ($x) => $x === ''))->values()->all();

        return [
            'bill_name' => trim((string) ($v['bill_name'] ?? '')),
            'bill_address' => trim((string) ($v['bill_address'] ?? '')),
            'bill_gst' => strtoupper(trim((string) ($v['bill_gst'] ?? ''))),
            'bill_state' => trim((string) ($v['bill_state'] ?? '')),
            'ship_to' => trim((string) ($v['ship_to'] ?? '')),
            'po_no' => trim((string) ($v['po_no'] ?? '')),
            'issuer' => array_map(fn ($x) => trim((string) $x), array_intersect_key((array) ($v['issuer'] ?? []) + self::firmDetails(), self::firmDetails())),
            'items' => $lines($v['items'] ?? []),
            'other_items' => $lines($v['other_items'] ?? []),
            'service_rate' => (float) ($v['service_rate'] ?? 0),
            'tax_mode' => array_key_exists($v['tax_mode'] ?? '', self::TAX_MODES) ? $v['tax_mode'] : 'igst',
            'tax_rate' => (float) ($v['tax_rate'] ?? config('invoice.gst_rate')),
        ];
    }

    public static function number(mixed $value): ?float
    {
        $value = str_replace([',', ' ', '₹'], '', trim((string) $value));

        return is_numeric($value) ? (float) $value : null;
    }

    /** A line's amount: qty × rate when both are given, else the amount typed. */
    public static function amount(array $line): float
    {
        $qty = self::number($line['qty'] ?? null);
        $rate = self::number($line['rate'] ?? null);

        return round($qty !== null && $rate !== null ? $qty * $rate : (self::number($line['amount'] ?? null) ?? 0), 2);
    }

    public static function percent(float $rate): string
    {
        return rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.').'%';
    }

    /**
     * @return array{sub_total: float, service: float, other: float, total: float, taxes: list<array{0: string, 1: float}>, grand_total: float, words: string}
     */
    public static function totals(array $v): array
    {
        $v = self::normalize($v);
        $sub = round(collect($v['items'])->sum(fn ($l) => self::amount($l)), 2);
        $service = round($sub * $v['service_rate'] / 100, 2);
        $other = round(collect($v['other_items'])->sum(fn ($l) => self::amount($l)), 2);
        $total = round($sub + $service + $other, 2);
        $rate = $v['tax_rate'];
        $taxes = match ($v['tax_mode']) {
            'igst' => [['IGST @ '.self::percent($rate), round($total * $rate / 100, 2)]],
            'cgst_sgst' => [['CGST @ '.self::percent($rate / 2), round($total * $rate / 200, 2)], ['SGST @ '.self::percent($rate / 2), round($total * $rate / 200, 2)]],
            'sez' => [['IGST @ '.self::percent($rate), $igst = round($total * $rate / 100, 2)], ['Less: IGST @ '.self::percent($rate).' (SEZ Exemption)', -$igst]],
            default => [],
        };
        $grand = round($total + array_sum(array_column($taxes, 1)), 2);

        return [
            'sub_total' => $sub, 'service' => $service, 'other' => $other, 'total' => $total, 'taxes' => $taxes, 'grand_total' => $grand,
            'words' => $grand > 0 ? 'Rupees '.Letters::words($grand) : '',
        ];
    }

    /**
     * A new invoice's values: the company's last invoice (here, else at the old Invoice), else its record;
     * with a month that has a salary sheet, the charges from the payroll.
     *
     * @return array{values: array, from: ?string, payroll: ?bool}
     */
    public static function defaults(?Company $company, ?CarbonImmutable $month): array
    {
        $blank = self::normalize(['service_rate' => 0, 'tax_rate' => config('invoice.gst_rate')]);
        if (! $company) {
            return ['values' => $blank, 'from' => null, 'payroll' => null];
        }

        $last = FinanceInvoice::where('company_id', $company->id)->orderByDesc('invoice_date')->orderByDesc('id')->first();
        $old = $last ? null : Invoice::where('company_id', $company->id)->latest('invoice_date')->latest('id')->first();
        if ($last) {
            $values = self::normalize($last->values);
            $from = $last->invoice_no;
        } else {
            $address = $old?->customer_address ?? collect([$company->address_line_1, $company->address_line_2, $company->village, $company->city, $company->taluka, $company->district, $company->state.($company->pincode ? ' - '.$company->pincode : '')])->filter()->implode(",\n");
            $gst = $old?->customer_gst ?? $company->gst_no;
            $code = $company->gst_state_code ?: (preg_match('/^(\d{2})/', (string) $gst, $m) ? $m[1] : null);
            $values = self::normalize([
                'bill_name' => $old?->customer_name ?? $company->establishment_name,
                'bill_address' => $address,
                'bill_gst' => $gst,
                'po_no' => $company->po_no,
                'bill_state' => $company->state ? $company->state.($code ? " ({$code})" : '') : '',
                'items' => collect($old?->lines ?? [])->map(fn ($l) => ['description' => $l['description'], 'amount' => $l['amount']])->all(),
                'other_items' => collect($old?->extra_lines ?? [])->map(fn ($l) => ['description' => $l['description'], 'amount' => $l['amount']])->all(),
                'service_rate' => $old ? $old->service_charge_rate : 0,
                // Same state as Srympex: CGST + SGST; another state: IGST.
                'tax_mode' => $code === config('invoice.issuer.state_code') ? 'cgst_sgst' : 'igst',
                'tax_rate' => $old?->gst_rate ?? config('invoice.gst_rate'),
            ]);
            $from = $old?->invoice_no;
        }

        // The customer's GST and PO number are kept on the company (Company › Company).
        if ($company->gst_no) {
            $values['bill_gst'] = $company->gst_no;
        }
        if ($company->po_no) {
            $values['po_no'] = $company->po_no;
        }
        if ($company->gst_state_code && $company->state) {
            $values['bill_state'] = "{$company->state} ({$company->gst_state_code})";
        }

        $payroll = null;
        if ($month) {
            $prefill = PayrollInvoiceLines::for($company, $month);
            $payroll = (bool) $prefill;
            if ($prefill) {
                $values['items'] = array_map(fn ($l) => ['description' => $l['description'], 'amount' => (string) $l['amount']] + self::LINE, $prefill['lines']);
                $values['other_items'] = array_map(fn ($l) => ['description' => $l['description'], 'amount' => (string) $l['amount']] + self::LINE, $prefill['extra_lines']);
                if (! $values['service_rate']) {
                    $values['service_rate'] = (float) config('invoice.service_charge_rate');
                }
            }
        }

        return ['values' => self::normalize($values), 'from' => $from, 'payroll' => $payroll];
    }

    /** Srympex's invoice details as set at Firm details (Company › Firm). */
    public static function firmDetails(): array
    {
        $firm = \App\Models\Firm::current();

        return [
            'sac' => (string) ($firm?->sac_code ?? ''), 'hsn' => (string) ($firm?->hsn_code ?? ''), 'lut' => (string) ($firm?->lut_no ?? ''),
            'msme' => (string) ($firm?->msme_no ?? ''), 'category' => (string) ($firm?->service_category ?? ''),
        ];
    }

    /** The right-hand block of the invoice: Srympex's GST and bank (config invoice.issuer), the firm's details, the state code. */
    public static function issuerDetails(array $v): array
    {
        $base = config('invoice.issuer.details');
        $i = $v['issuer'];

        return array_filter([
            'GST No' => $base['GST No'] ?? '', 'BANK' => $base['BANK'] ?? '', 'Bank A/C No' => $base['Bank A/C No'] ?? '', 'IFSC Code' => $base['IFSC Code'] ?? '',
            'SAC Code' => $i['sac'], 'HSN Code' => $i['hsn'], 'MSME No' => $i['msme'], 'LUT No' => $i['lut'],
            'Service Category' => $i['category'], 'State Code' => $base['State Code'] ?? '',
        ], fn ($value) => $value !== '');
    }

    /** The next invoice number in the financial year of $date (e.g. 26/27-365), after every number in $taken. */
    public static function nextNumber(string $date, iterable $taken): string
    {
        $d = CarbonImmutable::parse($date);
        $start = $d->month >= 4 ? $d->year : $d->year - 1;
        $prefix = sprintf('%02d/%02d-', $start % 100, ($start + 1) % 100);
        $max = 0;
        foreach ($taken as $no) {
            if (Str::startsWith((string) $no, $prefix) && preg_match('#(\d+)\s*$#', (string) $no, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** The invoice as an Excel sheet laid out like the firm's invoices, with working formulas. */
    public static function xlsx(FinanceInvoice $invoice, string $path): void
    {
        $v = self::normalize($invoice->values);
        $t = self::totals($v);
        $issuer = config('invoice.issuer');

        $thin = fn () => new Border(...array_map(fn ($n) => new BorderPart($n), [BorderName::TOP, BorderName::RIGHT, BorderName::BOTTOM, BorderName::LEFT]));
        $style = fn (bool $bold = false, ?CellAlignment $align = null, bool $border = true, ?string $format = null, int $size = 10, bool $wrap = false, ?string $fill = null) => new Style(
            fontBold: $bold, fontSize: $size, fontName: 'Calibri', cellAlignment: $align, cellVerticalAlignment: CellVerticalAlignment::CENTER,
            shouldWrapText: $wrap ?: null, border: $border ? $thin() : null, backgroundColor: $fill, format: $format,
        );
        $money = '#,##0.00';
        $text = $style(wrap: true);
        $bold = $style(true);
        $num = $style(align: CellAlignment::RIGHT, format: '#,##0.##');
        $amt = $style(align: CellAlignment::RIGHT, format: $money);
        $amtBold = $style(true, CellAlignment::RIGHT, format: $money);
        $head = $style(true, CellAlignment::CENTER, wrap: true, fill: 'E5E7EB');
        $plain = $style(border: false);
        $plainBold = $style(true, border: false);

        $options = new Options(pageSetup: new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, fitToHeight: 0, fitToWidth: 1));
        foreach ([1 => 5, 2 => 40, 3 => 20, 4 => 9, 5 => 8, 6 => 12, 7 => 15] as $col => $width) {
            $options->setColumnWidth($width, $col);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $r = 0;
        $add = function (array $cells, float $height = 0) use (&$r, $writer) {
            $writer->addRow(new Row($cells, $height));

            return ++$r;
        };
        $blank = fn (Style $s) => Cell::fromValue('', $s);
        $merge = fn (int $c1, int $r1, int $c2, int $r2) => $options->mergeCells($c1, $r1, $c2, $r2);

        // Title.
        $add([Cell::fromValue('TAX INVOICE', $style(true, CellAlignment::CENTER, size: 14)), ...array_fill(1, 6, $blank($bold))], 24);
        $merge(0, 1, 6, 1);

        // Customer on the left (A:D), Srympex's details on the right (E:F label, G value).
        $left = array_values(array_filter([
            ['Bill To :', true], [$v['bill_name'], true],
            ...array_map(fn ($line) => [$line, false], array_filter(array_map('trim', preg_split('/\r?\n/', $v['bill_address'])))),
            $v['bill_gst'] ? ['GST No : '.$v['bill_gst'], false] : null,
            $v['bill_state'] ? ['State : '.$v['bill_state'], false] : null,
            ...($v['ship_to'] !== '' ? [['Ship To :', true], ...array_map(fn ($line) => [$line, false], array_filter(array_map('trim', preg_split('/\r?\n/', $v['ship_to']))))] : []),
            $v['po_no'] ? ['PO No : '.$v['po_no'], false] : null,
        ]));
        $details = self::issuerDetails($v);
        $right = array_merge([['Invoice No :', (string) $invoice->invoice_no], ['Date :', $invoice->invoice_date?->format('d-m-Y') ?? '']],
            collect($details)->map(fn ($value, $label) => [$label.' :', (string) $value])->values()->all());
        for ($i = 0; $i < max(count($left), count($right)); $i++) {
            [$l, $lBold] = $left[$i] ?? ['', false];
            [$label, $value] = $right[$i] ?? ['', ''];
            $row = $add([Cell::fromValue($l, $lBold ? $bold : $text), $blank($text), $blank($text), $blank($text), Cell::fromValue($label, $text), $blank($text), Cell::fromValue($value, $text)]);
            $merge(0, $row, 3, $row);
            $merge(4, $row, 5, $row);
        }

        // The charges.
        $add(array_map(fn ($h) => Cell::fromValue($h, $head), ['No', 'Description', 'Details', 'Qty', 'Unit', 'Rate', 'Amount']), 20);
        $serial = 0;
        $line = function (array $l) use (&$serial, $add, $text, $num, $amt) {
            $qty = self::number($l['qty']);
            $rate = self::number($l['rate']);
            $cells = [Cell::fromValue(++$serial, $num), Cell::fromValue($l['description'], $text), Cell::fromValue($l['detail'], $text),
                $qty === null ? Cell::fromValue($l['qty'], $text) : Cell::fromValue($qty, $num), Cell::fromValue($l['unit'], $text),
                $rate === null ? Cell::fromValue($l['rate'], $text) : Cell::fromValue($rate, $amt)];

            return $cells;
        };
        $first = $r + 1;
        foreach ($v['items'] as $l) {
            $cells = $line($l);
            $rowNo = $r + 1;
            $cells[] = self::number($l['qty']) !== null && self::number($l['rate']) !== null
                ? new FormulaCell("=D{$rowNo}*F{$rowNo}", self::amount($l), $amt) : Cell::fromValue(self::amount($l), $amt);
            $add($cells);
        }
        $last = $r;
        // A totals line: its label across B:F, the formula (with its worked-out value) in G.
        $label = function (string $text, string $formula, float $value, bool $strong = false) use (&$r, $add, $bold, $style, $amt, $amtBold, $merge, $blank) {
            $rowNo = $r + 1;
            $cell = new FormulaCell($formula, $value, $strong ? $amtBold : $amt);
            $add([$blank($bold), Cell::fromValue($text, $strong ? $bold : $style()), $blank($bold), $blank($bold), $blank($bold), $blank($bold), $cell]);
            $merge(1, $rowNo, 5, $rowNo);

            return $rowNo;
        };
        $subRow = $label('Sub Total', $v['items'] ? "=SUM(G{$first}:G{$last})" : '=0', $t['sub_total'], true);
        $parts = ["G{$subRow}"];
        if ($v['service_rate'] > 0) {
            $parts[] = 'G'.$label('Service Charges @ '.self::percent($v['service_rate']), "=G{$subRow}*".self::percent($v['service_rate']), $t['service']);
        }
        if ($v['other_items']) {
            $o1 = $r + 1;
            foreach ($v['other_items'] as $l) {
                $cells = $line($l);
                $rowNo = $r + 1;
                $cells[] = self::number($l['qty']) !== null && self::number($l['rate']) !== null
                    ? new FormulaCell("=D{$rowNo}*F{$rowNo}", self::amount($l), $amt) : Cell::fromValue(self::amount($l), $amt);
                $add($cells);
            }
            $parts[] = "SUM(G{$o1}:G{$r})";
        }
        $totalRow = $label('Total', '='.implode('+', $parts), $t['total'], true);
        $taxRows = [];
        foreach ($t['taxes'] as $i => [$taxLabel, $taxAmount]) {
            $rate = $v['tax_mode'] === 'cgst_sgst' ? $v['tax_rate'] / 2 : $v['tax_rate'];
            $formula = ($v['tax_mode'] === 'sez' && $i === 1) ? '=-G'.end($taxRows) : "=G{$totalRow}*".self::percent($rate);
            $taxRows[] = $label($taxLabel, $formula, $taxAmount);
        }
        $label('Grand Total', '=G'.$totalRow.($taxRows ? '+'.implode('+', array_map(fn ($x) => "G{$x}", $taxRows)) : ''), $t['grand_total'], true);

        // In words, the declaration, signature and terms.
        $wordsRow = $add([Cell::fromValue($t['words'], $style(true, wrap: true)), ...array_fill(1, 6, $blank($bold))], 30);
        $merge(0, $wordsRow, 6, $wordsRow);
        if ($v['tax_mode'] === 'sez') {
            $add([Cell::fromValue('Declaration', $plainBold)]);
            $row = $add([Cell::fromValue(config('invoice.sez_declaration'), $style(border: false, wrap: true)), ...array_fill(1, 6, $blank($plain))], 30);
            $merge(0, $row, 6, $row);
        }
        $add([Cell::fromValue('')]);
        $add([Cell::fromValue($issuer['signatory'], $plainBold)]);
        foreach (range(1, 4) as $_) {
            $add([Cell::fromValue('')]);
        }
        $add([Cell::fromValue('Authorised Signatory', $plainBold), $blank($plain), $blank($plain), $blank($plain), Cell::fromValue('Company Seal', $plainBold)]);
        $add([Cell::fromValue('')]);
        $add([Cell::fromValue('Terms & Conditions :', $plainBold)]);
        foreach (config('invoice.terms') as $term) {
            $add([Cell::fromValue($term, $plain)]);
        }

        $writer->close();
    }
}
