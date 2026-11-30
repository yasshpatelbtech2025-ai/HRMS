<?php

namespace App\Http\Controllers\Payroll;

use App\Rules\AccessibleCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Services\Payroll\SalaryGenerator;
use App\Services\Payroll\WageSheet;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

        $sheet = $result['sheet'];
        \App\Support\Intimate::approvers(
            __('Salary for approval: :company — :month', ['company' => $company->establishment_name, 'month' => $sheet->month->format('F Y')]),
            [
                __(':user generated the :month salary of :company for :count employee(s).', ['user' => $request->user()->name, 'month' => $sheet->month->format('F Y'), 'company' => $company->establishment_name, 'count' => $sheet->payslips()->count()]),
                __('Total net pay: ₹:net', ['net' => number_format((float) $sheet->payslips()->sum('net_pay'), 2)]),
                $result['skipped'] ? __('Not included (no salary structure): :names', ['names' => implode(', ', $result['skipped'])]) : null,
                __('It is waiting for approval by the director or an admin.'),
            ],
            route('payroll.approval', $sheet), __('Review and approve'),
        );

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
        \App\Support\Intimate::approvers(
            __('Salary approved: :company — :month', ['company' => $sheet->company->establishment_name, 'month' => $sheet->month->format('F Y')]),
            [__(':user approved the :month salary of :company.', ['user' => $request->user()->name, 'month' => $sheet->month->format('F Y'), 'company' => $sheet->company->establishment_name])],
            route('payroll.approval', $sheet), __('View the salary'),
        );

        return back()->with('status', __('Salary approved.'));
    }

    public function unapprove(SalarySheet $sheet): RedirectResponse
    {
        abort_unless($sheet->isApproved(), 404);
        if ($reference = \App\Services\Payroll\BankTransfer::locks($sheet)) {
            return back()->with('error', __('This salary is in bank file :ref, so its approval cannot be undone. Cancel the bank file first (Finance › Bank Transfer).', ['ref' => $reference]));
        }
        $this->generator->unapprove($sheet);
        \App\Support\Intimate::approvers(
            __('Salary approval undone: :company — :month', ['company' => $sheet->company->establishment_name, 'month' => $sheet->month->format('F Y')]),
            [__(':user undid the approval of the :month salary of :company. It is waiting for approval again.', ['user' => auth()->user()?->name, 'month' => $sheet->month->format('F Y'), 'company' => $sheet->company->establishment_name])],
            route('payroll.approval', $sheet), __('Review and approve'),
        );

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

    public function destroy(Request $request, SalarySheet $sheet): RedirectResponse
    {
        if ($sheet->isApproved()) {
            // An approved salary with an error: only the director may delete it, as deleting it undoes the approval
            // (config access.director_strict), which is first, so its advance recoveries and loan installments are
            // reversed; not once it is in a bank file.
            if (! $request->user()->isDirector()) {
                return back()->with('error', __('An approved salary can be deleted only by the director, who alone can undo its approval.'));
            }
            if ($reference = \App\Services\Payroll\BankTransfer::locks($sheet)) {
                return back()->with('error', __('This salary is in bank file :ref, so it cannot be deleted. Cancel the bank file first (Finance › Bank Transfer).', ['ref' => $reference]));
            }
            $this->generator->unapprove($sheet);
        }

        $sheet->delete();
        \App\Support\Intimate::approvers(
            __('Salary deleted: :company — :month', ['company' => $sheet->company->establishment_name, 'month' => $sheet->month->format('F Y')]),
            [__(':user deleted the :month salary of :company.', ['user' => $request->user()->name, 'month' => $sheet->month->format('F Y'), 'company' => $sheet->company->establishment_name])],
            route('payroll.index'), __('Open Salary Generate'),
        );

        return redirect()->route('payroll.index')->with('status', __('Salary sheet deleted.'));
    }

    public function export(Request $request, SalarySheet $sheet): StreamedResponse
    {
        // Srympex's "Salary Generate" format.
        return \App\Services\Payroll\SalaryStatement::download($sheet, $request->query('format') === 'csv' ? 'csv' : 'xlsx');
    }

    /**
     * The month as the Form 17 wage sheet (Excel) sent to the site.
     */
    public function wageSheet(SalarySheet $sheet): StreamedResponse
    {
        return WageSheet::download($sheet);
    }

    /**
     * The month in the "Salary Generate" format, as on the download.
     *
     * @return array{columns: array<string, array>, rows: Collection<int, array>, totals: array<string, float>}
     */
    private function chart(SalarySheet $sheet): array
    {
        return \App\Services\Payroll\SalaryStatement::for($sheet);
    }
}
