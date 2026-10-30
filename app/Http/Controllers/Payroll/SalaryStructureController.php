<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeSalaryElement;
use App\Models\PayrollSetting;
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
 *
 * A client wage sheet (Form 17: attendance columns, then the structure, then
 * the month's earnings) is known by its attendance columns. Its structure is
 * per day, and its first Basic/HRA… columns are the structure (the later
 * ones are earnings). A sheet with "Days in a month" pays monthly (the rate
 * × 26, prorated by calendar days); one without pays daily (rate × days), and
 * the employees' and company's salary basis is set to match.
 */
class SalaryStructureController extends Controller
{
    use ListsRecords;

    private const CODE = ['Employee Code *', 'EMP Code', 'Emp No', 'Employee No', 'Emp ID', 'Employee ID', 'Card No', 'Token No', 'Code'];

    private const NAME = ['Name', 'Employee Name', 'Full Name', 'Names'];

    private const SR = ['Sr No', 'Sl No', 'S No', 'Sr', 'Serial No'];

    private const MINIMUM_WAGE = ['Minimum Wages', 'Minimum Wage', 'Min Wages', 'Min Wage'];

    /** Columns only a wage sheet has: the month's attendance. "Days in a month" marks a monthly one. */
    private const ATTENDANCE = ['Present Days', 'Total Attendance', 'Total Present', 'Payable Days', 'Payable Day', 'Total Payable Days'];

    private const DAYS_IN_MONTH = ['Days in a month', 'Days in month', 'Month Days'];

    /** Element => its heading in the template, then the other names recognised. */
    private const ELEMENTS = [
        'basic' => ['Basic', 'Basic Salary', 'Basic Pay', 'Basic Wages', 'Basic Wage', 'Basic Rate'],
        'da' => ['DA', 'Dearness Allowance', 'VDA', 'Special DA'],
        'hra' => ['HRA', 'House Rent Allowance', 'House Rent'],
        'conveyance' => ['Conveyance', 'Conveyance Allowance', 'Conveyance Allow'],
        'medical_allowance' => ['Medical Allowance', 'Medical'],
        'special_allowance' => ['Special Allowance', 'Spl Allowance', 'Spl Allow', 'Special Allow'],
        'education_allowance' => ['Education Allowance', 'Edu Allowance'],
        'washing_allowance' => ['Washing Allowance', 'Washing', 'Washing Allow'],
        'allowance' => ['Other Allowance', 'Allowance', 'Other Allowances', 'Other Allow', 'Other Allownace', 'OA'],
        'consultancy_fees' => ['Consultancy Fees', 'Consultancy'],
        'bonus' => ['Bonus %', 'Bonus Percentage', 'Bonus Percent'],
        'performance_bonus' => ['Performance Bonus'],
        'joining_bonus' => ['Joining Bonus'],
    ];

    /** A bonus column with an amount, not a %. */
    private const BONUS_AMOUNT = ['Bonus', 'Bonus Amount', 'Advance Bonus'];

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

        // A workbook with a sheet per month ("July 26", "Sep 26(1-16)", "OCT 26"): only the latest month's sheets.
        $months = $sheets->map(fn ($sheet) => self::monthOf($sheet['name']));
        $latest = $months->filter()->max();
        $skipped = [];
        if ($latest) {
            $skipped = $sheets->filter(fn ($sheet, $i) => $months[$i] !== $latest)->pluck('name')->all();
            $sheets = $sheets->filter(fn ($sheet, $i) => $months[$i] === $latest)->values();
        }

        // Sheet => element => its columns in the sheet (heading => element, unit, amount).
        $present = $sheets->map(fn ($sheet) => collect($columns)->only($sheet['found'])->groupBy('element', preserveKeys: true));
        if ($present->every(fn ($elements) => $elements->isEmpty())) {
            return back()->withErrors(['file' => __('The sheet has no salary columns. Name them as in the template: Basic, DA, HRA, Other Allowance…')]);
        }

        $employees = Employee::where('company_id', $company->id)->with(['salaryElements', 'position'])->get();
        $byCode = $employees->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code));
        // Excel drops leading zeros: "7" is "0007".
        $byNumber = $employees->filter(fn (Employee $e) => ctype_digit((string) $e->employee_code))->keyBy(fn (Employee $e) => ltrim($e->employee_code, '0'));

        $errors = [];
        $notFound = [];
        $seenIn = []; // employee id => the sheet they were read from
        $salaries = []; // employee id => element => [amount, unit]

        // A wage sheet (it has the month's attendance) is monthly with "Days in a month", daily without. A structure
        // sheet whose headings all say per day (TCS: "Basic Per Day", "HRA Per Day") or all per month is that basis.
        $wageSheets = $sheets->map(fn ($sheet) => in_array(self::DAYS_IN_MONTH[0], $sheet['found'], true) ? 'monthly'
            : (array_intersect(self::ATTENDANCE, $sheet['found']) ? 'daily' : null));
        $bases = $wageSheets->map(function ($basis, $i) use ($present, $columns) {
            $units = $present[$i]->flatMap(fn ($elementColumns) => $elementColumns->keys())
                ->map(fn ($heading) => $columns[$heading]['unit'])->filter()->unique();

            return $basis ?? ($units->count() === 1 ? $units->first() : null);
        });
        $basisOf = []; // employee id => their wage sheet's basis
        $minimumWages = []; // employee id => the sheet's minimum wage per day

        foreach ($sheets as $i => $sheet) {
            $basis = $bases[$i];
            $wageSheet = $wageSheets[$i] !== null;
            if ($wageSheet) {
                // Each element's first column is the structure; the same headings later are the month's earnings.
                $present[$i] = $present[$i]->map(fn ($elementColumns) => $elementColumns->sortBy(fn ($column, $heading) => $sheet['positions'][$heading])->take(1));
            }

            foreach ($sheet['rows'] as $number => $row) {
                $where = $sheets->count() > 1 ? __(':sheet row :row', ['sheet' => $sheet['name'], 'row' => $number]) : __('Row :row', ['row' => $number]);
                // The employees end at the Total row; under it are invoice sums.
                if (str_contains(mb_strtolower($row[self::SR[0]].' '.$row[self::NAME[0]]), 'total')) {
                    break;
                }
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
                // In two sheets of the month (Sep 1–16 and 17–30), the later one; twice in one sheet is a mistake.
                if (($seenIn[$employee->id] ?? null) === $i) {
                    $errors[] = __(':where: employee code :code is in the sheet twice.', ['where' => $where, 'code' => $code]);

                    continue;
                }
                $seenIn[$employee->id] = $i;
                $salaries[$employee->id] = [];
                $minimumWage = (float) str_replace(',', '', $row[self::MINIMUM_WAGE[0]]);
                if ($basis) {
                    $basisOf[$employee->id] = $basis;
                    if ($minimumWage > 0) {
                        $minimumWages[$employee->id] = $minimumWage;
                    }
                }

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
                        // A bonus amount is kept as a %: of the minimum wage when the sheet has one (Amneal's advance
                        // bonus 43.52 on 522.50), otherwise of basic ("Bonus" 43.69 on a basic of 524.50): 8.33.
                        $base = $minimumWage > 0 ? $minimumWage
                            : (isset($salaries[$employee->id]['basic']) ? $salaries[$employee->id]['basic'][0] : self::amountFor($employee, 'basic'));
                        if ($amount > 0 && ! $base) {
                            $errors[] = __(':where: the bonus needs a Basic to work out its % of basic.', ['where' => $where]);

                            continue;
                        }
                        $amount = $amount > 0 ? round($amount / $base * 100, 2) : 0.0;
                    }
                    if ($element === 'bonus' && $amount > 100) {
                        $errors[] = __(':where: Bonus % ":value" must be a percentage of basic (up to 100).', ['where' => $where, 'value' => $row[$heading]]);
                    }

                    // A wage sheet's structure is per day.
                    $salaries[$employee->id][$element] = [$amount, $wageSheet ? 'daily' : $columns[$heading]['unit']];
                }
            }
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }
        if (! $salaries) {
            return back()->withErrors(['file' => __('None of the employee codes in the sheet belong to :company.', ['company' => $company->establishment_name])]);
        }

        // The company's salary basis follows its wage sheet (when all its sheets agree).
        $sheetBases = $bases->filter()->unique();
        $companyBasis = $sheetBases->count() === 1 ? $sheetBases->first() : null;

        $notes = array_values(array_filter([
            $skipped ? __('Read the latest month\'s sheet (:used); earlier months left out: :skipped.', ['used' => $sheets->pluck('name')->map(fn ($name) => trim($name))->implode(', '), 'skipped' => collect($skipped)->map(fn ($name) => trim($name))->implode(', ')]) : null,
            $companyBasis ? __('Read as a :basis wage sheet: :company is now paid :basis.', ['basis' => $companyBasis, 'company' => $company->establishment_name]) : null,
            $notFound ? __('Not employees of :company, so left out: :codes.', ['company' => $company->establishment_name, 'codes' => implode(', ', $notFound)]) : null,
            ($missing = $employees->count() - count($salaries)) > 0
                ? trans_choice('{1} 1 employee was not in the sheet and keeps their salary.|[2,*] :count employees were not in the sheet and keep their salary.', $missing, ['count' => $missing])
                : null,
        ]));

        DB::transaction(function () use ($salaries, $employees, $company, $companyBasis, $basisOf, $minimumWages) {
            if ($companyBasis) {
                PayrollSetting::updateOrCreate(['company_id' => $company->id], ['salary_basis' => $companyBasis]);
                Employee::where('company_id', $company->id)->where('follows_company_basis', true)
                    ->where('pay_frequency', '!=', $companyBasis)->update(['pay_frequency' => $companyBasis]);
            }

            foreach ($salaries as $id => $elements) {
                $employee = $employees->find($id);
                if (isset($basisOf[$id])) {
                    $employee->forceFill(['pay_frequency' => $basisOf[$id], 'follows_company_basis' => $basisOf[$id] === $companyBasis])->save();
                }
                // The designation's minimum wage (the wage register's bonus base), where none is set yet.
                if (isset($minimumWages[$id]) && $employee->position && blank($employee->position->minimum_wage)) {
                    $employee->position->update(['minimum_wage' => $minimumWages[$id]]);
                }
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
        $headings = [self::CODE, self::NAME, self::SR, self::MINIMUM_WAGE, self::DAYS_IN_MONTH, ...array_map(fn ($name) => [$name], self::ATTENDANCE)];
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

    /** A sheet name's month as yyyymm ("Sep 26(1-16)" → 202609, "OCTOBER 2026" → 202610), or null. */
    private static function monthOf(string $name): ?int
    {
        if (! preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?[\s\'-]*(\d{4}|\d{2})?(?!\d)/i', $name, $m)) {
            return null;
        }
        $month = array_search(strtolower($m[1]), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true) + 1;
        $year = ($m[2] ?? '') === '' ? (int) now()->format('Y') : (int) (strlen($m[2]) === 2 ? '20'.$m[2] : $m[2]);

        return $year * 100 + $month;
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
