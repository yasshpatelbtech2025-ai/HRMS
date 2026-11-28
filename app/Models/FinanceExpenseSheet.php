<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A month's Finance › Expense Sheet: what was typed on it (App\Services\Finance\ExpenseSheet). */
class FinanceExpenseSheet extends Model
{
    protected $fillable = ['month', 'values', 'updated_by'];

    protected function casts(): array
    {
        return ['values' => 'array', 'month' => 'date'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
