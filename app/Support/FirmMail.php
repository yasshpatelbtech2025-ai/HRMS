<?php

namespace App\Support;

/**
 * Which mailer sends a kind of mail (Firm::MAIL_PURPOSES): its own, set up
 * from Company › Firm › Mail setup, or the default one when there is none.
 */
class FirmMail
{
    public static function mailer(string $purpose): ?string
    {
        return config("mail.mailers.{$purpose}") ? $purpose : null;
    }
}
