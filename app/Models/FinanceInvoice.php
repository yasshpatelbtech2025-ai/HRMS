<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A tax invoice made at Finance › Invoice (App\Services\Finance\MasterInvoice): the customer, charges and tax in values. */
class FinanceInvoice extends Model
{
    use SoftDeletes;

    protected $fillable = ['format', 'company_id', 'invoice_no', 'invoice_date', 'customer', 'total', 'values', 'created_by', 'updated_by'];

    protected $attributes = ['format' => 'master'];

    protected function casts(): array
    {
        return ['values' => 'array', 'invoice_date' => 'date', 'total' => 'decimal:2'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
