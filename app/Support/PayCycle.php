<?php

namespace App\Support;

use App\Models\PayrollSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A company's attendance and pay cycle (Configs › Payroll › Pay cycle): the calendar month, or
 * 21st–20th or 26th–25th. A cycle belongs to the month it ends in: October 2026 on 26–25 is
 * 26 Sep – 25 Oct. Attendance, the salary and what follows from it use these dates.
 */
class PayCycle
{
    public const STARTS = [1 => '1st to month end (calendar month)', 21 => '21st to 20th', 23 => '23rd to 22nd', 26 => '26th to 25th'];

    /** The day the company's cycle starts (one small query; read fresh, so a change shows at once, also to the queue). */
    public static function startDay(?int $companyId): int
    {
        if (! $companyId) {
            return 1;
        }

        return (int) (PayrollSetting::where('company_id', $companyId)->value('cycle_start_day') ?: 1);
    }

    /**
     * The first and last day of the cycle for a month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(?int $companyId, CarbonInterface $month): array
    {
        return self::rangeFor(self::startDay($companyId), $month);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function rangeFor(int $start, CarbonInterface $month): array
    {
        $month = CarbonImmutable::instance($month)->startOfMonth();
        if ($start <= 1) {
            return [$month, $month->endOfMonth()->startOfDay()];
        }

        return [$month->subMonthNoOverflow()->setDay($start), $month->setDay($start - 1)];
    }

    /** The salary month a day falls in. */
    public static function monthOf(?int $companyId, CarbonInterface $date): CarbonImmutable
    {
        $date = CarbonImmutable::instance($date);
        $start = self::startDay($companyId);

        return $start > 1 && $date->day >= $start ? $date->startOfMonth()->addMonthNoOverflow() : $date->startOfMonth();
    }

    /** "October 2026", or "October 2026 (26 Sep – 25 Oct 2026)" on a cycle. */
    public static function label(?int $companyId, CarbonInterface $month): string
    {
        if (self::startDay($companyId) === 1) {
            return $month->format('F Y');
        }
        [$from, $to] = self::range($companyId, $month);

        return $month->format('F Y').' ('.$from->format('d M').' – '.$to->format('d M Y').')';
    }
}
