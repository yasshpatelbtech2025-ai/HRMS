<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use App\Rules\AccessibleEmployee;
use App\Models\Company;
use App\Models\ComplianceFormValue;
use App\Models\ComplianceRegisterEntry;
use App\Models\Employee;
use App\Models\MedicalExamination;
use App\Jobs\SendComplianceForms;
use App\Services\Compliance\ComplianceForms;
use App\Services\Compliance\FormPdf;
use App\Support\TableExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Compliance › Forms: the acts and their statutory forms for a company, and
 * each form's page with print and PDF.
 */
class ComplianceController extends Controller
{
    public function __construct(private ComplianceForms $forms) {}

    /**
     * Print Forms: pick a company and tick forms from every act; the page fetches each form's PDF and
     * prints them, downloads them one file per form (zip) or merges them into one PDF, in the browser.
     */
    public function bundle(Request $request): View
    {
        $companies = Company::with('parent')->orderBy('establishment_name')->get();
        $company = $companies->firstWhere('uuid', $request->query('company')) ?? $companies->first();
        $acts = collect(config('compliance.acts'))
            ->map(fn ($act) => ['forms' => collect($act['forms'] ?? [])
                ->filter(fn ($f) => (isset($f['view']) && ! ($f['no_pdf'] ?? false)) || isset($f['document']))->all()] + $act)
            ->filter(fn ($act) => $act['forms']);

        return view('compliance.print', [
            'companies' => $companies,
            'company' => $company,
            'acts' => $acts,
            'employees' => $company ? Employee::where('company_id', $company->id)->orderBy('employee_code')->get() : collect(),
            'month' => $this->forms->month($request),
            'year' => $this->forms->year($request),
        ]);
    }

    public function index(Request $request): View
    {
        $companies = Company::with('parent')->orderBy('establishment_name')->get();
        $acts = config('compliance.acts');

        return view('compliance.index', [
            'companies' => $companies,
            'company' => $companies->firstWhere('uuid', $request->query('company')) ?? $companies->first(),
            'acts' => $acts,
            'act' => array_key_exists((string) $request->query('act'), $acts) ? $request->query('act') : array_key_first($acts),
        ]);
    }

    public function show(Request $request, Company $company, string $form): View|Response
    {
        [$act, $definition] = $this->definition($form);
        // A fixed document (an Act or its abstract): the PDF itself, to read, print or download.
        if (isset($definition['document'])) {
            return response()->file(resource_path('compliance-documents/'.basename($definition['document'])), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => ($request->query('output') === 'download' ? 'attachment' : 'inline').'; filename="'.basename($definition['document']).'"',
            ]);
        }
        $view = $definition['view'] ?? abort(404);
        $noPdf = $definition['no_pdf'] ?? false;
        abort_if($noPdf && $request->query('output') === 'pdf', 404);
        $data = ['form' => $form, 'act' => $act, 'title' => $definition['title'], 'view' => $view, 'noPdf' => $noPdf, 'layout' => $definition] + $this->forms->build($view, $company, $request);

