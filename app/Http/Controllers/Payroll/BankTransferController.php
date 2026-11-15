<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\BankPayment;
use App\Models\BankPaymentLine;
use App\Models\Company;
use App\Models\SalarySheet;
use App\Services\Payroll\BankTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payroll › Bank Transfer (admins): choose the month, payment date and companies, check every
 * worker, then make the HDFC salary file (Excel and upload text). History of files made, with
 * download and cancel.
 */
class BankTransferController extends Controller
{
    public function __construct(private BankTransfer $bank) {}

    public function index(Request $request): View
    {
        $month = $this->month($request);
        $sheets = SalarySheet::whereDate('month', $month)->withCount('payslips')->withSum('payslips', 'net_pay')->get()->keyBy('company_id');
        $paid = BankPaymentLine::whereNotNull('live_payslip_id')->whereIn('salary_sheet_id', $sheets->pluck('id'))
            ->selectRaw('salary_sheet_id, count(*) as n')->groupBy('salary_sheet_id')->pluck('n', 'salary_sheet_id');

        $companies = Company::orderBy('establishment_name')->get()->map(fn (Company $company) => [
            'company' => $company,
            'sheet' => $sheet = $sheets->get($company->id),
            'paid' => $sheet ? (int) ($paid[$sheet->id] ?? 0) : 0,
        ]);

        return view('payroll.bank.index', [
            'month' => $month,
            'date' => $request->query('date', today()->toDateString()),
            'companies' => $companies,
            'chosen' => (array) $request->query('companies', []),
            'payments' => BankPayment::with('maker')->latest('id')->paginate(15)->withQueryString(),
        ]);
    }

    public function check(Request $request): View|RedirectResponse
    {
        [$month, $date, $companies] = $this->choice($request);

        return view('payroll.bank.check', [
            'month' => $month, 'date' => $date, 'companies' => $companies,
            'test' => $request->boolean('test'),
            'check' => $this->bank->check($month, $companies, $date, $request->boolean('test')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$month, $date, $companies] = $this->choice($request);
        $request->validate([
            'payslips' => ['required', 'array'], 'payslips.*' => ['integer'],
            'total' => ['required', 'regex:/^\d+\.\d{2}$/'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => __('Tick the box to confirm the count and total before making the file.')]);

        try {
            $payment = $this->bank->make($month, $companies, $date, $request->input('payslips'), $request->input('total'), $request->user(), $request->boolean('test'));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['confirm' => __('Some of these salaries were put in another bank file a moment ago. Nothing was made: check again.')]);
        }

        return redirect()->route('payroll.bank.show', $payment)
            ->with('status', __($payment->is_test ? 'TEST bank file :ref made: :count payments, Rs. :total. Nothing was marked paid; do not upload it to pay salaries.' : 'Bank file :ref made: :count payments, Rs. :total. Download it below and upload the text file to HDFC.', ['ref' => $payment->reference, 'count' => $payment->line_count, 'total' => $payment->total]));
    }

    public function show(BankPayment $payment): View
    {
        $payment->load(['lines.company', 'lines.employee', 'maker', 'canceller']);

        return view('payroll.bank.show', ['payment' => $payment]);
    }

    public function download(BankPayment $payment, string $format): Response
    {
        $payment->load('lines');
        if ($format === 'txt') {
            return response($this->bank->text($payment), 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$payment->fileName().'.txt"',
            ]);
        }
        $path = \App\Support\TempFile::path('bank', '.xlsx');
        $this->bank->xlsx($payment, $path);

        return response()->download($path, $payment->fileName().'.xlsx')->deleteFileAfterSend();
    }

    public function cancel(Request $request, BankPayment $payment): RedirectResponse
    {
        abort_if($payment->isCancelled(), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => __('Write why the file is cancelled (e.g. "Bank rejected the upload").')]);
        $this->bank->cancel($payment, $request->user(), $data['reason']);

        return back()->with('status', __('Bank file :ref cancelled. Its salaries can be put in a new file.', ['ref' => $payment->reference]));
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = (string) $request->query('month', $request->input('month'));

        return preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : today()->toImmutable()->subMonthNoOverflow()->startOfMonth();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: Collection<int, Company>} */
    private function choice(Request $request): array
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'date' => ['required', 'date'],
            'companies' => ['required', 'array', 'min:1'], 'companies.*' => ['uuid'],
        ], [
            'companies.required' => __('Tick at least one company.'),
        ], ['month' => __('salary month'), 'date' => __('payment date')]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);
        $date = CarbonImmutable::parse($data['date'])->startOfDay();
        if ($date->lt($month)) {
            throw ValidationException::withMessages(['date' => __('The payment date cannot be before the salary month (:month).', ['month' => $month->format('F Y')])]);
        }
        $companies = Company::whereIn('uuid', $data['companies'])->get();
        if ($companies->count() !== count(array_unique($data['companies']))) {
            throw ValidationException::withMessages(['companies' => __('One of the companies was not found. Reload the page and try again.')]);
        }

        return [$month, $date, $companies];
    }
}
