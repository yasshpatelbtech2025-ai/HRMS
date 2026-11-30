<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * An email to the director and the admins (App\Support\Intimate): something waits for their approval
 * (a generated salary, a bank account change, …) or is for their information (a salary approved, …).
 */
class Intimation extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $lines */
    public function __construct(public string $subject, public array $lines, public ?string $url = null, public ?string $action = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)->greeting(__('Hello :name,', ['name' => $notifiable->name]));
        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $this->url ? $mail->action($this->action ?? __('Open in the HRMS'), $this->url) : $mail;
    }
}
