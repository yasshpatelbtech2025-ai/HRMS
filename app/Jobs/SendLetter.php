<?php

namespace App\Jobs;

use App\Mail\LetterMail;
use App\Models\Employee;
use App\Services\LetterPdf;
use App\Support\Activity;
use App\Support\FirmMail;
use App\Support\Letters;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a letter from Employee › Letters as a PDF, from the firm's Letters mail account
 * (Firm › Firm details › Mail setup) or the main one, and notes it in the activity log.
 */
class SendLetter implements ShouldQueue
{
    use Queueable;

    /** A mail server hiccup gets two more tries, a minute apart. */
    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 300;

    /**
     * @param  array{letter: string, language: string, values: array, employee_id: ?int, blank: bool, letterhead: bool, stamp: bool, edits: list<string>}  $letter
     */
    public function __construct(public array $letter, public array|string $to, public ?string $subject, public ?string $note, public ?int $userId) {}

    public function handle(LetterPdf $pdf): void
    {
        $employee = $this->letter['employee_id'] ? Employee::withoutGlobalScopes()->find($this->letter['employee_id']) : null;
        $title = Letters::LETTERS[$this->letter['letter']]['title'] ?? 'Letter';
        $subject = filled($this->subject) ? $this->subject : trim($title.($employee ? ' — '.$employee->full_name : ''));

        Mail::mailer(FirmMail::mailer('letters'))->to($this->to)->send(new LetterMail(
            $subject, $this->note, $pdf->render($this->letter), LetterPdf::filename($this->letter['letter'], $employee),
        ));

        Activity::record('emailed', $employee, "Emailed the {$title} to ".implode(', ', (array) $this->to), userId: $this->userId);
    }
}
