<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeSalaryElement;
use App\Models\SalaryStructureUpload;
use App\Support\Activity;
use App\Support\SheetImport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll › Salary Structure: each company's salary structure, uploaded as
 * a sheet with one row per employee, found by employee code.
 *
 * Every salary column the sheet has (Basic, DA, HRA…) replaces that element
 * of the employee's salary; a blank or 0 removes it. Elements the sheet has
 * no column for, and employees not in it, keep their salary. Amounts are per
 * day for a daily-rate employee and per month otherwise, unless the heading
 * says which ("Basic per day", "HRA per month"). Nothing is saved unless
 * every row is valid. Each upload's file is kept.
 */
class SalaryStructureController extends Controller
{
    use ListsRecords;

    private const CODE = ['Employee Code *', 'EMP Code', 'Emp No', 'Employee No', 'Emp ID', 'Employee ID', 'Card No', 'Token No', 'Code'];

    private const NAME = ['Name', 'Employee Name', 'Full Name'];

    /** Element => its heading in the template, then the other names recognised. */
    private const ELEMENTS = [
        'basic' => ['Basic', 'Basic Salary', 'Basic Pay', 'Basic Wages', 'Basic Wage', 'Basic Rate'],
        'da' => ['DA', 'Dearness Allowance', 'VDA', 'Special DA'],
        'hra' => ['HRA', 'House Rent Allowance', 'House Rent'],
        'conveyance' => ['Conveyance', 'Conveyance Allowance'],
        'medical_allowance' => ['Medical Allowance', 'Medical'],
        'special_allowance' => ['Special Allowance', 'Spl Allowance', 'Spl Allow', 'Special Allow'],
        'education_allowance' => ['Education Allowance', 'Edu Allowance'],
        'washing_allowance' => ['Washing Allowance', 'Washing', 'Washing Allow'],
        'allowance' => ['Other Allowance', 'Allowance', 'Other Allowances', 'Other Allow', 'OA'],
        'consultancy_fees' => ['Consultancy Fees', 'Consultancy'],
        'bonus' => ['Bonus %', 'Bonus Percentage', 'Bonus Percent'],
        'performance_bonus' => ['Performance Bonus'],
        'joining_bonus' => ['Joining Bonus'],
    ];

    /** A bonus column with an amount, not a %. */
    private const BONUS_AMOUNT = ['Bonus', 'Bonus Amount'];

    /** Elements in a template for a company with no salaries yet. */
    private const DEFAULT_ELEMENTS = ['basic', 'da', 'hra', 'allowance', 'washing_allowance', 'bonus'];

    public function index(Request $request): View
    {
        $companies = Company::orderBy('establishment_name')->get();
        $company = $companies->firstWhere('uuid', $request->query('company')) ?? $companies->first();

        $employees = $company
            ? Employee::where('company_id', $company->id)->with('salaryElements')
                ->tap(fn (Builder $q) => $this->search($q, $request, ['employee_code', 'first_name', 'last_name']))
                ->tap(fn (Builder $q) => $this->sort($q, $request, ['code' => 'employee_code', 'name' => 'first_name'], fn (Builder $q) => $q->orderBy('employee_code')))
                ->paginate($perPage = $this->perPage($request, allowAll: true))->withQueryString()
            : null;

        return view('payroll.structure', [
            'companies' => $companies,
            'company' => $company,
            'employees' => $employees,
            'perPage' => $perPage ?? 10,
            'elements' => $company ? $this->elementsOf($company) : [],
            'uploads' => $company ? SalaryStructureUpload::where('company_id', $company->id)->with('uploader')->latest('id')->limit(10)->get() : collect(),
            'stats' => $company ? [
                'all' => Employee::where('company_id', $company->id)->count(),
                'set' => Employee::where('company_id', $company->id)->whereHas('salaryElements')->count(),
            ] : ['all' => 0, 'set' => 0],
        ]);
    }

