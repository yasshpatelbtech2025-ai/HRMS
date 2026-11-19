<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Professional tax for a month by the state the company's site is in (Company › State):
 *  - Madhya Pradesh (Vritti Kar Adhiniyam, 1995), as on the RPSPL and PepsiCo sheets: on the month's gross salary
 *    (earned Basic + HRA + Conveyance, without bonus, overtime or PH wages): below 18,750 nil; below 25,000 ₹125;
 *    below 33,334 ₹166 (₹174 in March, ₹2,000 a year); from 33,334 ₹208 (₹212 in March, ₹2,500 a year)
 *  - Maharashtra (State Tax on Professions, Trades, Callings and Employments Act, 1975, Schedule I entry 1): men up to
 *    7,500 nil, 7,501 to 10,000 ₹175, above 10,000 ₹200; women up to 25,000 nil, above 25,000 ₹200; the ₹200 is ₹300
 *    in February (₹2,500 a year)
 *  - Rajasthan: no professional tax
 *  - Gujarat, and anywhere else: ₹200 at 12,000 and above
 */
class ProfessionalTax
{
    public static function for(?string $state, float $gross, CarbonInterface $month, ?string $gender = null): float
    {
        $state = strtolower(trim((string) $state));
        $march = $month->month === 3;

        return match (true) {
            $state === 'rajasthan' => 0,
            self::isMadhyaPradesh($state) => match (true) {
                $gross < 18750 => 0,
                $gross < 25000 => 125,
                $gross < 33334 => $march ? 174 : 166,
                default => $march ? 212 : 208,
            },
            $state === 'maharashtra' => match (true) {
                strtolower((string) $gender) === 'female' ? $gross <= 25000 : $gross <= 7500 => 0,
                $gross <= 10000 => 175,
                default => $month->month === 2 ? 300 : 200,
            },
            default => $gross >= 12000 ? 200 : 0,
        };
    }

    /** Madhya Pradesh's slabs are on gross salary without bonus; elsewhere bonus counts. */
    public static function isMadhyaPradesh(?string $state): bool
    {
        return in_array(strtolower(trim((string) $state)), ['madhya pradesh', 'mp', 'm.p.'], true);
    }
}
