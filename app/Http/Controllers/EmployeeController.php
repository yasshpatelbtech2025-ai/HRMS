<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Actions\SaveEmployee;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Requests\EmployeeRequest;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeImportRun;
use App\Models\EmployeeAddress;
use App\Models\JoiningForm;
use App\Models\Position;
use App\Models\Shift;
use App\Models\SubDepartment;
use App\Support\EmployeeFullExport;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Employee › Employee tab: the employee list with its filters, the Add /
 * Edit employee form, the details sheet, status, separation and letters.
 */
class EmployeeController extends Controller
{
    use ListsRecords;

    /** Filter panel fields => how each constrains the list. */
    private const FILTERS = [
        'company_id', 'name', 'employee_code', 'employment_type', 'department_id', 'sub_department_id',
        'position_id', 'blood_group', 'country', 'gender', 'marital_status',
    ];

    public function index(Request $request): View
    {
        $perPage = $this->perPage($request, allowAll: true);

        $current = Employee::current();

        return view('employees.index', [
            'stats' => [
                'total' => (clone $current)->count(),
                'active' => (clone $current)->where('status', EmployeeStatus::Active)->count(),
                'inactive' => (clone $current)->where('status', EmployeeStatus::Inactive)->count(),
                'joined' => (clone $current)->whereBetween('date_of_joining', [now()->startOfMonth(), now()->endOfMonth()])->count(),
            ],
            'employees' => $this->filtered($request, Employee::current())->paginate($perPage)->withQueryString(),
            'perPage' => $perPage,
            'columns' => $this->visibleColumns($request),
            'filters' => [
                'companies' => Company::with('parent')->orderBy('establishment_name')->get(),
                'departments' => Department::orderBy('name')->get(),
                'subDepartments' => SubDepartment::orderBy('name')->get(),
                'positions' => Position::orderBy('name')->get(),
            ],
            'importCompanies' => Company::with('parent')->orderBy('establishment_name')->get(),
            // The signed-in user's latest Excel import, while recent.
            'importRun' => EmployeeImportRun::where('user_id', $request->user()->id)->where('created_at', '>=', now()->subMinutes(30))
                ->with('company:id,establishment_name')->latest('id')->first(),
        ]);
    }

    /**
     * The Add employee form; from Employee › New joiners, filled in with what
     * the new employee sent on their joining form.
     */
    public function create(Request $request): View
    {
        $joining = $request->filled('joining') ? JoiningForm::visibleTo($request->user())->pending()->where('uuid', (string) $request->query('joining'))->firstOrFail() : null;

        // Their details show as the form's old input, under whatever HR entered if the form came back with errors.
        if ($joining) {
            $request->session()->now('_old_input', array_replace_recursive($joining->data, $request->session()->getOldInput()));
        }

        return view('employees.form', $this->formData(new Employee([
            'country' => 'India', 'pay_frequency' => 'monthly', 'tax_regime' => 'new', 'daily_hour' => 8,
        ])) + ['joining' => $joining]);
    }

    public function store(EmployeeRequest $request, SaveEmployee $save): RedirectResponse
    {
        $joining = $request->joiningForm();
        // Files the new employee sent are used unless HR uploads another.
        $files = $request->uploads() + ($joining?->storedFiles() ?? []);
        $employee = $save(new Employee, $request->safe()->except('joining_form'), $files);
        $joining?->markAdded($employee);
        $employee->loadMissing(['company', 'position']);
        \App\Support\Intimate::approvers(
            __('New employee joined: :name — :company', ['name' => $employee->full_name, 'company' => $employee->company?->establishment_name]),
            [
                __(':user added :name (employee id :code) to :company:joining.', ['user' => $request->user()->name, 'name' => $employee->full_name, 'code' => $employee->employee_code, 'company' => $employee->company?->establishment_name, 'joining' => $joining ? ' '.__('from the joining form') : '']),
                collect([$employee->position?->name ? __('Designation: :d', ['d' => $employee->position->name]) : null, $employee->date_of_joining ? __('Date of joining: :d', ['d' => $employee->date_of_joining->format('d-m-Y')]) : null, $employee->phone ? __('Mobile: :m', ['m' => $employee->phone]) : null])->filter()->implode(' · ') ?: null,
            ],
            route('employees.show', $employee), __('View the employee'),
        );

        return redirect()->route('employees.index')->with('status', __('Employee :name added with employee id :code.', [
            'name' => $employee->full_name, 'code' => $employee->employee_code,
        ]));
    }

