<?php

namespace App\Mail;

use App\Models\Payslip;
use App\Services\Payroll\PayslipPdf;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An employee's payslip for a month, as a PDF attachment (sent by SendPayslip).
 */
class PayslipMail extends Mailable
{
    public function __construct(public Payslip $payslip) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Pay slip for :month — :company', [
            'month' => $this->payslip->month->format('F Y'), 'company' => $this->payslip->company->establishment_name,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.payslip');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $pdf = app(PayslipPdf::class);

        return [Attachment::fromData(fn () => $pdf->render($this->payslip), $pdf->filename($this->payslip))->withMime('application/pdf')];
    }
}
