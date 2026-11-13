<?php

namespace App\Notifications;

use App\Models\JoiningForm;
use App\Support\FirmMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emailed to every active login when a new employee sends the joining form,
 * so someone reviews it in Employee › New joiners.
 */
class NewJoinerSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public JoiningForm $form) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $pending = JoiningForm::pending()->count();

        return (new MailMessage)
            ->mailer(FirmMail::mailer('joiners'))
            ->subject(__('New joiner: :name', ['name' => $this->form->full_name]))
            ->line(__(':name has filled in the joining form and is waiting for approval.', ['name' => $this->form->full_name]))
            ->line(__('Phone: :phone · Email: :email', ['phone' => $this->form->phone, 'email' => $this->form->email]))
            ->action(__('Review new joiners'), route('employees.joiners'))
            ->line(trans_choice('{1} 1 new joiner is waiting for approval.|[2,*] :count new joiners are waiting for approval.', $pending, ['count' => $pending]));
    }
}
