<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\Invoice;
use App\Services\Finance\MasterInvoice;
use App\Services\Finance\PrintedInvoice;
use App\Support\Activity;
use App\Support\SheetImport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance › Invoice › Import Invoices: many invoices from one Excel sheet, a row per charge. A row that
 * names a company or customer (or a new invoice number) starts an invoice; the rows under it with those
 * left empty are more charges on it. A company fills the customer, GST, state, PO and tax as on
 * New invoice; anything typed on the sheet wins. Nothing is saved unless every row is right.
 */
class FinanceInvoiceImportController extends Controller
{
    /** The template's columns: first name => other names it may have. */
    public const HEADINGS = [
        ['Invoice No', 'Invoice Number', 'Inv No'],
        ['Invoice Date', 'Date'],
        ['Company'],
        ['Customer Name', 'Customer', 'Bill To'],
        ['Customer Address', 'Address'],
        ['Customer GST No', 'GST No', 'GSTIN'],
        ['Customer State', 'State'],
        ['Ship To'],
        ['PO No', 'PO Number'],
        ['Tax', 'Tax Type'],
        ['GST Rate %', 'GST Rate', 'Tax Rate'],
        ['Service Charge %', 'Service Charge'],
        ['Line Type', 'Type'],
        ['Description'],
        ['Detail', 'Details'],
        ['Qty', 'Quantity'],
        ['Unit'],
        ['Rate'],
        ['Amount'],
    ];

    /** What may be written in the Tax column. */
    private const TAX_WORDS = [
        'igst' => 'igst', 'cgst+sgst' => 'cgst_sgst', 'cgst + sgst' => 'cgst_sgst', 'cgst sgst' => 'cgst_sgst', 'cgst_sgst' => 'cgst_sgst', 'cgst/sgst' => 'cgst_sgst',
        'sez' => 'sez', 'lut' => 'sez', 'sez / lut' => 'sez', 'none' => 'none', 'no tax' => 'none', 'nil' => 'none', 'no' => 'none',
    ];

