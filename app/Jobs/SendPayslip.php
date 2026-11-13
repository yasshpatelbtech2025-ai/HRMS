<?php

namespace App\Jobs;

use App\Mail\PayslipMail;
use App\Models\Payslip;
use App\Support\FirmMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Emails one payslip to the employee in the background and notes when and
 * to which address it went.
 */
class SendPayslip implements ShouldQueue
{
    use Queueable;

    /** A mail server hiccup gets two more tries, a minute apart. */
    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public Payslip $payslip) {}

    public function handle(): void
    {
        $payslip = $this->payslip;
        $email = trim((string) $payslip->employee?->email);
        if ($email === '') {
            return;
        }

        // From the payslips account when one is set (Company › Firm › Mail setup).
        Mail::mailer(FirmMail::mailer('payslips'))->to($email, $payslip->employee->full_name)->send(new PayslipMail($payslip));
        $payslip->forceFill(['emailed_at' => now(), 'emailed_to' => $email])->saveQuietly();
    }
}
