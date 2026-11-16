<?php

namespace App\Http\Controllers;

use App\Models\FinanceInvoice;
use App\Models\Invoice;
use App\Services\Finance\InvoiceFormats;
use App\Support\TempFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Finance › Invoice: invoices on the clients' own Excel formats (config/finance_invoices.php).
 * Pick a format, fill in its form (the header and the rows, laid out like the sheet), save,
 * see it as it will print, and download it as that client's sheet.
 */
class FinanceInvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $formats = collect(InvoiceFormats::all())->keys()->mapWithKeys(fn ($key) => [$key => InvoiceFormats::find($key)]);
        $format = $formats->has((string) $request->query('format')) ? $request->query('format') : null;
        $q = trim((string) $request->query('q'));

        $invoices = FinanceInvoice::query()
            ->when($format, fn ($query) => $query->where('format', $format))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('invoice_no', 'like', "%{$q}%")->orWhere('customer', 'like', "%{$q}%")))
            ->orderByDesc('invoice_date')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('finance.index', ['formats' => $formats, 'invoices' => $invoices, 'format' => $format, 'q' => $q]);
    }

    public function create(string $format): View
    {
        $spec = InvoiceFormats::find($format) ?? abort(404);
        // Start from the last invoice on this format (same client, same people), else the template.
        $last = FinanceInvoice::where('format', $format)->orderByDesc('invoice_date')->orderByDesc('id')->first();
        $values = $last?->values ?? InvoiceFormats::defaults($spec);
        if ($spec['date']) {
            $values['fields'][$spec['date']] = now()->toDateString();
        }
        if ($spec['no']) {
            $values['fields'][$spec['no']] = $this->nextNumber(now()->toDateString());
        }

        return view('finance.form', ['spec' => $spec, 'values' => $values, 'invoice' => null, 'from' => $last]);
    }

    public function store(Request $request, string $format): RedirectResponse
    {
        $spec = InvoiceFormats::find($format) ?? abort(404);
        $values = $this->validated($request, $spec);
        $invoice = FinanceInvoice::create($this->columns($spec, $values) + [
            'format' => $format, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
        ]);

        return redirect()->route('finance.show', $invoice)->with('status', __('Invoice :no saved.', ['no' => $invoice->invoice_no ?? $spec['name']]));
    }

    public function show(FinanceInvoice $invoice): View
    {
        $spec = $invoice->formatSpec() ?? abort(404);
        $sheet = InvoiceFormats::build($spec, $invoice->values);
        $dates = $spec['date'] ? [InvoiceFormats::cellAfter($spec, $invoice->values, $spec['date'])] : [];

        return view('finance.show', ['invoice' => $invoice, 'spec' => $spec, 'preview' => $sheet->html($dates)]);
    }

    public function edit(FinanceInvoice $invoice): View
    {
        $spec = $invoice->formatSpec() ?? abort(404);

        return view('finance.form', ['spec' => $spec, 'values' => $invoice->values, 'invoice' => $invoice, 'from' => null]);
    }

    public function update(Request $request, FinanceInvoice $invoice): RedirectResponse
    {
        $spec = $invoice->formatSpec() ?? abort(404);
        $values = $this->validated($request, $spec, $invoice);
        $invoice->update($this->columns($spec, $values) + ['updated_by' => $request->user()->id]);

        return redirect()->route('finance.show', $invoice)->with('status', __('Invoice :no updated.', ['no' => $invoice->invoice_no ?? $spec['name']]));
    }

    public function download(FinanceInvoice $invoice): BinaryFileResponse
    {
        $spec = $invoice->formatSpec() ?? abort(404);
        $path = TempFile::path('invoice', '.xlsx');
        InvoiceFormats::build($spec, $invoice->values)->save($path);
        $name = Str::slug(($invoice->invoice_no ? str_replace('/', '-', $invoice->invoice_no).' ' : '').($invoice->customer ?: $spec['name'])) ?: 'invoice';

        return response()->download($path, $name.'.xlsx')->deleteFileAfterSend();
    }

    public function destroy(FinanceInvoice $invoice): RedirectResponse
    {
        $invoice->delete();

        return redirect()->route('finance.index')->with('status', __('Invoice :no deleted.', ['no' => $invoice->invoice_no ?? $invoice->formatName()]));
    }

    /** The values of the form, keeping only this format's cells and columns. */
    private function validated(Request $request, array $spec, ?FinanceInvoice $invoice = null): array
    {
        $request->validate([
            'fields' => ['array'], 'fields.*' => ['nullable', 'string', 'max:2000'],
            'blocks' => ['array'], 'blocks.*' => ['array', 'max:200'], 'blocks.*.*' => ['array'], 'blocks.*.*.*' => ['nullable', 'string', 'max:1000'],
        ]);

        $errors = [];
        $fields = [];
        $cells = array_keys($spec['fields']);
        foreach (array_filter([$spec['no'], $spec['date']]) as $cell) {
            $cells[] = $cell;
        }
        foreach ($cells as $cell) {
            $fields[$cell] = trim((string) $request->input("fields.$cell", ''));
            $type = $cell === $spec['date'] ? 'date' : ($spec['fields'][$cell]['type'] ?? 'text');
            $label = $cell === $spec['no'] ? __('Invoice number') : ($cell === $spec['date'] ? __('Invoice date') : $spec['fields'][$cell]['label']);
            if ($error = $this->check($type, $fields[$cell], $label)) {
                $errors["fields.$cell"] = $error;
            }
        }
        if ($spec['no']) {
            $no = $fields[$spec['no']];
            if ($no === '') {
                $errors["fields.{$spec['no']}"] = __('Enter the invoice number.');
            } elseif (FinanceInvoice::where('invoice_no', $no)->when($invoice, fn ($q) => $q->whereKeyNot($invoice->id))->exists()) {
                $errors["fields.{$spec['no']}"] = __('Invoice :no is already used.', ['no' => $no]);
            }
        }
        if ($spec['date'] && $fields[$spec['date']] === '') {
            $errors["fields.{$spec['date']}"] = __('Enter the invoice date.');
        }

        $blocks = [];
        foreach ($spec['blocks'] as $i => $block) {
            $rows = [];
            foreach (array_values((array) $request->input("blocks.$i", [])) as $item) {
                $row = [];
                foreach ($block['columns'] as $col => $column) {
                    if ($column['type'] !== 'formula') {
                        $row[$col] = trim((string) ($item[$col] ?? ''));
                    }
                }
                foreach ($block['params'] as $param => $label) {
                    $row[$param] = trim((string) ($item[$param] ?? ''));
                }
                // A row with nothing in it is left out.
                if (collect($row)->every(fn ($v) => $v === '')) {
                    continue;
                }
                if ($block['kinds']) {
                    $row['kind'] = array_key_exists($item['kind'] ?? '', $block['kinds']) ? $item['kind'] : array_key_first($block['kinds']);
                }
                $n = count($rows);
                foreach ($block['columns'] as $col => $column) {
                    if ($column['type'] !== 'formula' && ($error = $this->check($column['type'], $row[$col], $column['label'], $n + 1))) {
                        $errors["blocks.$i.$n.$col"] = $error;
                    }
                }
                foreach ($block['params'] as $param => $label) {
                    if ($error = $this->check('number', $row[$param], $label, $n + 1)) {
                        $errors["blocks.$i.$n.$param"] = $error;
                    }
                }
                $rows[] = $row;
            }
            $blocks[] = $rows;
        }
        if ($spec['blocks'] && collect($blocks)->every(fn ($rows) => $rows === [])) {
            $errors['blocks'] = __('Add at least one row.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['fields' => $fields, 'blocks' => $blocks];
    }

    private function check(string $type, string $value, string $label, ?int $row = null): ?string
    {
        if ($value === '') {
            return null;
        }
        $where = $row ? __(':label (row :row)', ['label' => $label, 'row' => $row]) : $label;

        return match ($type) {
            'number' => InvoiceFormats::toNumber($value) === null ? __(':field must be a number.', ['field' => $where]) : null,
            'date' => preg_match('#^\d{4}-\d{2}-\d{2}$#', $value) && strtotime($value) ? null : __(':field must be a date.', ['field' => $where]),
            'month' => preg_match('#^\d{4}-(0[1-9]|1[0-2])$#', $value) ? null : __(':field must be a month.', ['field' => $where]),
            default => null,
        };
    }

    /** The list columns, the grand total worked out from the filled sheet. */
    private function columns(array $spec, array $values): array
    {
        return [
            'invoice_no' => $spec['no'] ? $values['fields'][$spec['no']] : null,
            'invoice_date' => $spec['date'] ? $values['fields'][$spec['date']] : null,
            'customer' => Str::limit(trim((string) ($values['fields'][$spec['customer']] ?? '')), 250, '') ?: null,
            'total' => InvoiceFormats::total($spec, $values),
            'values' => $values,
        ];
    }

    /** The next number after every invoice made so far (here, at Invoice, and on the templates). */
    private function nextNumber(string $date): string
    {
        return InvoiceFormats::nextNumber($date, FinanceInvoice::withTrashed()->pluck('invoice_no')
            ->merge(Invoice::withTrashed()->pluck('invoice_no'))
            ->merge(InvoiceFormats::templateNumbers()));
    }
}
