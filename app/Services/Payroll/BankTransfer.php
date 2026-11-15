<?php

namespace App\Services\Payroll;

use App\Models\BankPayment;
use App\Models\BankPaymentLine;
use App\Models\Company;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The HDFC bulk-payment ("RBI format") salary file: 28 comma-separated fields per worker,
 * A Transaction type … AB Beneficiary email, as in the firm's sheet.
 *
 * Only approved salaries go in. Each worker is checked first; a worker with a problem
 * (no or bad account, IFSC or bank name, nothing to pay, an account shared with another
 * worker, already in a standing file) is left out and listed. The amount is the payslip's
 * net pay exactly, paise included. Once made, each line is kept as it went to the bank
 * and the salary is locked until the file is cancelled.
 */
class BankTransfer
{
    /** Columns A..AB of the bank format. */
    public const COLUMNS = [
        'A' => 'Transaction Type  NEFT/RTGS', 'B' => 'Beneficiary Code', 'C' => 'Beneficiary Account Number', 'D' => 'Instrument Amount',
        'E' => 'Beneficiary Name                         Do Not Use Special Characters', 'F' => 'BLANK', 'G' => 'BLANK',
        'H' => 'Bene Address 1', 'I' => 'Bene Address 2', 'J' => 'Bene Address 3', 'K' => 'Bene Address 4', 'L' => 'Bene Address 5',
        'M' => 'Instruction Reference Number', 'N' => 'Customer Reference Number', 'O' => 'Payment details 1', 'P' => 'Payment details 2',
        'Q' => 'Payment details 3', 'R' => 'Payment details 4', 'S' => 'Payment details 5', 'T' => 'Payment details 6', 'U' => 'Payment details 7',
        'V' => 'BLANK', 'W' => 'Transaction Date', 'X' => 'BLANK', 'Y' => 'IFSC Code', 'Z' => 'Bene Bank Name', 'AA' => 'Bene Bank Branch Name',
        'AB' => 'Beneficiary email id',
    ];

    /** Rows 2-5 of the firm's sheet: data type, length, mandatory, example. */
    private const GUIDE = [
        ['A', 'A', 'A', 'N', 'C', '', '', 'A', 'A', 'A', 'A', 'A', 'C', 'C', 'C', 'C', 'C', 'C', 'C', 'C', 'C', '', 'D', '', 'N', 'A', 'A', 'A'],
        ['1', '13', '25', '20 (17.2)', '40', '', '', '70', '70', '70', '70', '20', '20', '20', '30', '30', '30', '30', '30', '30', '30', '', '10', '', '15', '40', '40', '100'],
        ['Mandatory', 'Mandatory', 'Mandatory', 'Mandatory', 'Mandatory', '', '', 'Optional', 'Optional', 'Optional', 'Optional', 'Optional', 'Optional', 'Mandatory', 'Optional', 'Optional', 'Optional', 'Optional', 'Optional', 'Optional', 'Optional', '', 'Mandatory', '', 'Mandatory', 'Mandatory', 'Optional', 'Mandatory'],
        ['I = HDFC to HDFC N = NEFT               R = RTGS            M= IMPS', 'Write Serial Number 1,2,3,4 ', '9999999999999', '1500.59', 'Srympex Staffing Pvt Ltd       ', '', '', '26 A Properties', 'Chandivali', 'Off Saki Vihar Road', 'Andheri', 'Pin 400072', '123456789', 'Payment Details / Narration', '', '', '', '', '', '', '', '', 'In DD/MM/YYYY Format  26/03/2020', '', 'HDFC0000001', 'HDFC BANK LTD', 'Swastik Universsal', 'email@hdfcbank.co.in'],
    ];

    /** NEFT above this goes as RTGS (Rs. 2 lakh is RTGS's minimum). */
    public const RTGS_FROM = 200000;