    public function show(Employee $employee): View
    {
        $employee->load(['company', 'department', 'subDepartment', 'position', 'shift', 'reportingOfficer', 'addresses', 'qualifications', 'experiences', 'familyMembers', 'salaryElements']);

        return view('employees.show', compact('employee'));
    }

    public function edit(Employee $employee): View
    {
        $employee->load(['addresses', 'qualifications', 'experiences', 'familyMembers', 'salaryElements', 'shift']);

        return view('employees.form', $this->formData($employee));
    }

    public function update(EmployeeRequest $request, Employee $employee, SaveEmployee $save): RedirectResponse
    {
        $save($employee, $request->safe()->except('joining_form'), $request->uploads());

        // A new bank account waits for the director (App\Models\BankDetailChange).
        $held = $employee->heldBankChange ? ' '.__('The new bank account goes to the director for approval; until then the salary goes to the current account.') : '';

        return redirect()->route('employees.index')->with('status', __('Employee :name updated.', ['name' => $employee->full_name]).$held);
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        if (Employee::where('reporting_officer_id', $employee->id)->exists()) {
            return back()->with('error', __(':name is the reporting officer of other employees. Change their reporting officer first.', ['name' => $employee->full_name]));
        }

        $employee->delete();

        return $this->deleted($employee, __('Employee :name deleted.', ['name' => $employee->full_name]));
    }

    /**
     * Bulk actions on the selected employees: mark active / inactive, or delete.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['uuid'],
            'action' => ['required', Rule::in(['activate', 'deactivate', 'delete'])],
        ], ['ids.required' => __('Select at least one employee.')]);

        $employees = Employee::whereIn('uuid', $data['ids'])->get();

        if ($data['action'] !== 'delete') {
            $status = $data['action'] === 'activate' ? EmployeeStatus::Active : EmployeeStatus::Inactive;
            Employee::whereKey($employees->modelKeys())->update(['status' => $status]);
            Activity::record('bulk', description: __('Marked :count employee(s) :status', ['count' => $employees->count(), 'status' => strtolower($status->label())]),
                changes: ['employees' => $employees->map->full_name->all()]);

            return back()->with('status', trans_choice(':count employee is now :status.|:count employees are now :status.', $employees->count(), ['status' => strtolower($status->label())]));
        }

        // Reporting officers of employees who stay are kept.
        $blocked = Employee::whereIn('reporting_officer_id', $employees->modelKeys())->whereNotIn('id', $employees->modelKeys())->pluck('reporting_officer_id')->unique();
        $deleting = $employees->reject(fn (Employee $e) => $blocked->contains($e->id));
        DB::transaction(fn () => $deleting->each->delete());

        $message = trans_choice(':count employee deleted.|:count employees deleted.', $deleting->count())
            .($blocked->isNotEmpty() ? ' '.trans_choice(':count kept: reporting officer of other employees.|:count kept: reporting officers of other employees.', $blocked->count()) : '');

        return $deleting->isEmpty()
            ? back()->with('error', $message)
            : back()->with('status', $message)->with('undo', route('recently-deleted.restore-many', ['employee', 'ids' => $deleting->modelKeys()]));
    }

    public function toggleStatus(Employee $employee): RedirectResponse
    {
        $employee->update(['status' => $employee->status === EmployeeStatus::Active ? EmployeeStatus::Inactive : EmployeeStatus::Active]);

        return back()->with('status', __(':name is now :status.', ['name' => $employee->full_name, 'status' => strtolower($employee->status->label())]));
    }

    /**
     * Set or clear the employee's separation date. Employees whose date has
     * passed move to the Separation employees list.
     */
    public function separate(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate(['separation_date' => ['nullable', 'date', 'after_or_equal:'.$employee->date_of_joining->toDateString()]]);

        $employee->update(['separation_date' => $data['separation_date'] ?? null]);

        return back()->with('status', $employee->separation_date
            ? __('Separation date for :name set to :date.', ['name' => $employee->full_name, 'date' => $employee->separation_date->format('d M Y')])
            : __('Separation date for :name cleared.', ['name' => $employee->full_name]));
    }

