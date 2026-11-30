<?php

namespace App\Mail;

use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An employee's own wage slip and forms from Compliance › Print forms, as PDF attachments (sent by SendComplianceForms).
 */
class ComplianceFormsMail extends Mailable
{
    /** @param  list<array{name: string, pdf: string, title: string}>  $files */
    public function __construct(public string $title, public array $files) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.compliance-forms');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn ($file) => Attachment::fromData(fn () => $file['pdf'], $file['name'])->withMime('application/pdf'), $this->files);
    }
}
