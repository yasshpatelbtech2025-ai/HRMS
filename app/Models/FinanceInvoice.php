<?php

namespace App\Models;

use App\Services\Finance\InvoiceFormats;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An invoice made on one of the clients' own formats (Finance › Invoice, config/finance_invoices.php). */
class FinanceInvoice extends Model
{
    use SoftDeletes;

    protected $fillable = ['format', 'invoice_no', 'invoice_date', 'customer', 'total', 'values', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['values' => 'array', 'invoice_date' => 'date', 'total' => 'decimal:2'];
    }

    /** Its format (normalised), or null when the format is no longer in the config. */
    public function formatSpec(): ?array
    {
        return InvoiceFormats::find($this->format);
    }

    public function formatName(): string
    {
        return $this->formatSpec()['name'] ?? $this->format;
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