    /**
     * Show or hide an optional list column for the signed-in user.
     */
    public function toggleColumn(Request $request): RedirectResponse
    {
        $column = $request->validate(['column' => ['required', Rule::in(array_keys(config('employee.optional_columns')))]])['column'];
        $user = $request->user();
        $visible = $this->visibleColumns($request);

        $user->forceFill(['preferences' => array_merge($user->preferences ?? [], [
            'employee_columns' => array_merge($visible, [$column => ! $visible[$column]]),
        ])])->save();

        return back();
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        // Selected rows (bulk export), or everything the filters show.
        $ids = array_filter((array) $request->query('ids'), 'is_string');
        $employees = $ids
            ? Employee::whereIn('uuid', $ids)->with(['company', 'department', 'subDepartment'])->orderBy('employee_code')->get()
            : $this->filtered($request, Employee::current())->get();

        return TableExport::download($format, 'employees',
            ['Sl', 'Company name', 'Employee id', 'Name of employee', 'Mobile no', 'Department', 'Status'],
            $employees->map(fn (Employee $e, int $i) => [
                $i + 1, $e->company?->establishment_name, $e->employee_code, $e->full_name, $e->phone,
                $e->subDepartment?->name ?? $e->department?->name, $e->status->label(),
            ]),
        );
    }

    /**
     * Everything on the employees' profiles, numbers in full, a sheet per company:
     * the selected rows, or everyone the filters show (EmployeeFullExport).
     */
    public function exportFull(Request $request): StreamedResponse|RedirectResponse
    {
        $ids = array_filter((array) $request->query('ids'), 'is_string');
        $employees = $ids ? Employee::whereIn('uuid', $ids)->get() : $this->filtered($request, Employee::current())->get();
        if ($employees->isEmpty()) {
            return back()->with('error', __('No employees to download.'));
        }

        return EmployeeFullExport::download($employees);
    }

