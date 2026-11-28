<?php

namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Collection;

/**
 * The company an invoice is for, read from what is billed: the customer's name as in Company › Company;
 * else the only company with the customer's GST number; else, among the companies sharing that GST
 * (TOESL and WWSS sites bill one Thermax GST), the only one whose site is named in the ship-to or charges.
 * Null when it can't be told: the company is then chosen on the invoice.
 */
class InvoiceCompany
{
    /** Words that don't tell one site from another. */
    private const COMMON = ['wwss', 'wws', 'toesl', 'direct', 'limited', 'ltd', 'private', 'pvt', 'india', 'industries', 'industry',
        'boiler', 'utility', 'plant', 'site', 'onsite', 'energy', 'solutions', 'chemicals', 'corporation', 'company',
        // places in every address of a region
        'gujarat', 'vadodara', 'ahmedabad', 'bharuch', 'rajasthan', 'madhya', 'pradesh'];

    /** @param  Collection<int, Company>  $companies */
    public static function guess(array $values, Collection $companies): ?Company
    {
        $key = fn (?string $v) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $v));
        $name = $key($values['bill_name'] ?? '');
        if ($name !== '' && $byName = $companies->first(fn (Company $c) => $key($c->establishment_name) === $name)) {
            return $byName;
        }

        $gst = strtoupper(trim((string) ($values['bill_gst'] ?? '')));
        $sameGst = $gst === '' ? collect() : $companies->filter(fn (Company $c) => strtoupper(trim((string) $c->gst_no)) === $gst)->values();
        if ($sameGst->count() === 1) {
            return $sameGst->first();
        }

        $ship = is_array($values['ship_to'] ?? null) ? implode(' ', $values['ship_to']) : (string) ($values['ship_to'] ?? '');
        $text = ' '.preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($ship.' '.collect($values['items'] ?? [])->pluck('description')->implode(' '))).' ';
        // The customer's own name (Thermax, on every WWSS ship-to) tells no site apart.
        $customer = preg_split('/[^a-z0-9]+/', mb_strtolower((string) ($values['bill_name'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $named = $sameGst->filter(function (Company $c) use ($text, $customer) {
            $words = array_diff(preg_split('/[^a-z0-9]+/', mb_strtolower($c->establishment_name), -1, PREG_SPLIT_NO_EMPTY), self::COMMON, $customer);

            return collect($words)->contains(fn ($w) => mb_strlen($w) >= 4 && str_contains($text, " {$w} "));
        });

        return $named->count() === 1 ? $named->first() : null;
    }
}
