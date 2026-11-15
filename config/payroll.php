<?php

return [
    // Payroll › Bank Transfer: HDFC needs an email for every worker; this is used when one has none.
    'bank_fallback_email' => env('BANK_FALLBACK_EMAIL', 'admin@srympex.com'),
];
