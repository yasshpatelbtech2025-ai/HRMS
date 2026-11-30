<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\FinanceAnnexure;
use App\Models\FinanceInvoice;
use App\Services\Finance\Annexure;
use App\Services\Finance\MasterInvoice;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance › Annexure: every annexure in one place. Pick the company, month and type; a manpower annexure can
 * take its employees, present days and CTC from the month's salary, then be edited; add extra lines (arrears)
 * and the service charge; tie it to the invoice it goes with. Print it (letterhead or not) or download Excel.
 */
class FinanceAnnexureController extends Controller
{
    public function index(Request $request): View
    {
        $companies = Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        $company = $companies->firstWhere('uuid', $request->query('company'));
        $annexures = FinanceAnnexure::with(['company', 'invoice'])
            ->when($company, fn ($q) => $q->where('company_id', $company->id))
            ->when(! $company, fn ($q) => $q->where(fn ($w) => $w->whereNull('company_id')->orWhereIn('company_id', $companies->pluck('id'))))
            ->orderByDesc('month')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.annexures.index', ['annexures' => $annexures, 'companies' => $companies, 'company' => $company]);
    }

    public function create(Request $request): View
    {
        $company = $request->filled('company') ? Company::where('uuid', $request->query('company'))->first() : null;
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false);
        $type = array_key_exists((string) $request->query('type'), Annexure::TYPES) ? $request->query('type') : 'manpower';
        // A company picked without a month: its latest generated salary (else last month), so the annexure fills in at once.
        if ($company && ! $month) {
            $month = Annexure::latestSalaryMonth($company) ?? CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
        }
        $rows = $company && $month && $type === 'manpower' ? Annexure::fromSalary($company, $month) : null;