    /** The company's employees with their salary now, to fill in and upload again. */
    public function template(Company $company): StreamedResponse
    {
        $elements = $this->elementsOf($company) ?: self::DEFAULT_ELEMENTS;

        return SheetImport::template(Str::slug($company->establishment_name).'-salary-structure.xlsx',
            [self::CODE[0], self::NAME[0], __('Salary Type'), ...array_map(fn ($element) => self::ELEMENTS[$element][0], $elements)],
            Employee::where('company_id', $company->id)->with('salaryElements')->orderBy('employee_code')->get()
                ->map(fn (Employee $e) => [
                    $e->employee_code, $e->full_name, $e->pay_frequency === 'daily' ? __('Per day') : __('Per month'),
                    ...array_map(fn ($element) => self::amountFor($e, $element) ?? '', $elements),
                ])->all(),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'company_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $company = Company::find($request->integer('company_id'));
        if (! $company) {
            return back()->withErrors(['company_id' => __('Select a company.')]);
        }

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx';
        [$headings, $columns] = self::headings();
        // Every sheet with an employee code column (e.g. one sheet per site: STP, WTP).
        $sheets = collect(SheetImport::sheets($file->getRealPath(), $extension, $headings, detect: array_slice(self::CODE, 0, -1)))
            ->filter(fn ($sheet) => $sheet['rows'] !== [])->values();

        if ($sheets->isEmpty()) {
            return back()->withErrors(['file' => __('The file has no rows. The heading row needs an "Employee Code" column.')]);
        }

        // Sheet => element => its columns in the sheet (heading => element, unit, amount).
        $present = $sheets->map(fn ($sheet) => collect($columns)->only($sheet['found'])->groupBy('element', preserveKeys: true));
        if ($present->every(fn ($elements) => $elements->isEmpty())) {
            return back()->withErrors(['file' => __('The sheet has no salary columns. Name them as in the template: Basic, DA, HRA, Other Allowance…')]);
        }

        $employees = Employee::where('company_id', $company->id)->with('salaryElements')->get();
        $byCode = $employees->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code));
        // Excel drops leading zeros: "7" is "0007".
        $byNumber = $employees->filter(fn (Employee $e) => ctype_digit((string) $e->employee_code))->keyBy(fn (Employee $e) => ltrim($e->employee_code, '0'));

        $errors = [];
        $notFound = [];
        $salaries = []; // employee id => element => [amount, unit]

        foreach ($sheets as $i => $sheet) {
            foreach ($sheet['rows'] as $number => $row) {
                $where = $sheets->count() > 1 ? __(':sheet row :row', ['sheet' => $sheet['name'], 'row' => $number]) : __('Row :row', ['row' => $number]);
                $code = trim($row[self::CODE[0]]);
                if ($code === '') {
                    // A total row, or a blank one with only formulas, is not an employee.
                    $name = mb_strtolower(trim($row[self::NAME[0]]));
                    if ($name !== '' && ! str_contains($name, 'total')) {
                        $errors[] = __(':where: the employee code is required.', ['where' => $where]);
                    }

                    continue;
                }

                $employee = $byCode->get(mb_strtolower($code)) ?? (ctype_digit($code) ? $byNumber->get(ltrim($code, '0')) : null);
                if (! $employee) {
                    $notFound[] = $code;

                    continue;
                }
                if (isset($salaries[$employee->id])) {
                    $errors[] = __(':where: employee code :code is in the sheet twice.', ['where' => $where, 'code' => $code]);

                    continue;
                }
                $salaries[$employee->id] = [];

                foreach ($present[$i] as $element => $elementColumns) {
                    // Several columns for one element ("Basic", "Basic per day"): the first one filled in.
                    $heading = $elementColumns->keys()->first(fn ($h) => trim($row[$h]) !== '') ?? $elementColumns->keys()->first();
                    $text = str_replace([',', '₹', ' '], '', $row[$heading]);
                    $text = $element === 'bonus' ? rtrim($text, '%') : $text;

                    if ($text !== '' && (! is_numeric($text) || round((float) $text, 2) < 0 || (float) $text > 99999999)) {
                        $errors[] = __(':where: :heading ":value" is not an amount.', ['where' => $where, 'heading' => $heading, 'value' => $row[$heading]]);

                        continue;
                    }
                    // Sheet formulas leave crumbs such as -0.0023 or 0.0020: nothing.
                    $amount = $text === '' || round((float) $text, 2) <= 0 ? 0.0 : (float) $text;

                    if ($element === 'bonus' && $columns[$heading]['amount']) {
                        // A bonus amount ("Bonus" 43.69 on a basic of 524.50) is kept as its % of basic (8.33).
                        $basic = isset($salaries[$employee->id]['basic']) ? $salaries[$employee->id]['basic'][0] : self::amountFor($employee, 'basic');
                        if ($amount > 0 && ! $basic) {
                            $errors[] = __(':where: the bonus needs a Basic to work out its % of basic.', ['where' => $where]);

                            continue;
                        }
                        $amount = $amount > 0 ? round($amount / $basic * 100, 2) : 0.0;
                    }
                    if ($element === 'bonus' && $amount > 100) {
                        $errors[] = __(':where: Bonus % ":value" must be a percentage of basic (up to 100).', ['where' => $where, 'value' => $row[$heading]]);
                    }

                    $salaries[$employee->id][$element] = [$amount, $columns[$heading]['unit']];
                }
            }
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }
        if (! $salaries) {
            return back()->withErrors(['file' => __('None of the employee codes in the sheet belong to :company.', ['company' => $company->establishment_name])]);
        }

        $notes = array_values(array_filter([
            $notFound ? __('Not employees of :company, so left out: :codes.', ['company' => $company->establishment_name, 'codes' => implode(', ', $notFound)]) : null,
            ($missing = $employees->count() - count($salaries)) > 0
                ? trans_choice('{1} 1 employee was not in the sheet and keeps their salary.|[2,*] :count employees were not in the sheet and keep their salary.', $missing, ['count' => $missing])
                : null,
        ]));

