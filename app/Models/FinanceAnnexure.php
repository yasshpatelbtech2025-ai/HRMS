<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An annexure made at Finance › Annexure (App\Services\Finance\Annexure): its rows, extra lines and service charge in values. */
class FinanceAnnexure extends Model
{
    use SoftDeletes;

    protected $fillable = ['company_id', 'finance_invoice_id', 'month', 'title', 'type', 'site', 'values', 'total', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['values' => 'array', 'month' => 'date', 'total' => 'decimal:2'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(FinanceInvoice::class, 'finance_invoice_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