    public function template(): StreamedResponse
    {
        $company = Company::orderBy('establishment_name')->value('establishment_name') ?? 'Company name as in the HRMS';

        return SheetImport::template('invoice-import-template.xlsx', array_map(fn ($h) => $h[0], self::HEADINGS), [
            ['', date('d-m-Y'), $company, '', '', '', '', '', '', '', '18', '8.5', 'Charge', 'Manpower Supply Charges', 'October 2026', '', '', '', '150000'],
            ['', '', '', '', '', '', '', '', '', '', '', '', 'Charge', 'Employers PF Contribution @ 13%', '', '', '', '', '19500'],
            ['', '', '', '', '', '', '', '', '', '', '', '', 'Other', 'Food Expense', '', '20', 'Plates', '85', ''],
            ['', date('d-m-Y'), '', 'Customer without a company', 'Address line, City', '24ABCDE1234F1Z5', 'Gujarat (24)', '', 'PO-123', 'CGST+SGST', '18', '', 'Charge', 'Labour Supply', '', '', '', '', '45000'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'mode' => ['nullable', 'in:bulk,format'],
            'format' => ['nullable', 'required_if:mode,format', 'in:'.implode(',', array_keys(config('invoice.import_formats', [])))],
            'company' => ['nullable', 'uuid'],
            'file' => ['required_without:files', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'files' => ['array', 'max:50'], 'files.*' => ['file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['format.required_if' => __('Choose the client\'s invoice format.'), 'file.required_without' => __('Choose a file to upload.'), 'file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.'),
            'files.*.mimes' => __('Each file must be an .xlsx file. Save .xls files as .xlsx first.')]);
        $files = array_values(array_filter($request->file('files') ?: [$request->file('file')]));
        // A client's invoice format was chosen (or the files are printed invoices / several files): each tab with an
        // "Invoice No :" is an invoice. Bulk upload is the template, a row per charge.
        $mode = $request->input('mode');
        if ($mode === 'format' || ($mode !== 'bulk' && (count($files) > 1 || (strtolower($files[0]->getClientOriginalExtension()) === 'xlsx' && PrintedInvoice::looksPrinted($files[0]->getRealPath()))))) {
            $company = $request->filled('company') ? Company::where('uuid', $request->input('company'))->first() : null;

            return $this->storePrinted($files, $request, $request->input('format'), $company);
        }
        if (count($files) > 1) {
            return back()->withErrors(['file' => __('Bulk upload takes one filled-in template. For several invoice files, choose "Client invoice format".')]);
        }
        $file = $files[0];
        $rows = SheetImport::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', self::HEADINGS);
        if ($rows === []) {
            return back()->withErrors(['file' => __('The file has no invoices. It needs a heading row with "Description" and "Amount", as in the template.')]);
        }

        $companies = Company::orderBy('establishment_name')->get();
        $byName = $companies->keyBy(fn (Company $c) => self::key($c->establishment_name));
        $taken = FinanceInvoice::withTrashed()->pluck('invoice_no')->merge(Invoice::withTrashed()->pluck('invoice_no'))->merge(config('invoice.issued_numbers', []))
            ->map(fn ($no) => mb_strtolower(trim((string) $no)))->all();

        $errors = [];
        $invoices = []; // each: row, number, date, company, values
        $current = null;
        foreach ($rows as $row => $r) {
            $starts = $current === null || filled($r['Company']) || filled($r['Customer Name'])
                || (filled($r['Invoice No']) && mb_strtolower($r['Invoice No']) !== mb_strtolower((string) $invoices[$current]['number']));
            if ($starts) {
                $company = null;
                if (filled($r['Company'])) {
                    $company = $byName->get(self::key($r['Company']));
                    if (! $company) {
                        $errors[] = __('Row :row: no company named ":name". Write it as in Company › Company, or leave Company empty and fill in the customer.', ['row' => $row, 'name' => $r['Company']]);
                    }
                }
                $date = filled($r['Invoice Date']) ? self::date($r['Invoice Date']) : CarbonImmutable::today();
                if (! $date) {
                    $errors[] = __('Row :row: ":date" is not a date. Write it as 19-11-2026.', ['row' => $row, 'date' => $r['Invoice Date']]);
                }
                $values = MasterInvoice::defaults($company, null)['values'];
                $values['items'] = $values['other_items'] = [];
                foreach (['Customer Name' => 'bill_name', 'Customer Address' => 'bill_address', 'Customer GST No' => 'bill_gst', 'Customer State' => 'bill_state', 'Ship To' => 'ship_to', 'PO No' => 'po_no'] as $column => $key) {
                    if (filled($r[$column])) {
                        $values[$key] = $r[$column];
                    }
                }
                if (filled($r['Tax'])) {
                    $mode = self::TAX_WORDS[mb_strtolower(trim($r['Tax']))] ?? null;
                    if ($mode === null) {
                        $errors[] = __('Row :row: Tax ":tax" is not one of IGST, CGST+SGST, SEZ or None.', ['row' => $row, 'tax' => $r['Tax']]);
                    }
                    $values['tax_mode'] = $mode ?? 'igst';
                } elseif (! $company && filled($values['bill_gst'])) {
                    // Without a company: CGST + SGST when the customer's GST number is from Srympex's state, else IGST.
                    $values['tax_mode'] = str_starts_with($values['bill_gst'], (string) config('invoice.issuer.state_code')) ? 'cgst_sgst' : 'igst';
                }
                foreach (['GST Rate %' => ['tax_rate', 'GST rate'], 'Service Charge %' => ['service_rate', 'Service charge']] as $column => [$key, $label]) {
                    if (filled($r[$column])) {
                        $n = MasterInvoice::number(rtrim($r[$column], '%'));
                        if ($n === null || $n < 0 || $n > 100) {
                            $errors[] = __('Row :row: :label ":value" must be a percentage from 0 to 100.', ['row' => $row, 'label' => __($label), 'value' => $r[$column]]);
                        } else {
                            $values[$key] = $n;
                        }
                    }
                }
                if (blank($values['bill_name'])) {
                    $errors[] = __('Row :row: fill in the Company or the Customer Name.', ['row' => $row]);
                }
                $invoices[] = ['row' => $row, 'number' => trim($r['Invoice No']), 'date' => $date, 'company' => $company, 'values' => $values];
                $current = array_key_last($invoices);
            }

            // The charge on this row.
            $line = ['description' => $r['Description'], 'detail' => $r['Detail'], 'qty' => $r['Qty'], 'unit' => $r['Unit'], 'rate' => $r['Rate'], 'amount' => $r['Amount']];
            if (collect($line)->every(fn ($x) => trim((string) $x) === '')) {
                continue;
            }
            if (blank($line['description'])) {
                $errors[] = __('Row :row: the charge needs a Description.', ['row' => $row]);
            }
            foreach (['qty' => 'Qty', 'rate' => 'Rate', 'amount' => 'Amount'] as $key => $label) {
                if (filled($line[$key]) && MasterInvoice::number($line[$key]) === null) {
                    $errors[] = __('Row :row: :label ":value" must be a number.', ['row' => $row, 'label' => __($label), 'value' => $line[$key]]);
                }
            }
            if (blank($line['amount']) && (blank($line['qty']) || blank($line['rate']))) {
                $errors[] = __('Row :row: give the Amount, or the Qty and Rate.', ['row' => $row]);
            }
            $type = mb_strtolower(trim($r['Line Type']));
            if ($type !== '' && ! in_array($type, ['charge', 'charges', 'other', 'other charge', 'other charges'], true)) {
                $errors[] = __('Row :row: Line Type ":type" must be Charge or Other.', ['row' => $row, 'type' => $r['Line Type']]);
            }
            $invoices[$current]['values'][str_starts_with($type, 'other') ? 'other_items' : 'items'][] = $line;
        }

        // Numbers: the ones written must be new; the rest follow on from the last one used.
        $seen = [];
        foreach ($invoices as $i => $invoice) {
            if (! $invoice['values']['items'] && ! $invoice['values']['other_items']) {
                $errors[] = __('Row :row: the invoice for :customer has no charges.', ['row' => $invoice['row'], 'customer' => $invoice['values']['bill_name'] ?: __('the customer')]);
            }
            if ($invoice['number'] === '') {
                continue;
            }
            $no = mb_strtolower($invoice['number']);
            if (in_array($no, $taken, true)) {
                $errors[] = __('Row :row: invoice number :no is already used.', ['row' => $invoice['row'], 'no' => $invoice['number']]);
            } elseif (isset($seen[$no])) {
                $errors[] = __('Row :row: invoice number :no is on the sheet twice (rows :first and :row).', ['row' => $invoice['row'], 'no' => $invoice['number'], 'first' => $seen[$no]]);
            }
            $seen[$no] = $invoice['row'];
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }

        $made = [];
        DB::transaction(function () use ($invoices, $taken, $request, &$made) {
            $used = array_merge($taken, array_map(fn ($i) => mb_strtolower($i['number']), array_filter($invoices, fn ($i) => $i['number'] !== '')));
            foreach ($invoices as $invoice) {
                $number = $invoice['number'] !== '' ? $invoice['number'] : MasterInvoice::nextNumber($invoice['date']->toDateString(), $used);
                $used[] = mb_strtolower($number);
                $values = MasterInvoice::normalize(['issuer' => MasterInvoice::firmDetails()] + $invoice['values']);
                $made[] = FinanceInvoice::create([
                    'company_id' => $invoice['company']?->id,
                    'invoice_no' => $number,
                    'invoice_date' => $invoice['date']->toDateString(),
                    'customer' => Str::limit($values['bill_name'], 250, ''),
                    'total' => MasterInvoice::totals($values)['grand_total'],
                    'values' => $values,
                    'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                ])->invoice_no;
            }
        });
        Activity::record('bulk', description: __('Imported :count invoice(s) (:numbers) from :file', ['count' => count($made), 'numbers' => implode(', ', $made), 'file' => $file->getClientOriginalName()]));

        return redirect()->route('finance.index')->with('status', trans_choice('{1} 1 invoice imported: :numbers.|[2,*] :count invoices imported: :numbers.', count($made), ['count' => count($made), 'numbers' => implode(', ', $made)]));
    }

    /**
     * Invoices as printed for the clients: one per sheet tab, read by PrintedInvoice. The customer, GST, state,
     * PO, charges, service charge and tax come from the sheet, and the sheet's invoice number is kept. The
     * company is the one named as the customer, if any. Each invoice stands on its own: the right ones are saved and
 * the others listed to fix and upload again.
     *
     * @param  list<\Illuminate\Http\UploadedFile>  $files
     */
    private function storePrinted(array $files, Request $request, ?string $format = null, ?Company $company = null): RedirectResponse
    {
        // The format's company (Laxmi, GNAL …) unless one was chosen on the form; else the customer named on the invoice.
        $company ??= ($name = config("invoice.import_formats.{$format}.company")) ? Company::where('establishment_name', $name)->first() : null;
        $byName = Company::orderBy('establishment_name')->get()->keyBy(fn (Company $c) => self::key($c->establishment_name));
        $taken = FinanceInvoice::withTrashed()->pluck('invoice_no')->merge(Invoice::withTrashed()->pluck('invoice_no'))->merge(config('invoice.issued_numbers', []))
            ->map(fn ($no) => mb_strtolower(trim((string) $no)))->all();
        $errors = [];
        $checks = [];
        $invoices = [];
        $seen = [];
        foreach ($files as $file) {
            $name = $file->getClientOriginalName();
            $read = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? rescue(fn () => PrintedInvoice::read($file->getRealPath()), null, false) : [];
            if ($read === null) {
                $errors[] = __(':file: the file could not be read. Open it in Excel and save it again as .xlsx.', ['file' => $name]);

                continue;
            }
            if ($read === []) {
                $errors[] = __(':file: no invoice was found. A tab needs "Invoice No :" in its header and a table of charges (an annexure has none).', ['file' => $name]);

                continue;
            }
            foreach ($read as $invoice) {
                $where = count($read) > 1 ? "{$name} ({$invoice['sheet']})" : $name;
                $own = array_map(fn ($error) => "{$where}: {$error}", $invoice['errors']);
                $no = mb_strtolower($invoice['number']);
                if (in_array($no, $taken, true)) {
                    $own[] = __(':file: invoice number :no is already used.', ['file' => $where, 'no' => $invoice['number']]);
                } elseif (isset($seen[$no])) {
                    $own[] = __(':file: invoice number :no is also in :other.', ['file' => $where, 'no' => $invoice['number'], 'other' => $seen[$no]]);
                }
                $seen[$no] ??= $where;
                if ($own) {
                    array_push($errors, ...$own);

                    continue;
                }
                $invoices[] = $invoice + ['company' => $company ?? $byName->get(self::key($invoice['values']['bill_name']))];
                array_push($checks, ...array_map(fn ($w) => "{$where}: {$w}", $invoice['warnings'] ?? []));
            }
        }
        // Invoices are separate: the right ones are saved, the others listed to fix and upload again.
        if (! $invoices) {
            return back()->with('import_errors', $errors);
        }

        $made = [];
        DB::transaction(function () use ($invoices, $request, $format, &$made) {
            foreach ($invoices as $invoice) {
                $values = MasterInvoice::normalize(['issuer' => MasterInvoice::firmDetails()] + $invoice['values']);
                $made[] = FinanceInvoice::create([
                    'format' => $format ?? 'master',
                    'company_id' => $invoice['company']?->id,
                    'invoice_no' => $invoice['number'],
                    'invoice_date' => ($invoice['date'] ?? CarbonImmutable::today())->toDateString(),
                    'customer' => Str::limit($values['bill_name'], 250, ''),
                    'total' => MasterInvoice::totals($values)['grand_total'],
                    'values' => $values,
                    'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                ])->invoice_no;
            }
        });
        Activity::record('bulk', description: __('Imported :count invoice(s) (:numbers) from :file', ['count' => count($made), 'numbers' => implode(', ', $made),
            'file' => collect($files)->map(fn ($f) => $f->getClientOriginalName())->implode(', ')]));

        return redirect()->route('finance.index')->with('status', trans_choice('{1} 1 invoice imported: :numbers.|[2,*] :count invoices imported: :numbers.', count($made), ['count' => count($made), 'numbers' => implode(', ', $made)]))
            ->with('import_partial', $errors)->with('import_check', $checks);
    }

    private static function key(string $name): string
    {
        return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($name));
    }

    /** A date as Excel gives it (2026-11-19 00:00) or as typed (19-11-2026, 19/11/2026, 19.11.2026). */
    private static function date(string $text): ?CarbonImmutable
    {
        $text = trim($text);
        foreach (['!Y-m-d H:i', '!Y-m-d', '!d-m-Y', '!d/m/Y', '!d.m.Y', '!d-m-y', '!d/m/y', '!d M Y', '!d-M-Y', '!d-M-y'] as $format) {
            $date = rescue(fn () => CarbonImmutable::createFromFormat($format, $text), null, false);
            if ($date instanceof CarbonImmutable && $date->year >= 2000 && $date->year <= 2100) {
                return $date->startOfDay();
            }
        }

        return null;
    }
}