        DB::transaction(function () use ($salaries, $employees) {
            foreach ($salaries as $id => $elements) {
                $employee = $employees->find($id);
                $employee->salaryElements()->whereIn('element', array_keys($elements))->delete();

                foreach ($elements as $element => [$amount, $unit]) {
                    if ($amount > 0) {
                        $employee->salaryElements()->create(self::attributes($employee, $element, $amount, $unit));
                    }
                }
            }
        });

        $upload = SalaryStructureUpload::create([
            'company_id' => $company->id,
            'file_name' => $file->getClientOriginalName(),
            'path' => $file->storeAs("salary-structures/{$company->id}", now()->format('Ymd-His').'-'.Str::random(6).'.'.$extension, 'local'),
            'employees_updated' => count($salaries),
            'elements' => array_values(array_intersect(array_keys(self::ELEMENTS), $present->flatMap(fn ($elements) => $elements->keys())->all())),
            'notes' => $notes,
            'uploaded_by' => $request->user()->id,
        ]);

        Activity::record('bulk', $upload, __('Uploaded the salary structure of :count employee(s) of :company from :file', ['count' => count($salaries), 'company' => $company->establishment_name, 'file' => $upload->file_name]), companyId: $company->id);

        return redirect()->route('payroll.structure', ['company' => $company->uuid])->with('status', collect([
            trans_choice('{1} Salary structure saved for 1 employee.|[2,*] Salary structure saved for :count employees.', count($salaries), ['count' => count($salaries)]),
            ...$notes,
        ])->implode(' '));
    }

    public function download(SalaryStructureUpload $upload): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($upload->path), 404);

        return Storage::disk('local')->download($upload->path, $upload->file_name);
    }

    /**
     * The sheet's headings: the code, the name, and each element's names, as
     * they are and with "per day" / "per month" (which fixes the unit).
     *
     * @return array{list<list<string>>, array<string, array{element: string, unit: ?string, amount: bool}>} headings for SheetImport; element column heading => what it holds
     */
    private static function headings(): array
    {
        $headings = [self::CODE, self::NAME];
        $columns = [];
        $units = [
            null => ['%s'],
            'daily' => ['%s per day', '%s/day', '%s daily', 'daily %s', '%s per day rate', '%s rate per day'],
            'monthly' => ['%s per month', '%s/month', '%s monthly', 'monthly %s', '%s pm'],
        ];

        // A "Bonus" column (not "Bonus %") is an amount, kept as its % of basic.
        $groups = [...array_map(fn ($element, $names) => [$element, $names, false], array_keys(self::ELEMENTS), self::ELEMENTS), ['bonus', self::BONUS_AMOUNT, true]];

        foreach ($groups as [$element, $names, $amount]) {
            foreach ($units as $unit => $patterns) {
                if ($unit && $element === 'bonus' && ! $amount) {
                    continue;
                }
                $aliases = collect($patterns)->crossJoin($names)->map(fn ($pair) => sprintf($pair[0], $pair[1]))->all();
                $headings[] = $aliases;
                $columns[$aliases[0]] = ['element' => $element, 'unit' => $unit ?: null, 'amount' => $amount];
            }
        }

        return [$headings, $columns];
    }

    /** The elements any of the company's employees has, in the usual order. */
    private function elementsOf(Company $company): array
    {
        $used = EmployeeSalaryElement::whereIn('employee_id', Employee::where('company_id', $company->id)->select('id'))->distinct()->pluck('element')->all();

        return array_values(array_intersect(array_keys(self::ELEMENTS), $used));
    }

    /** What the employee is paid for an element, per day (daily rate) or per month; bonus is a %. */
    public static function amountFor(Employee $employee, string $element): ?float
    {
        $row = $employee->salaryElements->firstWhere('element', $element);
        if (! $row) {
            return null;
        }

        return $employee->pay_frequency === 'daily' && EmployeeSalaryElement::hasDailyAmount($element) ? (float) $row->daily : (float) $row->monthly;
    }

    /** Heading's unit, or the employee's own (per day for a daily-rate employee). */
    private static function attributes(Employee $employee, string $element, float $amount, ?string $unit): array
    {
        if ($element === 'bonus' || ! EmployeeSalaryElement::hasDailyAmount($element)) {
            return ['element' => $element, 'monthly' => $amount, 'yearly' => $element === 'bonus' ? 0 : round($amount * 12, 2)];
        }

        return ($unit ?? ($employee->pay_frequency === 'daily' ? 'daily' : 'monthly')) === 'daily'
            ? ['element' => $element, 'daily' => $amount]
            : ['element' => $element, 'monthly' => $amount, 'yearly' => round($amount * 12, 2)];
    }

    /** @return array<string, string> element => its heading, for the page */
    public static function labels(): array
    {
        return array_map(fn ($names) => $names[0], self::ELEMENTS);
    }
}
