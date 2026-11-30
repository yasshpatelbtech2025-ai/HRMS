<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\Invoice;
use App\Services\Finance\MasterInvoice;
use App\Support\RecentlyDeleted;
use App\Support\TempFile;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Finance › Invoice: one invoice for every company (App\Services\Finance\MasterInvoice). Pick the
 * company (its last invoice, or its record, fills the customer; a month with a salary sheet fills
 * the charges), choose each line's description from the standard list, add the tax, save; then
 * print it (on the letterhead or not) or download it as an Excel sheet.
 */
class FinanceInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $companies = Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        $company = $companies->firstWhere('uuid', $request->query('company'));

        $invoices = FinanceInvoice::with('company')
            ->when($company, fn ($query) => $query->where('company_id', $company->id))
            // Invoices not yet linked to a company (a customer without one, or an import that could not tell).
            ->when($request->query('company') === 'none', fn ($query) => $query->whereNull('company_id'))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('invoice_no', 'like', "%{$q}%")->orWhere('customer', 'like', "%{$q}%")))
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('finance.index', ['invoices' => $invoices, 'companies' => $companies, 'company' => $company, 'q' => $q]);
    }

    public function create(Request $request): View
    {
        $company = $request->filled('company') ? Company::where('uuid', $request->query('company'))->first() : null;
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false);
        $start = MasterInvoice::defaults($company, $month);

        return view('finance.form', [
            'invoice' => null,
            'values' => $start['values'],
            'invoiceNo' => $this->nextNumber(now()->toDateString()),
            'invoiceDate' => now()->toDateString(),
            // Made from a month's salary: that month.
            'forMonth' => $month?->format('Y-m'),
            'company' => $company,
            'month' => $month,
            'from' => $start['from'],
            'payroll' => $start['payroll'],
            'firmDetails' => MasterInvoice::firmDetails(),
            'companies' => Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $invoice = FinanceInvoice::create($this->validated($request) + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return redirect()->route('finance.show', $invoice)->with('status', __('Invoice :no saved.', ['no' => $invoice->invoice_no]));
    }

    public function show(FinanceInvoice $invoice): View
    {
        return view('finance.show', ['invoice' => $invoice, 'v' => MasterInvoice::normalize($invoice->values), 't' => MasterInvoice::totals($invoice->values)]);
    }

    /** The invoice on its own A4 page to print: on the Srympex letterhead, or without it. */
    public function print(Request $request, FinanceInvoice $invoice): View
    {
        return view('finance.print', [
            'invoice' => $invoice, 'v' => MasterInvoice::normalize($invoice->values), 't' => MasterInvoice::totals($invoice->values),
            'letterhead' => $request->query('paper') !== 'plain',
            // The firm's stamp and signature (as on the letters; not for the demo login), shown on the letterhead.
            'stamp' => \App\Support\Letters::images(\App\Models\Firm::current())['stamp'],
        ]);
    }

    public function edit(FinanceInvoice $invoice): View
    {
        return view('finance.form', [
            'invoice' => $invoice,
            'values' => MasterInvoice::normalize($invoice->values),
            'invoiceNo' => $invoice->invoice_no,
            'invoiceDate' => $invoice->invoice_date?->toDateString(),
            'forMonth' => $invoice->for_month?->format('Y-m'),
            'company' => $invoice->company,
            'month' => null, 'from' => null, 'payroll' => null, 'firmDetails' => MasterInvoice::firmDetails(),
            'companies' => Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']),
        ]);
    }

    public function update(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        $invoice->update($this->validated($request, $invoice) + ['updated_by' => $request->user()->id]);

        return redirect()->route('finance.show', $invoice)->with('status', __('Invoice :no updated.', ['no' => $invoice->invoice_no]));
    }

    public function download(FinanceInvoice $invoice): BinaryFileResponse
    {
        $path = TempFile::path('invoice', '.xlsx');
        MasterInvoice::xlsx($invoice, $path);
        $name = Str::slug(str_replace('/', '-', (string) $invoice->invoice_no).' '.$invoice->customer) ?: 'invoice';

        return response()->download($path, $name.'.xlsx')->deleteFileAfterSend();
    }

    public function destroy(FinanceInvoice $invoice): RedirectResponse
    {
        $invoice->delete();

        return redirect()->route('finance.index')->with('status', __('Invoice :no deleted.', ['no' => $invoice->invoice_no]))
            ->with('undo', RecentlyDeleted::restoreUrl($invoice));
    }

    private function validated(Request $request, ?FinanceInvoice $invoice = null): array
    {
        $line = ['nullable', 'string', 'max:500'];
        $data = $request->validate([
            'company' => ['nullable', 'uuid', Rule::exists('companies', 'uuid')->whereNull('deleted_at')],
            'invoice_no' => ['required', 'string', 'max:50', Rule::unique('finance_invoices', 'invoice_no')->whereNull('deleted_at')->ignore($invoice?->id)],
            'invoice_date' => ['required', 'date'],
            'for_month' => ['nullable', 'date_format:Y-m'],
            'v' => ['required', 'array'],
            'v.bill_name' => ['required', 'string', 'max:255'],
            'v.bill_address' => ['nullable', 'string', 'max:1000'],
            'v.bill_gst' => ['nullable', 'string', 'max:20'],
            'v.bill_state' => ['nullable', 'string', 'max:100'],
            'v.ship_to' => ['nullable', 'string', 'max:1000'],
            'v.po_no' => ['nullable', 'string', 'max:100'],
            'v.items' => ['array', 'max:200'], 'v.items.*' => ['array'], 'v.items.*.*' => $line,
            'v.other_items' => ['array', 'max:200'], 'v.other_items.*' => ['array'], 'v.other_items.*.*' => $line,
            'v.service_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'v.tax_mode' => ['required', Rule::in(array_keys(MasterInvoice::TAX_MODES))],
            'v.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['invoice_no' => 'invoice number', 'v.bill_name' => 'customer name', 'v.tax_rate' => 'tax rate', 'v.service_rate' => 'service charge']);

        // Srympex's SAC, HSN, LUT, MSME and service category as set at Firm details now.
        $values = MasterInvoice::normalize(['issuer' => MasterInvoice::firmDetails()] + $data['v']);
        $errors = [];
        foreach (['items' => 'Charges', 'other_items' => 'Other charges'] as $list => $title) {
            foreach ($values[$list] as $i => $l) {
                foreach (['qty' => 'Qty', 'rate' => 'Rate', 'amount' => 'Amount'] as $key => $label) {
                    if ($l[$key] !== '' && MasterInvoice::number($l[$key]) === null) {
                        $errors["v.{$list}.{$i}.{$key}"] = __(':title, line :n: :label must be a number.', ['title' => __($title), 'n' => $i + 1, 'label' => __($label)]);
                    }
                }
                if ($l['description'] === '') {
                    $errors["v.{$list}.{$i}.description"] = __(':title, line :n: choose or type a description.', ['title' => __($title), 'n' => $i + 1]);
                }
            }
        }
        if (! $values['items'] && ! $values['other_items']) {
            $errors['v.items'] = __('Add at least one charge.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'company_id' => filled($data['company'] ?? null) ? Company::where('uuid', $data['company'])->value('id') : null,
            'invoice_no' => trim($data['invoice_no']),
            'invoice_date' => $data['invoice_date'],
            'for_month' => filled($data['for_month'] ?? null) ? $data['for_month'].'-01' : null,
            'customer' => Str::limit($values['bill_name'], 250, ''),
            'total' => MasterInvoice::totals($values)['grand_total'],
            'values' => $values,
        ];
    }

    /** The next number after every invoice made so far (here, at the old Invoice section, and config invoice.issued_numbers). */
    private function nextNumber(string $date): string
    {
        return MasterInvoice::nextNumber($date, FinanceInvoice::withTrashed()->pluck('invoice_no')->merge(Invoice::withTrashed()->pluck('invoice_no'))->merge(config('invoice.issued_numbers', [])));
    }
}