        return match ($request->query('output')) {
            'print' => response()->view('compliance.forms.document', $data + ['printing' => true, 'autoPrint' => true, 'landscape' => $this->landscape($view, $data)]),
            'pdf' => $this->pdf($data, $view),
            'csv', 'xlsx' => isset($data['export'])
                ? TableExport::download($request->query('output'), Str::slug($definition['title']).'-'.$data['month']->format('Y-m'), $data['export']['headings'], $data['export']['rows'], $definition['title'].' — '.$company->establishment_name.' — '.$data['month']->format('F Y'))
                : abort(404),
            // A blank form (no employees yet) is shown read-only: there is nobody to save it for.
            default => view('compliance.forms.page', $data + ['printing' => (bool) ($data['blank'] ?? false)]),
        };
    }

    /**
     * Add rows to a register typed in by hand (Form C, 20, 21).
     */
    public function storeEntries(Request $request, Company $company, string $form): RedirectResponse
    {
        // The register a form's rows are kept in: the Gujarat and MP versions share the rows of the same register.
        $register = match ($view = $this->definition($form)[1]['view'] ?? null) {
            'form-29', 'mp-form-32' => 'accidents',
            'form-c', 'gj-form-c-advance', 'gj-form-c-damage', 'gj-form-c-fine', 'gj-form-c-recovery' => 'form-c',
            'form-20', 'gj-form-20', 'mp-form-ii' => 'form-20',
            'form-21', 'gj-form-21', 'mp-form-i' => 'form-21',
            default => abort(404),
        };
        if ($register === 'accidents') {
            return $this->storeAccidents($request, $company);
        }
        $form = $register;

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.employee' => ['required', 'uuid', new AccessibleEmployee('uuid'), Rule::exists('employees', 'uuid')->where('company_id', $company->id)],
            'rows.*.type' => [$form === 'form-c' ? 'required' : 'nullable', Rule::in(config('compliance.recovery_types'))],
            'rows.*.particular' => ['nullable', 'string', 'max:255'],
            'rows.*.date' => ['nullable', 'date'],
            'rows.*.amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'rows.*.show_cause' => ['nullable', Rule::in(['Yes', 'No'])],
            'rows.*.heard_by' => ['nullable', 'string', 'max:255'],
            'rows.*.installments' => ['nullable', 'integer', 'min:0', 'max:360'],
            'rows.*.first' => ['nullable', 'string', 'max:20'],
            'rows.*.last' => ['nullable', 'string', 'max:20'],
            'rows.*.recovered' => ['nullable', 'date'],
            'rows.*.wages' => ['nullable', 'string', 'max:255'],
            'rows.*.remarks' => ['nullable', 'string', 'max:255'],
        ], [], ['rows.*.employee' => 'employee', 'rows.*.type' => 'recovery type']);

        $ids = Employee::whereIn('uuid', collect($data['rows'])->pluck('employee'))->pluck('id', 'uuid');

        foreach ($data['rows'] as $row) {
            ComplianceRegisterEntry::create([
                'company_id' => $company->id, 'form' => $form, 'month' => $data['month'].'-01',
                'employee_id' => $ids[$row['employee']], 'data' => collect($row)->except('employee')->filter(fn ($v) => $v !== null && $v !== '')->all(),
            ]);
        }

        return back()->with('status', trans_choice(':count row saved.|:count rows saved.', count($data['rows'])));
    }

    public function destroyEntry(ComplianceRegisterEntry $entry): RedirectResponse
    {
        $entry->delete();

        return $this->deleted($entry, __('Row deleted.'));
    }

    /**
     * Save a return's fill-in fields and, optionally, its signed copy.
     */
    public function storeValues(Request $request, Company $company, string $form): RedirectResponse
    {
        $view = $this->definition($form)[1]['view'] ?? null;
        abort_unless(in_array($view, ['form-25', 'bonus-form-a', 'bonus-form-b', 'bonus-form-c', 'bonus-form-d', 'gratuity-form-f', 'er-1', 'pt-form-5', 'pf-statement', 'pf-form-10c', 'pf-form-11', 'pf-form-2', 'pf-form-19', 'maternity-10', 'maternity-k', 'maternity-l', 'maternity-m', 'maternity-n', 'police-verification'], true), 404);

        $data = $request->validate([
            'period' => ['required', 'string', 'max:20', 'regex:/^(\d{4}-\d{2}|\d{4}-\d{4}|employee:\d+)$/'],
            'raw_data' => ['nullable', 'array'],
            'raw_data.*' => ['nullable', 'string', 'max:1000'],
            'doc' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [], ['doc' => 'signed copy']);

        $value = ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => $view, 'period' => $data['period']]);
        $value->data = array_filter($data['raw_data'] ?? [], fn ($v) => $v !== null && $v !== '');
        $replaced = $this->attachSignedCopy($value, $request, "compliance/{$company->uuid}/{$view}");

        DB::transaction(function () use ($value, $view, $company) {
            $value->save();

            // The police station is the same for every employee of the company.
            if ($view === 'police-verification') {
                $station = ComplianceFormValue::firstOrNew(['company_id' => $company->id, 'form' => $view, 'period' => 'company']);
                $station->data = array_filter(['station_name' => $value->value('station_name'), 'station_phone' => $value->value('station_phone')]);
                $station->save();
            }
        });
        $this->removeFile($replaced);

        return back()->with('status', __('Saved.'));
    }

    public function signedCopy(Company $company, string $form, string $period): StreamedResponse
    {
        $value = ComplianceFormValue::where('company_id', $company->id)->where('form', $form)->where('period', $period)->firstOrFail();
        $disk = Storage::disk(config('filesystems.employee_files'));
        abort_unless($value->signed_copy_path && $disk->exists($value->signed_copy_path), 404);

        return $disk->response($value->signed_copy_path, $value->signed_copy_name);
    }

    /**
     * Form 29: add accidents. Each row is filed under the month it happened.
     */
    private function storeAccidents(Request $request, Company $company): RedirectResponse
    {
        $text = ['nullable', 'string', 'max:255'];
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.employee' => ['required', 'uuid', new AccessibleEmployee('uuid'), Rule::exists('employees', 'uuid')->where('company_id', $company->id)],
            'rows.*.notice_at' => ['nullable', 'date'],
            'rows.*.esic' => ['nullable', 'string', 'max:30'],
            'rows.*.date' => ['required', 'date', 'before_or_equal:today'],
            'rows.*.time' => ['nullable', 'date_format:H:i'],
            'rows.*.place' => $text, 'rows.*.cause' => $text, 'rows.*.nature' => $text, 'rows.*.doing' => $text,
            'rows.*.notice_by' => $text, 'rows.*.witnesses' => $text,
            'rows.*.returned_on' => ['nullable', 'date', 'after_or_equal:rows.*.date'],
            'rows.*.days_absent' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ], [], ['rows.*.employee' => 'employee', 'rows.*.date' => 'date of accident', 'rows.*.returned_on' => 'date of return to work']);

        $ids = Employee::whereIn('uuid', collect($data['rows'])->pluck('employee'))->pluck('id', 'uuid');

        foreach ($data['rows'] as $row) {
            ComplianceRegisterEntry::create([
                'company_id' => $company->id, 'form' => 'form-29', 'month' => substr($row['date'], 0, 7).'-01',
                'employee_id' => $ids[$row['employee']], 'data' => collect($row)->except('employee')->filter(fn ($v) => $v !== null && $v !== '')->all(),
            ]);
        }

        return back()->with('status', trans_choice(':count accident saved.|:count accidents saved.', count($data['rows'])));
    }

    /**
     * Record a medical examination (Factory Act Form 5, 27-A, 30, 32).
     */
    public function storeExamination(Request $request, Company $company): RedirectResponse
    {
        $data = $this->validateExamination($request, $company);
        $employee = Employee::where('uuid', $data['employee'])->firstOrFail();
        $examination = new MedicalExamination(['company_id' => $company->id, 'employee_id' => $employee->id]);
        $this->fillExamination($examination, $data, $request, $company);
        $form = $request->input('form');

        return ($form && in_array($this->definition($form)[1]['view'] ?? null, config('compliance.examination_views'), true)
            ? redirect()->route('compliance.forms.show', [$company, $form, 'employee' => $employee->uuid, 'exam' => $examination->uuid])
            : back())->with('status', __('Examination saved for :name.', ['name' => $employee->full_name]));
    }

    public function updateExamination(Request $request, MedicalExamination $examination): RedirectResponse
    {
        $company = Company::findOrFail($examination->company_id);
        $data = $this->validateExamination($request, $company, $examination);
        $this->fillExamination($examination, $data, $request, $company);

        return back()->with('status', __('Examination updated.'));
    }

    public function destroyExamination(MedicalExamination $examination): RedirectResponse
    {
        $examination->delete(); // the signed copy stays until the record is pruned

        return $this->deleted($examination, __('Examination deleted.'));
    }

    public function examinationCopy(MedicalExamination $examination): StreamedResponse
    {
        $disk = Storage::disk(config('filesystems.employee_files'));
        abort_unless($examination->signed_copy_path && $disk->exists($examination->signed_copy_path), 404);

        return $disk->response($examination->signed_copy_path, $examination->signed_copy_name);
    }

    private function validateExamination(Request $request, Company $company, ?MedicalExamination $examination = null): array
    {
        $details = collect(MedicalExamination::DETAILS)->collapse()
            ->map(fn ($field) => $field[1] === 'date' ? ['nullable', 'date'] : ['nullable', 'string', 'max:500'])
            ->mapWithKeys(fn ($rules, $key) => ["details.{$key}" => $rules])->all();

        return $request->validate([
            'employee' => [$examination ? 'nullable' : 'required', 'uuid', new AccessibleEmployee('uuid'), Rule::exists('employees', 'uuid')->where('company_id', $company->id)],
            'examined_on' => ['required', 'date'],
            'result' => ['nullable', Rule::in(['fit', 'unfit'])],
            'certifying_surgeon' => ['nullable', 'string', 'max:255'],
            'signs_symptoms' => ['nullable', 'string', 'max:1000'],
            'extended_until' => ['nullable', 'date', 'after_or_equal:examined_on'],
            'details' => ['nullable', 'array'],
            'doc' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ] + $details, [], ['examined_on' => 'examination date', 'doc' => 'signed copy', 'extended_until' => 'extended until']);
    }

    private function fillExamination(MedicalExamination $examination, array $data, Request $request, Company $company): void
    {
        $examination->fill([
            'examined_on' => $data['examined_on'],
            'result' => $data['result'] ?? null,
            'certifying_surgeon' => $data['certifying_surgeon'] ?? null,
            'signs_symptoms' => $data['signs_symptoms'] ?? null,
            'extended_until' => $data['extended_until'] ?? null,
            'details' => array_filter($data['details'] ?? [], fn ($v) => $v !== null && $v !== ''),
        ]);

        $replaced = $this->attachSignedCopy($examination, $request, "compliance/{$company->uuid}/examinations");
        $examination->save();
        $this->removeFile($replaced);
    }

    /**
     * Store an uploaded signed copy ("doc") on the record, returning the path
     * of the copy it replaces; that one is removed only after the save.
     */
    private function attachSignedCopy(Model $record, Request $request, string $directory): ?string
    {
        if (! $request->hasFile('doc')) {
            return null;
        }

        $old = $record->signed_copy_path;
        $file = $request->file('doc');
        $record->signed_copy_path = Storage::disk(config('filesystems.employee_files'))->putFileAs($directory, $file, Str::random(12).'.'.$file->guessExtension());
        $record->signed_copy_name = $file->getClientOriginalName();

        return $old;
    }

    private function removeFile(?string $path): void
    {
        if ($path) {
            Storage::disk(config('filesystems.employee_files'))->delete($path);
        }
    }

    /**
     * @return array{string, array} act key and form definition
     */
    private function definition(string $form): array
    {
        foreach (config('compliance.acts') as $act => $definition) {
            if (isset($definition['forms'][$form])) {
                return [$act, $definition['forms'][$form]];
            }
        }

        abort(404);
    }

    /** Whether a form prints sideways: the older forms by name, the state sets by their definition. */
    private function landscape(string $view, array $data): bool
    {
        return FormPdf::landscape($view, $data['layout'] ?? []);
    }

    private function pdf(array $data, string $view): Response
    {
        return response(app(FormPdf::class)->render($data, $this->landscape($view, $data)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.FormPdf::filename($data['title'], $data['company']->establishment_name).'"',
        ]);
    }

    /**
     * Print forms › Email: the ticked wage slips and per-employee forms, each employee getting their own as PDFs
     * in one email (SendComplianceForms). One employee, or every employee of the company with an email address
     * (for wage slips only: those paid that month).
     */
    public function email(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company' => ['required', 'uuid'],
            'forms' => ['required', 'array', 'min:1', 'max:20'],
            'forms.*' => ['required', 'string', 'distinct'],
            'to' => ['required', 'string'],
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $company = Company::where('uuid', $data['company'])->firstOrFail();
        $forms = collect($data['forms'])->filter(fn ($key) => $this->emailMode($key) !== null)->values();
        if ($forms->isEmpty()) {
            throw ValidationException::withMessages(['forms' => __('None of the ticked forms can be emailed to employees. Wage slips and the forms made out for one employee can.')]);
        }
        $month = $this->forms->month($request->duplicate(['month' => $data['month'] ?? null]));

        $employees = Employee::where('company_id', $company->id)->orderBy('employee_code');
        if ($data['to'] !== 'all') {
            $employees->where('uuid', $data['to']);
        } elseif ($forms->every(fn ($key) => $this->emailMode($key) === 'slip')) {
            $employees->whereHas('payslips', fn ($q) => $q->where('company_id', $company->id)->whereDate('month', $month));
        }
        $employees = $employees->get();
        if ($data['to'] !== 'all' && $employees->isEmpty()) {
            throw ValidationException::withMessages(['to' => __('That employee is not in :company.', ['company' => $company->establishment_name])]);
        }
        [$sendable, $noEmail] = $employees->partition(fn (Employee $e) => filled(trim((string) $e->email)));

        foreach ($sendable as $employee) {
            SendComplianceForms::dispatch($company->id, $employee->id, $forms->all(), $month->format('Y-m'), $data['year'] ?? $this->forms->year($request), $request->user()->id);
        }

        return response()->json([
            'message' => $sendable->isEmpty()
                ? __('Nothing was sent: no email address for :who.', ['who' => $data['to'] === 'all' ? __('these employees') : $employees->first()->full_name])
                : trans_choice('{1} Emailing :forms to :name. It goes out within a minute.|[2,*] Emailing :forms to :count employees, each their own. They go out within a few minutes.', $sendable->count(), [
                    'forms' => $forms->map(fn ($key) => $this->definition($key)[1]['title'])->implode(', '), 'name' => $sendable->first()->full_name, 'count' => $sendable->count(),
                ]),
            'sent' => $sendable->count(),
            'noEmail' => $noEmail->map(fn (Employee $e) => trim($e->employee_code.' '.$e->full_name))->values(),
        ]);
    }

    /** 'slip', 'employee' or null: whether (and how) a form can be emailed to an employee (ComplianceForms::EMAILABLE). */
    private function emailMode(string $form): ?string
    {
        foreach (config('compliance.acts') as $definition) {
            if (isset($definition['forms'][$form]['view'])) {
                return ComplianceForms::EMAILABLE[$definition['forms'][$form]['view']] ?? null;
            }
        }

        return null;
    }
}
