<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Professional tax for a month by the state the company's site is in (Company › State):
 *  - Madhya Pradesh (Vritti Kar Adhiniyam, 1995), on monthly gross: up to 18,750 nil; 18,751–25,000 ₹125;
 *    25,001–33,333 ₹166 (₹174 in March, ₹2,000 a year); above 33,333 ₹208 (₹212 in March, ₹2,500 a year)
 *  - Rajasthan: no professional tax
 *  - Gujarat, and anywhere else: ₹200 at 12,000 and above
 */
class ProfessionalTax
{
    public static function for(?string $state, float $gross, CarbonInterface $month): float
    {
        $state = strtolower(trim((string) $state));
        $march = $month->month === 3;

        return match (true) {
            $state === 'rajasthan' => 0,
            in_array($state, ['madhya pradesh', 'mp'], true) => match (true) {
                $gross <= 18750 => 0,
                $gross <= 25000 => 125,
                $gross <= 33333 => $march ? 174 : 166,
                default => $march ? 212 : 208,
            },
            default => $gross >= 12000 ? 200 : 0,
        };
    }
}
