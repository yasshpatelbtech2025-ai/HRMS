<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A day's attendance as marked on the Form 16 attendance sheet, which
 * decides the day instead of punches.
 */
#[Fillable(['company_id', 'employee_id', 'work_date', 'code', 'holiday_worked', 'ot_hours', 'file_name', 'marked_by'])]
class AttendanceDay extends Model
{
    use BelongsToCompany;

    /**
     * Sheet code => the day's status. SL and PL count as present days on the
     * sheet, so they are paid leave; 2PH is a holiday worked; CO is a paid
     * compensatory off.
     */
    public const CODES = [
        'P' => 'P', 'H' => 'HD', 'A' => 'A', 'WO' => 'WO', 'PH' => 'PH', '2PH' => 'P',
        'EL' => 'LEAVE', 'L' => 'LEAVE', 'SL' => 'LEAVE', 'PL' => 'LEAVE', 'CO' => 'COFF',
    ];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'holiday_worked' => 'boolean', 'ot_hours' => 'float'];
    }

    public function status(): string
    {
        return self::CODES[$this->code];
    }

    public function worksHoliday(): bool
    {
        return $this->holiday_worked || $this->code === '2PH';
    }

    /** The site manager who marked the day on the site attendance app (null: from a sheet). */
    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
