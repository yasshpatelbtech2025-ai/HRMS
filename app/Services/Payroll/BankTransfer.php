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
        $f['D'] = self::amount($line->amount); // exact; written as Excel shows it, e.g. 24011 or 26851.53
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

    /** Each data column's cell style in the template (the firm's own sheet, row 6 onwards). */
    private const STYLES = [
        'A' => 28, 'B' => 36, 'C' => 29, 'D' => 30, 'E' => 31, 'F' => 35, 'G' => 35, 'H' => 35, 'I' => 35, 'J' => 35, 'K' => 35, 'L' => 35,
        'M' => 33, 'N' => 33, 'O' => 33, 'P' => 33, 'Q' => 35, 'W' => 32, 'Y' => 34, 'Z' => 32, 'AB' => 37, 'AC' => 24,
    ];

    /**
     * The firm's own Excel sheet (resources/templates/hdfc-bank-file.xlsx, made from it): same
     * colours, fonts, borders, column widths, hidden columns, header rows 1-5, merged cells,
     * frozen panes and filter. Each payment is a row from 6 with the sheet's cell styles, the
     * email as a mail link, and column AC the same formula joining A..AB for Notepad.
     */
    public function xlsx(BankPayment $payment, string $path): void
    {
        $esc = fn (string $v) => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $text = fn (string $ref, string $col, string $v) => $v === ''
            ? '<c r="'.$ref.'" s="'.self::STYLES[$col].'"/>'
            : '<c r="'.$ref.'" s="'.self::STYLES[$col].'" t="inlineStr"><is><t xml:space="preserve">'.$esc($v).'</t></is></c>';

        $rows = '';
        $links = ['<hyperlink ref="AB5" r:id="rIdHdfc"/>'];
        $rels = ['<Relationship Id="rIdHdfc" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="mailto:email@hdfcbank.co.in" TargetMode="External"/>'];
        $last = 5;
        foreach ($payment->lines as $i => $line) {
            $r = $last = $i + 6;
            $fields = self::fields($line, $payment);
            $cells = '';
            foreach ($fields as $col => $value) {
                if (! isset(self::STYLES[$col])) {
                    continue; // R..V, X, AA: no cell in the firm's rows either
                }
                $cells .= $col === 'D'
                    ? '<c r="D'.$r.'" s="'.self::STYLES['D'].'"><v>'.$value.'</v></c>'
                    : $text($col.$r, $col, $value);
            }
            $formula = implode('&amp;","&amp;', array_map(fn ($c) => $c.$r, array_keys(self::COLUMNS)));
            $cells .= '<c r="AC'.$r.'" s="'.self::STYLES['AC'].'" t="str"><f>'.$formula.'</f><v>'.$esc(implode(',', $fields)).'</v></c>';
            $rows .= '<row r="'.$r.'" spans="1:29" x14ac:dyDescent="0.25">'.$cells.'</row>';
            $links[] = '<hyperlink ref="AB'.$r.'" r:id="rIdMail'.$r.'"/>';
            $rels[] = '<Relationship Id="rIdMail'.$r.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="mailto:'.$esc($line->email).'" TargetMode="External"/>';
        }

        $sheetName = $payment->payment_date->format('d-m-Y');
        $fill = [
            'xl/worksheets/sheet1.xml' => ['{{RANGE}}' => 'A1:AC'.$last, '{{ROWS}}' => $rows, '{{HYPERLINKS}}' => '<hyperlinks>'.implode('', $links).'</hyperlinks>'],
            'xl/worksheets/_rels/sheet1.xml.rels' => ['{{LINKS}}' => implode('', $rels)],
            'xl/workbook.xml' => ['{{SHEET}}' => $sheetName, '{{LAST}}' => (string) $last],
            'docProps/app.xml' => ['{{SHEET}}' => $sheetName],
            'docProps/core.xml' => ['{{MODIFIED}}' => now()->utc()->format('Y-m-d\TH:i:s\Z')],
        ];

        if (! copy(resource_path('templates/hdfc-bank-file.xlsx'), $path)) {
            throw new \RuntimeException('Could not copy the bank file template.');
        }
        $zip = new \ZipArchive;
        $zip->open($path);
        foreach ($fill as $part => $values) {
            $zip->addFromString($part, strtr($zip->getFromName($part), $values));
        }
        $zip->close();
    }

    /** An amount as Excel shows it in column AC (and so in the upload): 24011, 26851.53, 250000.1. */
    public static function amount(float|string $value): string
    {
        $text = number_format((float) $value, 2, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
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
