<?php

namespace App\Http\Controllers\Payroll;

use App\Rules\AccessibleEmployee;
use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\SalaryAdjustment;
use App\Models\SalarySheet;
use App\Support\SheetImport;
use App\Support\TableExport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll › Salary adjustments: one-off earnings and deductions for an
 * employee's month (arrears, canteen, penalties…), added one at a time or
 * uploaded for a whole site (a canteen sheet: one amount per employee).
 */
class SalaryAdjustmentController extends Controller
{
    use ListsRecords;

    private const CODE = ['Employee Code', 'EMP Code', 'Emp No', 'Employee No', 'Emp ID', 'Employee ID', 'Card No', 'Token No', 'Code'];

    private const NAME = ['Employee Name', 'Name', 'Full Name'];

    private const AMOUNT = ['Amount', 'Deduction', 'Deduction Amount', 'Canteen', 'Canteen Deduction', 'Canteen Amount', 'Canteen Charges', 'Total', 'Total Amount', 'Net Amount', 'Earning'];

    public function index(Request $request): View
    {
        return view('payroll.adjustments', [
            'stats' => [
                'count' => SalaryAdjustment::count(),
                'earnings' => (float) SalaryAdjustment::where('type', 'earning')->sum('amount'),
                'deductions' => (float) SalaryAdjustment::where('type', 'deduction')->sum('amount'),
            ],
            'adjustments' => $this->filtered($request)->paginate($perPage = $this->perPage($request))->withQueryString(),
            'perPage' => $perPage,
            'companies' => Company::orderBy('establishment_name')->get(),
            'employees' => Employee::current()->orderBy('company_id')->orderBy('employee_code')->get(),
            'titles' => collect(SalaryAdjustment::TITLES)->merge(SalaryAdjustment::distinct()->pluck('title'))->unique(fn ($t) => mb_strtolower($t))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        SalaryAdjustment::create($this->validated($request));

        return back()->with('status', __('Salary adjustment added.'));
    }

    /** The company's current employees with a blank Amount, to fill in and upload. */
    public function template(Request $request): StreamedResponse
    {
        $company = Company::find($request->integer('company'));

        return SheetImport::template(($company ? Str::slug($company->establishment_name).'-' : '').'salary-adjustments.xlsx',
            [self::CODE[0], self::NAME[0], self::AMOUNT[0]],
            $company ? Employee::current()->where('company_id', $company->id)->orderBy('employee_code')->get()
                ->map(fn (Employee $e) => [$e->employee_code, $e->full_name, ''])->all() : [],
        );
    }

    /**
     * A sheet of one amount per employee (found by employee code) for a
     * company's month, all under one title. A blank or 0 amount is skipped,
     * as is a row with no code (a totals row). The month's earlier
     * adjustments with that title and type for the company are replaced, so
     * a corrected sheet can be uploaded again. Nothing is saved unless every
     * row is valid.
     */
    public function upload(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'salary_month' => ['required', 'date_format:Y-m'],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(SalaryAdjustment::TYPES))],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')], ['salary_month' => 'salary month', 'type' => 'adjustment type']);

        $company = Company::find($data['company_id']);
        if (! $company) {
            return back()->withErrors(['company_id' => __('Select a company.')])->withInput();
        }

        $file = $request->file('file');
        $rows = SheetImport::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', [self::CODE, self::NAME, self::AMOUNT]);
        if ($rows === []) {
            return back()->withErrors(['file' => __('The file has no rows. The heading row needs "Employee Code" and "Amount" columns.')])->withInput();
        }

        $employees = Employee::where('company_id', $company->id)->get();
        $byCode = $employees->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code));
        // Excel drops leading zeros: "7" is "0007".
        $byNumber = $employees->filter(fn (Employee $e) => ctype_digit((string) $e->employee_code))->keyBy(fn (Employee $e) => ltrim($e->employee_code, '0'));

        $errors = [];
        $amounts = []; // employee id => amount
        foreach ($rows as $line => $row) {
            $code = trim($row[self::CODE[0]]);
            $text = str_replace([',', '₹', ' '], '', $row[self::AMOUNT[0]]);
            if ($code === '') {
                continue;
            }
            $employee = $byCode[mb_strtolower($code)] ?? (ctype_digit($code) ? $byNumber[ltrim($code, '0')] ?? null : null);
            if (! $employee) {
                $errors[] = __('Row :row: no employee with code :code in :company.', ['row' => $line, 'code' => $code, 'company' => $company->establishment_name]);

                continue;
            }
            if ($text === '' || (is_numeric($text) && (float) $text == 0)) {
                continue;
            }
            if (! is_numeric($text) || (float) $text < 0 || (float) $text > 9999999999) {
                $errors[] = __('Row :row (:code): the amount ":amount" is not a number above 0.', ['row' => $line, 'code' => $code, 'amount' => $row[self::AMOUNT[0]]]);

                continue;
            }
            if (isset($amounts[$employee->id])) {
                $errors[] = __('Row :row: :code is in the sheet more than once.', ['row' => $line, 'code' => $code]);

                continue;
            }
            $amounts[$employee->id] = round((float) $text, 2);
        }

        if ($errors) {
            return back()->with('import_errors', $errors)->withInput();
        }
        if ($amounts === []) {
            return back()->withErrors(['file' => __('The sheet has no amounts.')])->withInput();
        }

        $month = $data['salary_month'].'-01';
        $title = trim($data['title']);
        $replaced = DB::transaction(function () use ($company, $month, $title, $data, $amounts) {
            $earlier = SalaryAdjustment::where('company_id', $company->id)->whereDate('salary_month', $month)
                ->where('type', $data['type'])->whereRaw('lower(title) = ?', [mb_strtolower($title)])->get();
            $earlier->each->delete();
            foreach ($amounts as $employeeId => $amount) {
                SalaryAdjustment::create(['company_id' => $company->id, 'employee_id' => $employeeId, 'title' => $title, 'amount' => $amount, 'salary_month' => $month, 'type' => $data['type']]);
            }

            return $earlier->count();
        });

        $status = trans_choice('{1} :title for 1 employee of :company uploaded (₹:total).|[2,*] :title for :count employees of :company uploaded (₹:total).', count($amounts), [
            'title' => $title, 'count' => count($amounts), 'company' => $company->establishment_name, 'total' => number_format(array_sum($amounts), 2),
        ]);
        if ($replaced) {
            $status .= ' '.trans_choice('{1} It replaced 1 earlier :title entry for the month.|[2,*] It replaced :count earlier :title entries for the month.', $replaced, ['count' => $replaced, 'title' => $title]);
        }
        if (SalarySheet::where('company_id', $company->id)->whereDate('month', $month)->exists()) {
            $status .= ' '.__('The salary for :month is already generated: regenerate it to apply these.', ['month' => Carbon::parse($month)->format('M Y')]);
        }

        return redirect()->route('payroll.adjustments', ['search' => $title])->with('status', $status);
    }

    public function update(Request $request, SalaryAdjustment $adjustment): RedirectResponse
    {
        $adjustment->update($this->validated($request));

        return back()->with('status', __('Salary adjustment updated.'));
    }

    public function destroy(SalaryAdjustment $adjustment): RedirectResponse
    {
        $adjustment->delete();

        return $this->deleted($adjustment, __('Salary adjustment deleted.'));
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        return TableExport::download($format, 'salary-adjustments',
            ['Sl', 'Employee name', 'Title', 'Amount', 'Salary month', 'Adjustment type'],
            $this->filtered($request)->get()->map(fn (SalaryAdjustment $a, int $i) => [
                $i + 1, $a->employee->full_name, $a->title, $a->amount, $a->salary_month->format('Y-m'), SalaryAdjustment::TYPES[$a->type],
            ]),
        );
    }

    private function filtered(Request $request): Builder
    {
        return SalaryAdjustment::with('employee')
            ->tap(fn (Builder $q) => $this->search($q, $request, ['title', 'employee.first_name', 'employee.last_name', 'employee.employee_code']))
            ->tap(fn (Builder $q) => $this->sort($q, $request, ['employee' => $this->byEmployeeName('salary_adjustments'), 'title' => 'title', 'amount' => 'amount', 'month' => 'salary_month'],
                fn (Builder $q) => $q->latest('salary_month')->latest('id')));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'employee' => ['required', 'uuid', new AccessibleEmployee('uuid'), Rule::exists('employees', 'uuid')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'salary_month' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::in(array_keys(SalaryAdjustment::TYPES))],
        ], [], ['salary_month' => 'salary month', 'type' => 'adjustment type']);

        $employee = Employee::where('uuid', $data['employee'])->firstOrFail();

        return [
            'company_id' => $employee->company_id, 'employee_id' => $employee->id, 'title' => trim($data['title']),
            'amount' => $data['amount'], 'salary_month' => $data['salary_month'].'-01', 'type' => $data['type'],
        ];
    }
}
