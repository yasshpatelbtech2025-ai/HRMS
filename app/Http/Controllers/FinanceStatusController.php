<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Services\Finance\MasterInvoice;
use App\Support\Activity;
use App\Support\SheetImport;
use App\Support\TableExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance › Status Invoice: the bill tracker. A row for every invoice made at Finance › Invoice,
 * its base amount, GST and total from the invoice itself; what was paid (status, TDS, credit note,
 * received date and amount, remarks) typed here or read from the tracker sheet.
 */
class FinanceStatusController extends Controller
{
    public const HEADINGS = ['No', 'Company', 'C/P', 'Invoice No', 'Invoice Date', 'Invoice Status', 'Invoice Month', 'GST No', 'Base Amount', 'GST (%)',
        'IGST Amount', 'CGST', 'SGST', 'Total', 'TDS (%)', 'TDS Amount', 'Credit Note', 'Receivable Amount', 'Received Date', 'Received Amount', 'Pending Amount', 'Invoice Details', 'Remarks'];

    /** The tracker sheet's columns read on upload: first name => other names. */
    private const IMPORT = [
        ['Invoice No', 'Invoice Number', 'Inv No'], ['Invoice Status', 'Status'], ['TDS (%)', 'TDS %', 'TDS'], ['Credit Note'],
        ['Received Date'], ['Received Amount'], ['Remarks'],
    ];

    /** The money columns totalled above the table (as on the sheet's second row). */
    public const SUMS = ['base', 'igst', 'cgst', 'sgst', 'total', 'tds', 'credit_note', 'receivable', 'received', 'pending'];