    /**
     * Every worker of the chosen companies' approved salaries for the month, checked.
     *
     * @param  Collection<int, Company>  $companies
     * @return array{lines: list<array>, left_out: list<array>, problems: list<string>, total: string, count: int}
     */
    public function check(CarbonImmutable $month, Collection $companies, CarbonImmutable $paymentDate, bool $test = false): array
    {
        $month = $month->startOfMonth();
        $lines = [];
        $leftOut = [];
        $problems = [];
        $live = BankPaymentLine::whereNotNull('live_payslip_id')->with('bankPayment:id,reference')->get()->keyBy('live_payslip_id');

        foreach ($companies->sortBy('establishment_name') as $company) {
            $sheet = SalarySheet::where('company_id', $company->id)->whereDate('month', $month)->first();
            if (! $sheet) {
                $problems[] = __(':company: no salary generated for :month.', ['company' => $company->establishment_name, 'month' => $month->format('F Y')]);
                continue;
            }
            // A test file may use a salary not approved yet (nothing is paid or locked by it).
            if (! $sheet->isApproved() && ! $test) {
                $problems[] = __(':company: the :month salary is not approved yet. Approve it in Salary Generate first.', ['company' => $company->establishment_name, 'month' => $month->format('F Y')]);
                continue;
            }
            $code = self::narrationCode($company);
            if ($code === null) {
                $problems[] = __(':company has no bank narration code. Add it on the company (e.g. HINDALCO), then check again.', ['company' => $company->establishment_name]);
                continue;
            }
            $narration = $code.'SAL'.strtoupper($month->format('M')).$month->format('y');

            $payslips = Payslip::where('salary_sheet_id', $sheet->id)
                ->with(['employee' => fn ($q) => $q->withTrashed()])
                ->get()
                ->sortBy(fn (Payslip $p) => $p->employee?->employee_code);

            foreach ($payslips as $payslip) {
                $line = $this->line($payslip, $company, $sheet, $narration, $paymentDate);
                if ($paid = $live->get($payslip->id)) {
                    $line['errors'][] = __('Already paid in bank file :ref.', ['ref' => $paid->bankPayment->reference]);
                }
                $line['errors'] ? $leftOut[] = $line : $lines[] = $line;
            }
        }

        // Two workers with one account: neither is paid until it is sorted out.
        // (Keys made strings again: PHP turns an all-digit account into a number key.)
        $shared = array_map('strval', collect($lines)->groupBy('account')->filter(fn ($g) => $g->count() > 1)->keys()->all());
        if ($shared) {
            foreach ($lines as $i => $line) {
                if (in_array($line['account'], $shared, true)) {
                    $line['errors'][] = __('This account number is also given for another worker in this file.');
                    $leftOut[] = $line;
                    unset($lines[$i]);
                }
            }
            $lines = array_values($lines);
        }

        foreach ($lines as $i => &$line) {
            $line['serial'] = $i + 1;
        }
        unset($line);

        return [
            'lines' => $lines,
            'left_out' => $leftOut,
            'problems' => $problems,
            'total' => self::sum(array_column($lines, 'amount')),
            'count' => count($lines),
        ];
    }

    /** One worker's line, with what stops it being paid (errors) and what was tidied (notes). */
    private function line(Payslip $payslip, Company $company, SalarySheet $sheet, string $narration, CarbonImmutable $paymentDate): array
    {
        $employee = $payslip->employee;
        $errors = [];
        $notes = [];

        $amount = number_format((float) $payslip->net_pay, 2, '.', '');
        if (bccomp($amount, '0', 2) <= 0) {
            $errors[] = __('Net pay is :amount: nothing to pay.', ['amount' => $amount]);
        }

        $rawAccount = (string) $employee?->account_number;
        $account = preg_replace('/\s+/', '', $rawAccount);
        if ($account === '') {
            $errors[] = __('No bank account number.');
        } elseif (! preg_match('/^\d{6,18}$/', $account)) {
            $errors[] = __('The account number ":account" is not 6 to 18 digits.', ['account' => $account]);
        } elseif ($account !== $rawAccount) {
            $notes[] = __('Spaces taken out of the account number.');
        }

        $ifsc = strtoupper(preg_replace('/[\s\x{00A0}]+/u', '', (string) $employee?->ifsc_code));
        if ($ifsc === '') {
            $errors[] = __('No IFSC code.');
        } elseif (! preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $ifsc)) {
            $errors[] = __('The IFSC ":ifsc" is not valid (4 letters, 0, then 6 letters or digits).', ['ifsc' => $ifsc]);
        }

        $bank = self::clean((string) $employee?->bank_name, 40, '&-');
        if ($bank === '') {
            $errors[] = __('No bank name.');
        }

        $name = self::clean((string) $employee?->full_name, 40);
        if ($name === '') {
            $errors[] = __('No name.');
        } elseif ($name !== trim(preg_replace('/\s+/', ' ', (string) $employee?->full_name))) {
            $notes[] = __('Name sent as ":name" (no special characters, at most 40 letters).', ['name' => $name]);
        }

        $email = trim((string) $employee?->email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100 || str_contains($email, ',')) {
            $notes[] = $email === '' ? __('No email, so :fallback is used.', ['fallback' => config('payroll.bank_fallback_email')]) : __('Email ":email" is not valid, so :fallback is used.', ['email' => $email, 'fallback' => config('payroll.bank_fallback_email')]);
            $email = config('payroll.bank_fallback_email');
        }

        if ($employee?->trashed()) {
            $notes[] = __('This employee has been deleted from the HRMS.');
        }