        return $this->form(null, $company, $month, $type, ['rows' => $rows ?? [], 'extras' => [], 'service_rate' => 0], $company?->establishment_name, $rows);
    }

    /**
     * An annexure from an Excel file (the WWSS Manpower or Guest House format, or this page's download): the form
     * filled in from it, to check and save. The company is the one picked, else the one the file's site names.
     */
    public function upload(Request $request): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'company' => ['nullable', 'uuid'],
            'month' => ['nullable', 'date_format:Y-m'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $file = $request->file('file');
        $read = Annexure::fromSheet($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx');
        if (! $read || ! $read['values']['rows']) {
            return back()->with('error', __('No annexure table was found in the file: it needs a heading row with Employee Name (or Description) and the lines under it.'));
        }

        $companies = Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        $company = $companies->firstWhere('uuid', $request->input('company'));
        if (! $company && $read['site']) {
            $site = mb_strtolower($read['site']);
            // The company named exactly, else the only one whose name contains the site or is contained in it.
            $near = $companies->filter(fn (Company $c) => str_contains($site, mb_strtolower($c->establishment_name)) || str_contains(mb_strtolower($c->establishment_name), $site));
            $company = $companies->first(fn (Company $c) => mb_strtolower($c->establishment_name) === $site) ?? ($near->count() === 1 ? $near->first() : null);
        }
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->input('month')), null, false);

        return $this->form(null, $company, $month, $read['type'], Annexure::normalize($read['values'], $read['type']), $read['site'] ?? $company?->establishment_name, null,
            $read['title'], $file->getClientOriginalName());
    }

    public function store(Request $request): RedirectResponse
    {
        $annexure = FinanceAnnexure::create($this->validated($request) + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);

        return redirect()->route('finance.annexures.show', $annexure)->with('status', __('Annexure saved.'));
    }

    public function show(FinanceAnnexure $annexure): View
    {
        $this->authorizeCompany($annexure);

        return view('finance.annexures.show', $this->data($annexure));
    }

    public function print(Request $request, FinanceAnnexure $annexure): View
    {
        $this->authorizeCompany($annexure);

        return view('finance.annexures.print', $this->data($annexure) + ['letterhead' => $request->query('paper') !== 'plain']);
    }

    public function edit(FinanceAnnexure $annexure): View
    {
        $this->authorizeCompany($annexure);

        return $this->form($annexure, $annexure->company, $annexure->month ? CarbonImmutable::instance($annexure->month) : null, $annexure->type,
            Annexure::normalize($annexure->values, $annexure->type), $annexure->site, null);
    }

    public function update(Request $request, FinanceAnnexure $annexure): RedirectResponse
    {
        $this->authorizeCompany($annexure);
        $annexure->update($this->validated($request) + ['updated_by' => $request->user()->id]);

        return redirect()->route('finance.annexures.show', $annexure)->with('status', __('Annexure updated.'));
    }

    public function download(FinanceAnnexure $annexure): StreamedResponse
    {
        $this->authorizeCompany($annexure);
        ['v' => $v, 't' => $t] = $this->data($annexure);
        $money = fn ($n) => round((float) $n, 2);
        $manpower = $annexure->type === 'manpower';
        $rows = [];
        foreach ($v['rows'] as $i => $r) {
            $rows[] = $manpower ? [$i + 1, $r['name'], MasterInvoice::number($r['days']), MasterInvoice::number($r['ctc']), $r['remarks']] : [$i + 1, $r['description'], MasterInvoice::number($r['amount'])];
        }
        foreach ($v['extras'] as $e) {
            $rows[] = ['', $e['description'], '', MasterInvoice::number($e['amount']), ''];
        }
        for ($i = count($v['extras']); $manpower && $i < Annexure::FREE_ROWS; $i++) {
            $rows[] = ['', '', '', '', ''];
        }
        $label = fn (string $text, $amount, $days = '') => $manpower ? ['', $text, $days, $amount, ''] : ['', $text, $amount];
        $rows[] = $label('Total', $money($t['total']), $manpower ? $t['days'] : '');
        if (($v['service_amount'] ?? '') !== '' || $v['service_rate'] > 0) {
            $rows[] = $label(($v['service_amount'] ?? '') !== '' ? 'Service Charge' : 'Service Charge @'.MasterInvoice::percent($v['service_rate']), $money($t['service']));
            $rows[] = $label($manpower ? 'Total' : 'Total Amounts', $money($t['grand']));
        }
        $name = Str::slug($annexure->title.' '.($annexure->site ?? '').' '.$annexure->month?->format('M Y')) ?: 'annexure';

        return TableExport::download('xlsx', $name, $manpower ? ['Sr No', 'Employee Name', 'Present Days', 'CTC', 'Remarks'] : ['Sr No', 'Description', 'Amount'], $rows);
    }

    public function destroy(FinanceAnnexure $annexure): RedirectResponse
    {
        $this->authorizeCompany($annexure);
        $annexure->delete();

        return redirect()->route('finance.annexures')->with('status', __('Annexure deleted.'));
    }

    private function form(?FinanceAnnexure $annexure, ?Company $company, ?CarbonImmutable $month, string $type, array $values, ?string $site, ?array $fromSalary, ?string $title = null, ?string $uploaded = null): View
    {
        return view('finance.annexures.form', [
            'annexure' => $annexure, 'company' => $company, 'month' => $month, 'type' => $type, 'values' => $values, 'site' => $site,
            'fromSalary' => $fromSalary, 'title' => $annexure?->title ?? $title ?? 'Annexure - 1', 'uploaded' => $uploaded,
            'companies' => Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']),
            'invoices' => FinanceInvoice::when($company, fn ($q) => $q->where('company_id', $company->id))->orderByDesc('invoice_date')->orderByDesc('id')->limit(100)->get(['id', 'invoice_no', 'customer', 'invoice_date']),
            'invoiceId' => $annexure?->finance_invoice_id,
        ]);
    }

    private function data(FinanceAnnexure $annexure): array
    {
        $annexure->loadMissing(['company', 'invoice', 'editor']);

        return ['annexure' => $annexure, 'v' => Annexure::normalize($annexure->values, $annexure->type), 't' => Annexure::totals($annexure->values, $annexure->type)];
    }

    private function validated(Request $request): array
    {
        $cell = ['nullable', 'string', 'max:500'];
        $data = $request->validate([
            'company' => ['nullable', 'uuid', Rule::exists('companies', 'uuid')->whereNull('deleted_at')],
            'type' => ['required', Rule::in(array_keys(Annexure::TYPES))],
            'month' => ['nullable', 'date_format:Y-m'],
            'title' => ['required', 'string', 'max:100'],
            'site' => ['nullable', 'string', 'max:255'],
            'finance_invoice_id' => ['nullable', 'integer', Rule::exists('finance_invoices', 'id')->whereNull('deleted_at')],
            'v' => ['required', 'array'],
            'v.rows' => ['array', 'max:500'], 'v.rows.*' => ['array'], 'v.rows.*.*' => $cell,
            'v.extras' => ['array', 'max:50'], 'v.extras.*' => ['array'], 'v.extras.*.*' => $cell,
            'v.service_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'v.service_amount' => ['nullable', 'string', 'max:30', fn ($attribute, $value, $fail) => filled($value) && MasterInvoice::number($value) === null ? $fail(__('The service charge must be an amount.')) : null],
        ], [], ['v.service_rate' => 'service charge', 'v.service_amount' => 'service charge']);

        $values = Annexure::normalize($data['v'], $data['type']);
        $errors = [];
        foreach ($values['rows'] as $i => $r) {
            foreach ($data['type'] === 'manpower' ? ['days' => 'Present days', 'ctc' => 'CTC'] : ['amount' => 'Amount'] as $key => $label) {
                if ($r[$key] !== '' && MasterInvoice::number($r[$key]) === null) {
                    $errors["v.rows.{$i}.{$key}"] = __('Line :n: :label must be a number.', ['n' => $i + 1, 'label' => __($label)]);
                }
            }
            if (($data['type'] === 'manpower' ? $r['name'] : $r['description']) === '') {
                $errors["v.rows.{$i}"] = __('Line :n: fill in the :what.', ['n' => $i + 1, 'what' => $data['type'] === 'manpower' ? __('employee name') : __('description')]);
            }
        }
        foreach ($values['extras'] as $i => $e) {
            if ($e['amount'] !== '' && MasterInvoice::number($e['amount']) === null) {
                $errors["v.extras.{$i}.amount"] = __('Extra line :n: the amount must be a number.', ['n' => $i + 1]);
            }
        }
        if (! $values['rows']) {
            $errors['v.rows'] = __('Add at least one line.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $company = filled($data['company'] ?? null) ? Company::where('uuid', $data['company'])->first() : null;

        return [
            'company_id' => $company?->id,
            'finance_invoice_id' => $data['finance_invoice_id'] ?? null,
            'month' => filled($data['month'] ?? null) ? $data['month'].'-01' : null,
            'title' => trim($data['title']),
            'type' => $data['type'],
            'site' => trim((string) ($data['site'] ?? '')) ?: $company?->establishment_name,
            'values' => $values,
            'total' => Annexure::totals($values, $data['type'])['grand'],
        ];
    }

    /** Users only open annexures of their companies (the company list is already theirs). */
    private function authorizeCompany(FinanceAnnexure $annexure): void
    {
        abort_unless($annexure->company_id === null || \App\Support\CompanyAccess::allows($annexure->company_id), 404);
    }
}
