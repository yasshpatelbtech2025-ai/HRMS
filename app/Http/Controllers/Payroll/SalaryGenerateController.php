<?php

namespace App\Http\Controllers\Payroll;

use App\Rules\AccessibleCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Services\Payroll\SalaryChart;
use App\Services\Payroll\SalaryGenerator;
use App\Services\Payroll\WageSheet;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll › Salary Generate: generate a company's salary for a month, then
 * review it on the salary chart, approve it and record the paid date.
 */
class SalaryGenerateController extends Controller
{
    public function __construct(private SalaryGenerator $generator) {}

    public function index(): View
    {
        return view('payroll.generate', [
            'stats' => [
                'sheets' => SalarySheet::count(),
                'waiting' => SalarySheet::where('status', '!=', 'approved')->count(),
                'approved' => SalarySheet::where('status', 'approved')->count(),
                'unpaid' => SalarySheet::where('status', 'approved')->whereNull('paid_date')->count(),
            ],
            'companies' => Company::with('parent')->orderBy('establishment_name')->get(),
            // Employees whose payable days are entered here; the form shows those of the chosen company and month.
            'fixedDaysEmployees' => Employee::where('pay_frequency', 'monthly')->where('monthly_salary_calculation', 'fixed_payable_days')
                ->orderBy('employee_code')->get()
                ->map(fn (Employee $e) => [
                    'id' => $e->id, 'company' => $e->company_id, 'name' => $e->employee_code.' · '.$e->full_name,
                    'from' => $e->date_of_joining?->format('Y-m'), 'until' => $e->separation_date?->format('Y-m-d'),
                ]),
            'sheets' => SalarySheet::with(['company.parent', 'generator', 'approver'])->withCount('payslips')
                ->orderByDesc('month')->orderByDesc('generated_at')->paginate(25),
        ]);
    }

    public function exportList(string $format): StreamedResponse
    {
        return TableExport::download($format, 'salary-list',
            ['Sl', 'Company name', 'Salary name', 'Generate date', 'Generate by', 'Status', 'Approved date', 'Approved by', 'Paid date'],
            SalarySheet::with(['company.parent', 'generator', 'approver'])->orderByDesc('month')->orderByDesc('generated_at')->get()
                ->map(fn (SalarySheet $s, int $i) => [
                    $i + 1, $s->company->label, $s->month->format('Y-m'), $s->generated_at->format('d-m-Y'), $s->generator?->name,
                    $s->isApproved() ? 'Approved' : 'Not approved', $s->approved_at?->format('d-m-Y'), $s->approver?->name, $s->paid_date?->format('d-m-Y'),
                ]),
            'Salary list',
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'salary_month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
            'payable_days' => ['nullable', 'array'],
            'payable_days.*' => ['nullable', 'numeric', 'min:0', 'max:31'],
        ], ['salary_month.before_or_equal' => __('Salary can only be generated for this month or earlier.')], ['company_id' => 'company', 'salary_month' => 'salary month', 'payable_days.*' => 'payable days']);

        $company = Company::findOrFail($data['company_id']);
        $result = $this->generator->generate($company, CarbonImmutable::createFromFormat('!Y-m', $data['salary_month']), $request->user(), $data['payable_days'] ?? []);

        $redirect = redirect()->route('payroll.approval', $result['sheet'])->with('status', __(':month salary generated for :count employee(s) of :company.', [
            'month' => $data['salary_month'], 'count' => $result['sheet']->payslips()->count(), 'company' => $company->establishment_name,
        ]));

        return $result['skipped']
            ? $redirect->with('error', __('No salary structure, so not included: :names', ['names' => implode(', ', $result['skipped'])]))
            : $redirect;
    }

    /**
     * "Salary Approval": the salary chart with approve / undo approval.
     */
    public function approval(SalarySheet $sheet): View
    {
        return view('payroll.chart', ['sheet' => $sheet, 'chart' => $this->chart($sheet), 'approval' => true]);
    }

    /**
     * "Employee Salary Chart": every employee's figures for the month.
     */
    public function chartPage(SalarySheet $sheet): View
    {
        return view('payroll.chart', ['sheet' => $sheet, 'chart' => $this->chart($sheet), 'approval' => false]);
    }

    public function approve(Request $request, SalarySheet $sheet): RedirectResponse
    {
        abort_if($sheet->isApproved(), 404);
        $this->generator->approve($sheet, $request->user());

        return back()->with('status', __('Salary approved.'));
    }

    public function unapprove(SalarySheet $sheet): RedirectResponse
    {
        abort_unless($sheet->isApproved(), 404);
        if ($reference = \App\Services\Payroll\BankTransfer::locks($sheet)) {
            return back()->with('error', __('This salary is in bank file :ref, so its approval cannot be undone. Cancel the bank file first (Finance › Bank Transfer).', ['ref' => $reference]));
        }
        $this->generator->unapprove($sheet);

        return back()->with('status', __('Approval undone; advance recoveries and loan installments reversed.'));
    }

    public function paidDate(Request $request, SalarySheet $sheet): RedirectResponse
    {
        if (! $sheet->isApproved()) {
            return back()->with('error', __('Approve the salary before adding its paid date.'));
        }

        $data = $request->validate(['paid_date' => ['required', 'date', 'after_or_equal:'.$sheet->month->toDateString()]], [], ['paid_date' => 'paid date']);
        $sheet->update($data);

        return back()->with('status', __('Paid date saved.'));
    }

    public function destroy(SalarySheet $sheet): RedirectResponse
    {
        if ($sheet->isApproved()) {
            return back()->with('error', __('An approved salary cannot be deleted. Undo the approval first.'));
        }

        $sheet->delete();

        return redirect()->route('payroll.index')->with('status', __('Salary sheet deleted.'));
    }

    public function export(Request $request, SalarySheet $sheet): StreamedResponse
    {
        $chart = $this->chart($sheet);
        $headings = ['Sl', 'Employee id', 'Employee name', 'Paid days', 'LOP', 'OT hrs', ...$chart['earnings'], 'Gross', ...$chart['deductions'], 'Total deductions', 'Net pay', ...$chart['employer']];
        $line = fn (array $row) => [
            $row['paid_days'], $row['lop'], $row['ot'],
            ...array_map(fn ($l) => $row['earnings'][$l] ?? 0, $chart['earnings']), $row['gross'],
            ...array_map(fn ($l) => $row['deductions'][$l] ?? 0, $chart['deductions']), $row['total_deductions'], $row['net'],
            ...array_map(fn ($l) => $row['employer'][$l] ?? 0, $chart['employer']),
        ];

        return TableExport::download($request->query('format') === 'csv' ? 'csv' : 'xlsx', 'salary-'.$sheet->month->format('Y-m').'-'.Str::slug($sheet->company->establishment_name), $headings,
            $chart['rows']->values()->map(fn ($row, $i) => [$i + 1, $row['code'], $row['name'], ...$line($row)])
                ->push(['', '', __('Total'), ...$line($chart['totals'])]),
        );
    }

    /**
     * The month as the Form 17 wage sheet (Excel) sent to the site.
     */
    public function wageSheet(SalarySheet $sheet): StreamedResponse
    {
        return WageSheet::download($sheet);
    }

    /**
     * @return array{earnings: list<string>, deductions: list<string>, employer: list<string>, rows: Collection<int, array>, totals: array}
     */
    private function chart(SalarySheet $sheet): array
    {
        return SalaryChart::for($sheet);
    }
}
