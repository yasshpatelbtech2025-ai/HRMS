<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A day's attendance as marked on the Form 16 attendance sheet, which
 * decides the day instead of punches.
 */
#[Fillable(['company_id', 'employee_id', 'work_date', 'code', 'holiday_worked', 'ot_hours', 'file_name'])]
class AttendanceDay extends Model
{
    use BelongsToCompany;

    /**
     * Sheet code => the day's status. SL and PL count as present days on the
     * sheet, so they are paid leave; 2PH is a holiday worked.
     */
    public const CODES = [
        'P' => 'P', 'H' => 'HD', 'A' => 'A', 'WO' => 'WO', 'PH' => 'PH', '2PH' => 'P',
        'EL' => 'LEAVE', 'L' => 'LEAVE', 'SL' => 'LEAVE', 'PL' => 'LEAVE',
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
}
