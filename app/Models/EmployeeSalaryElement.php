<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One element of an employee's salary structure. Monthly is the amount for a
 * month; daily is the same for one day (monthly ÷ 26 working days), what a
 * daily-rate employee is paid per day worked. Bonus holds a % in monthly.
 */
#[Fillable(['element', 'daily', 'monthly', 'yearly'])]
class EmployeeSalaryElement extends Model
{
    /** Working days in a month: daily × 26 = monthly. */
    public const WORKING_DAYS = 26;

    protected static function booted(): void
    {
        // Saved with only one of the amounts, the other follows it: daily from monthly (salary
        // revisions, imports), monthly and yearly from daily.
        static::saving(function (self $element) {
            if (! $element->isDirty('daily')) {
                $element->daily = self::hasDailyAmount($element->element) ? round((float) $element->monthly / self::WORKING_DAYS, 4) : 0;
            } elseif (! $element->isDirty('monthly')) {
                $element->monthly = round((float) $element->daily * self::WORKING_DAYS, 2);
                $element->yearly = $element->isDirty('yearly') ? $element->yearly : round((float) $element->monthly * 12, 2);
            }
        });
    }

    /** Gross elements are paid per day to daily-rate staff; bonus (a %) and deductions are not. */
    public static function hasDailyAmount(string $element): bool
    {
        return $element !== 'bonus' && array_key_exists($element, config('employee.gross_elements'));
    }

    protected function casts(): array
    {
        return ['daily' => 'decimal:4', 'monthly' => 'decimal:2', 'yearly' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