    public function index(Request $request): View
    {
        $rows = $this->rows($request);

        return view('finance.status', [
            'rows' => $rows,
            'sums' => collect(self::SUMS)->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all(),
            'companies' => Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']),
            'filters' => $request->only(['company', 'status', 'month', 'q']),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        $rows = $this->rows($request);
        $sum = fn ($k) => round($rows->sum($k), 2);
        $lines = $rows->map(fn ($r) => [
            $r['no'], $r['company'], $r['cp'], $r['invoice_no'], $r['date'], $r['status'], $r['month'], $r['gst_no'], $r['base'], $r['gst_rate'],
            $r['igst'], $r['cgst'], $r['sgst'], $r['total'], $r['tds_rate'], $r['tds'], $r['credit_note'], $r['receivable'], $r['received_on'], $r['received'], $r['pending'], $r['details'], $r['remarks'],
        ])->push(['', 'Total', '', '', '', '', '', '', $sum('base'), '', $sum('igst'), $sum('cgst'), $sum('sgst'), $sum('total'), '', $sum('tds'), $sum('credit_note'), $sum('receivable'), '', $sum('received'), $sum('pending'), '', '']);

        if ($rows->isEmpty()) {
            // Not just headings: say why there is nothing.
            $lines->prepend(['', __('No invoices for the company, month or status chosen. Choose All companies (and no month or status) for every invoice.')]);
        }

        return TableExport::download('xlsx', 'status-invoice', self::HEADINGS, $lines->all());
    }

    public function update(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(FinanceInvoice::STATUSES)],
            'tds_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'credit_note' => ['nullable', 'numeric', 'min:0'],
            'received_on' => ['nullable', 'date'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);
        $invoice->update(self::withStatus($invoice, $data) + ['updated_by' => $request->user()->id]);

        return back()->with('status', __('Invoice :no: :status.', ['no' => $invoice->invoice_no, 'status' => $invoice->status]));
    }

    /** The tracker sheet (BILL TRACKER 26-27): each row's status, TDS, credit note and receipt, matched by Invoice No. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240']],
            ['file.required' => __('Choose a file to upload.'), 'file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);
        $file = $request->file('file');
        $rows = SheetImport::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', self::IMPORT);
        $invoices = FinanceInvoice::all()->keyBy(fn ($i) => mb_strtolower(trim((string) $i->invoice_no)));

        $errors = [];
        $changes = [];
        $missing = [];
        foreach ($rows as $row => $r) {
            if (blank($r['Invoice No'])) {
                continue;
            }
            $invoice = $invoices->get(mb_strtolower(trim($r['Invoice No'])));
            if (! $invoice) {
                $missing[] = trim($r['Invoice No']);

                continue;
            }
            $data = [];
            if (filled($r['Invoice Status'])) {
                $status = collect(FinanceInvoice::STATUSES)->first(fn ($s) => mb_strtolower($s) === mb_strtolower(trim($r['Invoice Status'])));
                if ($status) {
                    $data['status'] = $status;
                } else {
                    $errors[] = __('Row :row: status ":status" is not one of :list.', ['row' => $row, 'status' => $r['Invoice Status'], 'list' => implode(', ', FinanceInvoice::STATUSES)]);
                }
            }
            foreach (['TDS (%)' => 'tds_rate', 'Credit Note' => 'credit_note', 'Received Amount' => 'received_amount'] as $column => $key) {
                if (filled($r[$column])) {
                    $n = MasterInvoice::number(rtrim($r[$column], '%'));
                    if ($n === null || $n < 0) {
                        $errors[] = __('Row :row: :column ":value" is not an amount.', ['row' => $row, 'column' => $column, 'value' => $r[$column]]);
                    } else {
                        $data[$key] = $n;
                    }
                }
            }
            if (filled($r['Received Date'])) {
                $date = FinanceInvoiceImportController::date($r['Received Date']);
                if ($date) {
                    $data['received_on'] = $date->toDateString();
                } else {
                    $errors[] = __('Row :row: received date ":date" is not a date. Write it as 19-11-2026.', ['row' => $row, 'date' => $r['Received Date']]);
                }
            }
            if (filled($r['Remarks'])) {
                $data['remarks'] = mb_substr(trim($r['Remarks']), 0, 500);
            }
            $changes[$invoice->id] = [$invoice, $data];
        }
        if ($errors) {
            return back()->with('import_errors', $errors);
        }
        if ($changes === []) {
            return back()->withErrors(['file' => __('No row of the file has an Invoice No made at Finance › Invoice.')]);
        }
        foreach ($changes as [$invoice, $data]) {
            $invoice->update(self::withStatus($invoice, $data) + ['updated_by' => $request->user()->id]);
        }
        Activity::record('imported', description: 'Status Invoice: '.count($changes).' invoices from '.$file->getClientOriginalName());

        $skipped = $missing ? ' '.__(':n rows skipped, not made at Finance › Invoice: :list', ['n' => count($missing), 'list' => implode(', ', array_slice($missing, 0, 10)).(count($missing) > 10 ? '…' : '')]) : '';

        return back()->with('status', __(':n invoices updated.', ['n' => count($changes)]).$skipped);
    }

    /** A pending invoice with money received is marked received (or partly, when less than the receivable came). */
    private static function withStatus(FinanceInvoice $invoice, array $data): array
    {
        $status = $data['status'] ?? $invoice->status;
        $received = (float) ($data['received_amount'] ?? $invoice->received_amount);
        if ($status === 'Pending' && $received > 0) {
            $copy = (clone $invoice)->forceFill($data);
            $data['status'] = $received >= self::row($copy)['receivable'] - 1 ? 'Received' : 'Partly received';
        }

        return $data;
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(Request $request): Collection
    {
        $company = $request->filled('company') ? Company::where('uuid', $request->query('company'))->first() : null;
        $q = trim((string) $request->query('q'));
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : null;

        return FinanceInvoice::with('company')
            ->when($company, fn ($query) => $query->where('company_id', $company->id))
            ->when($request->query('company') === 'none', fn ($query) => $query->whereNull('company_id'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
            ->when($month, fn ($query) => $query->whereYear('invoice_date', (int) substr($month, 0, 4))->whereMonth('invoice_date', (int) substr($month, 5, 2)))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('invoice_no', 'like', "%{$q}%")->orWhere('customer', 'like', "%{$q}%")))
            ->orderBy('invoice_date')->orderBy('invoice_no')->get()
            ->values()->map(fn (FinanceInvoice $i, int $n) => ['no' => $n + 1] + self::row($i));
    }

    /** One invoice as a tracker row: the amounts from the invoice, the payment as typed. */
    public static function row(FinanceInvoice $i): array
    {
        $v = MasterInvoice::normalize($i->values ?? []);
        $t = MasterInvoice::totals($i->values ?? []);
        $cancelled = $i->status === 'Cancelled';
        $base = $cancelled ? 0.0 : $t['total'];
        $tax = fn (string $mode, int $part) => $cancelled || $v['tax_mode'] !== $mode ? 0.0 : (float) ($t['taxes'][$part][1] ?? 0);
        $total = $cancelled ? 0.0 : $t['grand_total'];
        $tds = round($base * (float) $i->tds_rate / 100, 2);
        $credit = (float) $i->credit_note;
        $receivable = round($total - $tds - $credit, 2);
        $received = (float) $i->received_amount;
        $first = collect($v['items'])->merge($v['other_items'])->first(fn ($l) => filled($l['description']));

        return [
            'id' => $i->id, 'invoice' => $i,
            'company' => $i->company?->establishment_name ?? $i->customer, 'cp' => $i->company?->contract,
            'invoice_no' => $i->invoice_no, 'date' => $i->invoice_date?->format('d-m-Y'), 'status' => $i->status,
            'month' => $i->invoice_date?->format('M-y'), 'gst_no' => $v['bill_gst'],
            'base' => $base, 'gst_rate' => in_array($v['tax_mode'], ['igst', 'cgst_sgst'], true) ? (float) $v['tax_rate'] : 0.0,
            'igst' => $tax('igst', 0), 'cgst' => $tax('cgst_sgst', 0), 'sgst' => $tax('cgst_sgst', 1), 'total' => $total,
            'tds_rate' => (float) $i->tds_rate, 'tds' => $tds, 'credit_note' => $credit, 'receivable' => $receivable,
            'received_on' => $i->received_on?->format('d-m-Y'), 'received' => $received,
            'pending' => $cancelled ? 0.0 : round($receivable - $received, 2),
            'details' => $first ? trim($first['description'].($first['detail'] ? ' ('.$first['detail'].')' : '')) : '',
            'remarks' => $i->remarks,
        ];
    }
}
