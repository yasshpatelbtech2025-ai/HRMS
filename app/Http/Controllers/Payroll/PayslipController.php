<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Controller;
use App\Jobs\SendPayslip;
use App\Models\Company;
use App\Models\Payslip;
use App\Services\Payroll\PayslipPdf;
use App\Services\Payroll\SalaryGenerator;
use App\Support\Activity;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Payroll › Manage Employee Salary: generated payslips by month, each
 * viewable, printable and (until approved) regenerable; downloaded as PDFs
 * (one, or a month in a ZIP) and emailed to the employees once approved.
 */
class PayslipController extends Controller
{
    use ListsRecords;

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $payslips = $this->filtered($request)->paginate($perPage = $this->perPage($request))->withQueryString();
        $companies = Company::query()->orderBy('establishment_name')->get();
        $company = $this->company($request);

        return view('payroll.salaries', compact('payslips', 'perPage', 'month', 'companies', 'company'));
    }

    public function export(Request $request, string $format): StreamedResponse
    {
        return TableExport::download($format, 'employee-salary'.($this->month($request) ? '-'.$this->month($request) : ''),
            ['Sl', 'Company name', 'Employee name', 'Salary month', 'Total salary'],
            $this->filtered($request)->get()->map(fn (Payslip $p, int $i) => [
                $i + 1, $p->company->label, $p->employee->full_name, $p->month->format('Y-m'), number_format((float) $p->net_pay, 2, '.', ''),
            ]),
            'Employee salary'.($this->month($request) ? ' — '.$this->month($request) : ''),
        );
    }

    private function filtered(Request $request): Builder
    {
        $month = $this->month($request);

        return Payslip::with(['employee', 'company.parent', 'sheet'])
            ->when($month, fn ($q) => $q->whereDate('month', $month.'-01'))
            ->when($this->company($request), fn ($q, Company $company) => $q->whereBelongsTo($company))
            ->tap(fn (Builder $q) => $this->search($q, $request, ['employee.first_name', 'employee.last_name', 'employee.employee_code']))
            ->tap(fn (Builder $q) => $this->sort($q, $request, ['employee' => $this->byEmployeeName('payslips'), 'month' => 'month', 'total' => 'net_pay'],
                fn (Builder $q) => $q->orderByDesc('month')->orderBy('company_id')->orderBy('employee_id')));
    }

    private function month(Request $request): ?string
    {
        $month = $request->query('salary_month');

        return is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) ? $month : null;
    }

    private function company(Request $request): ?Company
    {
        $uuid = $request->input('company');

        return is_string($uuid) && Str::isUuid($uuid) ? Company::where('uuid', $uuid)->first() : null;
    }

    public function show(Request $request, Payslip $payslip): View
    {
        $payslip->load(['employee.position', 'employee.subDepartment', 'employee.department', 'company', 'sheet']);

        return view('payroll.payslip', ['payslip' => $payslip, 'print' => $request->boolean('print')]);
    }

    public function regenerate(Payslip $payslip, SalaryGenerator $generator): RedirectResponse
    {
        $fresh = $generator->regenerate($payslip);

        return redirect()->route('payroll.payslips.show', $fresh)->with('status', __('Payslip regenerated.'));
    }

    public function pdf(Payslip $payslip, PayslipPdf $pdf): Response
    {
        return response($pdf->render($payslip), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($payslip).'"',
        ]);
    }

    /**
     * Every payslip of the filtered month as PDFs in one ZIP, a folder per company.
     */
    public function download(Request $request, PayslipPdf $pdf): BinaryFileResponse|RedirectResponse
    {
        if (! $this->month($request)) {
            return back()->with('error', __('Pick a salary month first.'));
        }
        $payslips = $this->filtered($request)->get();
        if ($payslips->isEmpty()) {
            return back()->with('error', __('No payslips to download for this month.'));
        }

        @set_time_limit(600);
        $path = \App\Support\TempFile::path('payslips', '.zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $folders = $payslips->pluck('company_id')->unique()->count() > 1;
        foreach ($payslips as $payslip) {
            $folder = $folders ? Str::slug($payslip->company->establishment_name).'/' : '';
            $zip->addFromString($folder.$pdf->filename($payslip), $pdf->render($payslip));
        }
        $zip->close();

        $name = 'payslips-'.$this->month($request).($this->company($request) ? '-'.Str::slug($this->company($request)->establishment_name) : '').'.zip';
        Activity::record('exported', description: "{$name} ({$payslips->count()} payslips)");

        return response()->download($path, $name, ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function email(Payslip $payslip): RedirectResponse
    {
        return back()->with(...$this->send(collect([$payslip->load('employee', 'sheet')])));
    }

    /**
     * Emails every approved payslip of the filtered month to its employee.
     */
    public function emailAll(Request $request): RedirectResponse
    {
        if (! $this->month($request)) {
            return back()->with('error', __('Pick a salary month first.'));
        }

        return back()->with(...$this->send($this->filtered($request)->get()));
    }

    /**
     * Queues the approved payslips that have an employee email; says what was sent and what was not.
     *
     * @param  Collection<int, Payslip>  $payslips
     * @return array{0: string, 1: string}
     */
    private function send(Collection $payslips): array
    {
        [$approved, $draft] = $payslips->partition(fn (Payslip $p) => $p->sheet->isApproved());
        [$sendable, $noEmail] = $approved->partition(fn (Payslip $p) => filled(trim((string) $p->employee->email)));

        $sendable->each(fn (Payslip $p) => SendPayslip::dispatch($p));
        if ($sendable->isNotEmpty()) {
            Activity::record('emailed', description: trans_choice('{1} 1 payslip|[2,*] :count payslips', $sendable->count(), ['count' => $sendable->count()]).' — '.$sendable->first()->month->format('Y-m'), companyId: $sendable->pluck('company_id')->unique()->count() === 1 ? $sendable->first()->company_id : null);
        }

        $notes = array_filter([
            $draft->isNotEmpty() ? trans_choice('{1} 1 not sent: the salary is not approved yet.|[2,*] :count not sent: the salary is not approved yet.', $draft->count(), ['count' => $draft->count()]) : null,
            $noEmail->isNotEmpty() ? __(':count not sent, no email on the employee: :names.', ['count' => $noEmail->count(), 'names' => $noEmail->map(fn ($p) => $p->employee->full_name)->implode(', ')]) : null,
        ]);

        if ($sendable->isEmpty()) {
            return ['error', implode(' ', $notes) ?: __('No payslips to email.')];
        }

        $sent = $sendable->count() === 1
            ? __('Emailing the payslip to :email.', ['email' => trim($sendable->first()->employee->email)])
            : __('Emailing :count payslips.', ['count' => $sendable->count()]);

        return ['status', trim($sent.' '.implode(' ', $notes))];
    }
}
