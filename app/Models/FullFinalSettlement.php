<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An employee's Full & Final sheet as last saved (App\Support\FullAndFinal). */
class FullFinalSettlement extends Model
{
    protected $fillable = ['employee_id', 'values', 'net_payable', 'updated_by'];

    protected function casts(): array
    {
        return ['values' => 'array', 'net_payable' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