    /**
     * Stream one of the employee's stored files (photo or a document scan).
     */
    public function file(Employee $employee, string $file): StreamedResponse
    {
        $path = $employee->{SaveEmployee::FILES[$file] ?? abort(404)} ?? abort(404);
        $disk = Storage::disk(config('filesystems.employee_files'));

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, basename($path), ['Cache-Control' => 'private, max-age=3600']);
    }

    /** EPF Form 11, with the employee's own answers from the employee form, to print. */
    public function pfDeclaration(Employee $employee): View
    {
        $employee->load(['company.parent', 'addresses', 'familyMembers']);

        return view('employees.pf-form-11', \App\Support\PfDeclaration::sheet($employee, $employee->company));
    }

    /**
     * Call, offer and joining letters. The old system's letter templates
     * haven't been provided yet.
     */
    public function letter(Employee $employee, string $letter): View
    {
        abort_unless(in_array($letter, ['call', 'offer', 'joining'], true), 404);

        return view('employees.letter', ['employee' => $employee, 'letter' => $letter]);
    }

    /**
     * The list query with the filter panel, search and sort applied.
     */
    public function filtered(Request $request, Builder $query): Builder
    {
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        $query->with(['company', 'department', 'subDepartment', 'position', 'shift'])
            ->tap(fn (Builder $q) => $this->search($q, $request, ['first_name', 'middle_name', 'last_name', 'employee_code', 'phone', 'email']));

        foreach (self::FILTERS as $filter) {
            $value = $request->query($filter);

            if (blank($value) || ! is_scalar($value)) {
                continue;
            }

            match ($filter) {
                'name' => $query->where(function (Builder $q) use ($value) {
                    foreach (preg_split('/\s+/', mb_strtolower(trim($value))) as $word) {
                        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
                        $q->where(fn (Builder $w) => $w->whereRaw('lower(first_name) like ?', [$like])
                            ->orWhereRaw('lower(middle_name) like ?', [$like])
                            ->orWhereRaw('lower(last_name) like ?', [$like]));
                    }
                }),
                default => $query->where($filter, $value),
            };
        }

        if (in_array($request->query('status'), [EmployeeStatus::Active->value, EmployeeStatus::Inactive->value], true)) {
            $query->where('status', $request->query('status'));
        }

        return match ($request->query('sort')) {
            'name' => $query->orderBy('first_name', $direction)->orderBy('last_name', $direction)->orderBy('employee_code'),
            'employee_code' => $query->orderBy('employee_code', $direction),
            'status' => $query->orderBy('status', $direction)->orderBy('employee_code'),
            'joining_date' => $query->orderBy('date_of_joining', $direction)->orderBy('employee_code'),
            'shift' => $query->orderBy(Shift::select('name')->whereColumn('shifts.id', 'employees.shift_id'), $direction)->orderBy('employee_code'),
            default => $query->orderBy(Company::select('establishment_name')->whereColumn('companies.id', 'employees.company_id'), $direction)->orderBy('employee_code'),
        };
    }

    /**
     * @return array<string, bool> optional column => shown
     */
    private function visibleColumns(Request $request): array
    {
        $saved = $request->user()->preferences['employee_columns'] ?? [];

        return collect(config('employee.optional_columns'))
            ->map(fn (array $column, string $key) => (bool) ($saved[$key] ?? $column[1]))
            ->all();
    }


    /**
     * Everything the Add / Edit form needs: the employee plus each company's
     * departments, sub departments, designations, shifts and possible
     * reporting officers, and suggestions for the address fields.
     *
     * @return array<string, mixed>
     */
    private function formData(Employee $employee): array
    {
        $places = fn (string $column) => EmployeeAddress::whereNotNull($column)->distinct()->pluck($column)
            ->merge(Company::whereNotNull($column)->distinct()->pluck($column))
            ->map(fn ($value) => trim($value))->filter()
            ->unique(fn ($value) => mb_strtolower($value))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'employee' => $employee,
            'companies' => Company::with(['parent', 'payrollSetting'])->withCount('employees')->orderBy('establishment_name')->get(),
            'departments' => Department::orderBy('name')->get(['id', 'company_id', 'name']),
            'subDepartments' => SubDepartment::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $employee->sub_department_id))
                ->orderBy('name')->get(['id', 'department_id', 'name']),
            'positions' => Position::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $employee->position_id))
                ->orderBy('name')->get(['id', 'company_id', 'name']),
            'shifts' => Shift::orderBy('type')->orderBy('slot')->get(['id', 'company_id', 'name']),
            'officers' => Employee::current()->when($employee->exists, fn ($q) => $q->whereKeyNot($employee->id))
                ->orderBy('employee_code')->get(['id', 'company_id', 'employee_code', 'first_name', 'middle_name', 'last_name']),
            'cities' => $places('city'),
            'talukas' => $places('taluka'),
            'districts' => $places('district'),
            'states' => collect(CompanyController::STATES)->merge($places('state'))->unique(fn ($v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'countries' => collect(config('employee.countries'))->merge($places('country'))->unique(fn ($v) => mb_strtolower($v))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }
}
