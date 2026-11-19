<?php

namespace App\Support;

use App\Models\PayCycleMonth;
use App\Models\PayrollSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A company's attendance and pay cycle: the calendar month, or a cycle starting on any day up to the 28th,
 * such as 21st–20th or 26th–25th. A cycle belongs to the month it ends in: October 2026 on 26–25 is
 * 26 Sep – 25 Oct. Attendance, the salary and what follows from it use these dates.
 *
 * The cycle is chosen when a month's attendance is imported (Attendance › Import Attendance) and holds for
 * that month and the months after it until another is chosen; months before the first choice keep the
 * company's earlier setting (payroll_settings.cycle_start_day), else the calendar month.
 */
class PayCycle
{
    /** The latest a cycle can start: every month has a 28th, so 28th–27th works in February too. */
    public const LAST_START = 28;

    /**
     * Every cycle a company can choose, by the day it starts: 1 => "1st to month end (calendar month)", 26 => "26th to 25th"…
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $nth = fn (int $d) => $d.(in_array($d % 100, [11, 12, 13], true) ? 'th' : ([1 => 'st', 2 => 'nd', 3 => 'rd'][$d % 10] ?? 'th'));
        $options = [1 => '1st to month end (calendar month)'];
        foreach (range(2, self::LAST_START) as $day) {
            $options[$day] = $nth($day).' to '.$nth($day - 1);
        }

        return $options;
    }

    /**
     * The day the company's cycle starts for a month: the cycle chosen for it or for the latest month before it,
     * else the earlier setting. Without a month, the latest chosen. Read fresh, so a change shows at once, also to the queue.
     */
    public static function startDay(?int $companyId, ?CarbonInterface $month = null): int
    {
        if (! $companyId) {
            return 1;
        }
        $chosen = PayCycleMonth::where('company_id', $companyId)
            ->when($month, fn ($q) => $q->whereDate('month', '<=', CarbonImmutable::instance($month)->startOfMonth()->toDateString()))
            ->orderByDesc('month')->value('start_day');

        return (int) ($chosen ?: PayrollSetting::where('company_id', $companyId)->value('cycle_start_day') ?: 1);
    }

    /**
     * startDay() for many companies at once (the import form's choice for each company).
     *
     * @param  iterable<int>  $companyIds
     * @return array<int, int>
     */
    public static function startDays(iterable $companyIds, CarbonInterface $month): array
    {
        $ids = collect($companyIds)->map(fn ($id) => (int) $id)->all();
        // Ordered by month, so the latest on or before the month is the one kept for each company.
        $chosen = PayCycleMonth::whereIn('company_id', $ids)->whereDate('month', '<=', CarbonImmutable::instance($month)->startOfMonth()->toDateString())
            ->orderBy('month')->get(['company_id', 'start_day'])->pluck('start_day', 'company_id');
        $settings = PayrollSetting::whereIn('company_id', $ids)->pluck('cycle_start_day', 'company_id');

        return collect($ids)->mapWithKeys(fn ($id) => [$id => (int) (($chosen[$id] ?? null) ?: (($settings[$id] ?? null) ?: 1))])->all();
    }

    /** Keep the cycle chosen for a month; the months after it follow until another is chosen. */
    public static function choose(int $companyId, CarbonInterface $month, int $startDay, ?int $userId = null): void
    {
        $month = CarbonImmutable::instance($month)->startOfMonth();
        // Found by the date alone: the date cast stores a time with it on some databases.
        $chosen = PayCycleMonth::where('company_id', $companyId)->whereDate('month', $month->toDateString())->first()
            ?? new PayCycleMonth(['company_id' => $companyId, 'month' => $month]);
        $chosen->fill(['start_day' => $startDay, 'user_id' => $userId])->save();
    }

    /**
     * The first and last day of the cycle for a month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function range(?int $companyId, CarbonInterface $month): array
    {
        return self::rangeFor(self::startDay($companyId, $month), $month);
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
        $next = CarbonImmutable::instance($date)->startOfMonth()->addMonthNoOverflow();

        return self::monthFor(self::startDay($companyId, $next), $date);
    }

    /** The salary month a day falls in, on a cycle starting on $start. */
    public static function monthFor(int $start, CarbonInterface $date): CarbonImmutable
    {
        $date = CarbonImmutable::instance($date);

        return $start > 1 && $date->day >= $start ? $date->startOfMonth()->addMonthNoOverflow() : $date->startOfMonth();
    }

    /** "October 2026", or "October 2026 (26 Sep – 25 Oct 2026)" on a cycle. */
    public static function label(?int $companyId, CarbonInterface $month): string
    {
        $start = self::startDay($companyId, $month);
        if ($start === 1) {
            return $month->format('F Y');
        }
        [$from, $to] = self::rangeFor($start, $month);

        return $month->format('F Y').' ('.$from->format('d M').' – '.$to->format('d M Y').')';
    }
}