        return [
            'payslip_id' => $payslip->id,
            'employee_id' => $employee?->id,
            'company_id' => $company->id,
            'salary_sheet_id' => $sheet->id,
            'company' => $company->establishment_name,
            'code' => $employee?->employee_code,
            'type' => str_starts_with($ifsc, 'HDFC') ? 'I' : (bccomp($amount, (string) self::RTGS_FROM, 2) >= 0 ? 'R' : 'N'),
            'account' => $account,
            'amount' => $amount,
            'name' => $name,
            // The given name's first word in capitals, e.g. SATISHKUMAR for "Thakor SatishKumar".
            'instruction' => self::clean(strtok(trim((string) ($employee?->middle_name ?: $employee?->last_name ?: $employee?->first_name)).' ', ' '), 20, '', true),
            'narration' => $narration,
            'date' => $paymentDate->format('d/m/Y'),
            'ifsc' => $ifsc,
            'bank' => strtoupper($bank),
            'email' => $email,
            'errors' => $errors,
            'notes' => $notes,
        ];
    }

    /**
     * Makes the file from what was checked. Checks again first: if anything changed since
     * (who is in it or the total), nothing is made.
     *
     * @param  list<int>  $payslipIds  the payslips shown when checking
     */
    public function make(CarbonImmutable $month, Collection $companies, CarbonImmutable $paymentDate, array $payslipIds, string $total, User $user, bool $test = false): BankPayment
    {
        return DB::transaction(function () use ($month, $companies, $paymentDate, $payslipIds, $total, $user, $test) {
            $check = $this->check($month, $companies, $paymentDate, $test);
            $ids = array_column($check['lines'], 'payslip_id');
            sort($ids);
            sort($payslipIds);
            if ($ids !== array_map('intval', $payslipIds) || bccomp($check['total'], $total, 2) !== 0) {
                throw ValidationException::withMessages(['confirm' => __('The salaries changed since you checked (who is paid or the total). Nothing was made: check again.')]);
            }
            if (! $check['lines']) {
                throw ValidationException::withMessages(['confirm' => __('There is nobody to pay.')]);
            }

            $prefix = ($test ? 'TEST-' : 'BT-').$paymentDate->format('Ymd').'-';
            $sameDay = BankPayment::where('reference', 'like', $prefix.'%')->count();
            $payment = BankPayment::create([
                'reference' => $prefix.($sameDay + 1), 'is_test' => $test,
                'month' => $month->startOfMonth(), 'payment_date' => $paymentDate, 'line_count' => $check['count'], 'total' => $check['total'], 'made_by' => $user->id,
            ]);
            foreach ($check['lines'] as $line) {
                BankPaymentLine::create([
                    'bank_payment_id' => $payment->id, 'payslip_id' => $line['payslip_id'], 'live_payslip_id' => $test ? null : $line['payslip_id'],
                    'employee_id' => $line['employee_id'], 'company_id' => $line['company_id'], 'salary_sheet_id' => $line['salary_sheet_id'],
                    'serial' => $line['serial'], 'transaction_type' => $line['type'], 'account_number' => $line['account'], 'amount' => $line['amount'],
                    'name' => $line['name'], 'instruction_reference' => $line['instruction'] ?: null, 'narration' => $line['narration'],
                    'ifsc' => $line['ifsc'], 'bank_name' => $line['bank'], 'email' => $line['email'],
                ]);
            }
            if (! $test) {
                SalarySheet::whereIn('id', array_unique(array_column($check['lines'], 'salary_sheet_id')))->update(['paid_date' => $paymentDate->toDateString()]);
            }
            Activity::record('generated', $payment, __(($test ? 'Test bank file' : 'Bank file').' :ref: :count payments, Rs. :total', ['ref' => $payment->reference, 'count' => $payment->line_count, 'total' => $payment->total]));

            return $payment;
        });
    }

    /** Cancels a file: its salaries can be paid again, and lose their paid date if nothing else pays them. */
    public function cancel(BankPayment $payment, User $user, string $reason): void
    {
        DB::transaction(function () use ($payment, $user, $reason) {
            $sheets = $payment->lines()->pluck('salary_sheet_id')->unique();
            $payment->lines()->update(['live_payslip_id' => null]);
            $payment->update(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
            // A test file never set a paid date, so it never clears one.
            foreach ($payment->is_test ? [] : $sheets as $sheetId) {
                if (! BankPaymentLine::where('salary_sheet_id', $sheetId)->whereNotNull('live_payslip_id')->exists()) {
                    SalarySheet::whereKey($sheetId)->update(['paid_date' => null]);
                }
            }
            Activity::record('updated', $payment, __('Bank file :ref cancelled: :reason', ['ref' => $payment->reference, 'reason' => $reason]));
        });
    }

    /** Whether a salary sheet has workers in a standing bank file (then it cannot be unapproved). */
    public static function locks(SalarySheet $sheet): ?string
    {
        return BankPaymentLine::where('salary_sheet_id', $sheet->id)->whereNotNull('live_payslip_id')->with('bankPayment:id,reference')->first()?->bankPayment->reference;
    }

    /** The 28 fields (A..AB) of a line made into a file. */
    public static function fields(BankPaymentLine $line, BankPayment $payment): array
    {
        $f = array_fill_keys(array_keys(self::COLUMNS), '');
        $f['A'] = $line->transaction_type;
        $f['B'] = (string) $line->serial;
        $f['C'] = $line->account_number;
        $f['D'] = number_format((float) $line->amount, 2, '.', '');
        $f['E'] = $line->name;
        $f['M'] = (string) $line->instruction_reference;
        $f['N'] = $f['O'] = $f['P'] = $line->narration;
        $f['W'] = $payment->payment_date->format('d/m/Y');
        $f['Y'] = $line->ifsc;
        $f['Z'] = $line->bank_name;
        $f['AB'] = $line->email;

        return $f;
    }

    /** The upload file: one line per worker, fields A..AB separated by commas, nothing else. */
    public function text(BankPayment $payment): string
    {
        return $payment->lines->map(fn ($line) => implode(',', self::fields($line, $payment)))->implode("\r\n")."\r\n";
    }

    /** The firm's Excel layout: guide rows 1-5, the payments, and column AC with each upload line. */
    public function xlsx(BankPayment $payment, string $path): void
    {
        // OpenSpout's own working files too: not C:\Windows\TEMP.
        $options = new Options(tempFolder: \App\Support\TempFile::folder());
        foreach ([1 => 9.6, 2 => 13.3, 3 => 23.9, 4 => 13.1, 5 => 35.9, 13 => 18.9, 14 => 26.7, 15 => 27, 16 => 27, 23 => 11.6, 25 => 15.1, 26 => 23.4, 28 => 40.1, 29 => 120] as $col => $width) {
            $options->setColumnWidth($width, $col);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($payment->payment_date->format('d-m-Y'));
        $head = (new Style)->withFontBold(true)->withShouldWrapText(true);
        $text = (new Style)->withFormat('@');
        $money = (new Style)->withFormat('0.00');

        $writer->addRow(Row::fromValuesWithStyle([...array_values(self::COLUMNS), 'Open Notepad and Copy Below Data'], $head));
        foreach (self::GUIDE as $guide) {
            $writer->addRow(Row::fromValues($guide));
        }
        foreach ($payment->lines as $i => $line) {
            $r = $i + 6;
            $cells = [];
            foreach (self::fields($line, $payment) as $col => $value) {
                // Amounts are numbers (exact, 2 decimals); everything else is text, so long
                // account numbers keep every digit and never turn into 1.2E+13.
                $cells[] = $col === 'D' ? Cell::fromValue((float) $value, $money) : Cell::fromValue($value, $text);
            }
            $cells[] = Cell::fromValue('='.implode('&","&', array_map(fn ($c) => $c === 'D' ? "TEXT(D{$r},\"0.00\")" : "{$c}{$r}", array_keys(self::COLUMNS))), $text);
            $writer->addRow(new Row($cells));
        }
        $writer->close();
    }

    /** The company's code for the narration (letters and digits, up to 12), or null when not set. */
    public static function narrationCode(Company $company): ?string
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $company->bank_narration_code));

        return $code === '' ? null : substr($code, 0, 12);
    }

    /** Letters, digits and spaces only (plus any $keep), single spaces, at most $max characters. */
    private static function clean(string $value, int $max, string $keep = '', bool $squash = false): string
    {
        $value = str_replace("\u{00A0}", ' ', $value);
        $value = preg_replace('/[^A-Za-z0-9 '.preg_quote($keep, '/').']+/', ' ', $value);
        $value = trim(preg_replace('/\s+/', $squash ? '' : ' ', $value));

        if ($squash) {
            return strtoupper(substr($value, 0, $max));
        }
        // Too long: cut at the last whole word that fits ("... COOPERATIVE BANK", not "... BANK LIMIT").
        if (strlen($value) > $max) {
            $cut = substr($value, 0, $max + 1);
            $value = str_contains($cut, ' ') ? substr($cut, 0, strrpos($cut, ' ')) : substr($value, 0, $max);
        }

        return rtrim($value);
    }

    /** Exact sum of 2-decimal amounts (no floating point). */
    public static function sum(array $amounts): string
    {
        return array_reduce($amounts, fn ($carry, $a) => bcadd($carry, (string) $a, 2), '0.00');
    }
}
