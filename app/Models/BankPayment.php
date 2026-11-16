<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One salary bank file sent to HDFC (Finance › Bank Transfer). Not tied to one company:
 * a file can pay several clients' workers. Cancelling it frees its salaries to be paid again.
 */
#[Fillable(['reference', 'is_test', 'month', 'payment_date', 'line_count', 'total', 'made_by', 'cancelled_at', 'cancelled_by', 'cancel_reason'])]
class BankPayment extends Model
{
    use Auditable, HasUuids;

    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'month' => 'date', 'payment_date' => 'date', 'total' => 'decimal:2', 'cancelled_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankPaymentLine::class)->orderBy('serial');
    }

    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'made_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** File name without extension, e.g. "HDFC-salary-SEP26-20261005-1". */
    public function fileName(): string
    {
        return ($this->is_test ? 'TEST-' : '').'HDFC-salary-'.strtoupper($this->month->format('My')).'-'.$this->payment_date->format('Ymd').'-'.$this->id;
    }
}
