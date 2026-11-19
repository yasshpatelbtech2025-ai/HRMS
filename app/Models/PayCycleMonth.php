<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The pay cycle chosen for a company's month when its attendance was imported (see App\Support\PayCycle).
 */
#[Fillable(['company_id', 'month', 'start_day', 'user_id'])]
class PayCycleMonth extends Model
{
    protected function casts(): array
    {
        return ['month' => 'date', 'start_day' => 'integer'];
    }
}
