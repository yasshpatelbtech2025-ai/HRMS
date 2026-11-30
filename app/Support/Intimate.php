<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\Intimation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Emails the director and the admins (every active login with that role and an email): approvals waiting
 * for them and intimations. Queued, and never in the way: if it cannot be queued, the action still goes through.
 */
class Intimate
{
    /** @param  list<string>  $lines */
    public static function approvers(string $subject, array $lines, ?string $url = null, ?string $action = null): void
    {
        try {
            $to = User::whereIn('role', ['director', 'admin'])->where('is_active', true)->whereNotNull('email')->where('email', '!=', '')->get();
            if ($to->isNotEmpty()) {
                Notification::send($to, new Intimation($subject, array_values(array_filter($lines)), $url, $action));
            }
        } catch (\Throwable $e) {
            Log::warning('Intimation not sent: '.$subject, ['error' => $e->getMessage()]);
        }
    }
}
