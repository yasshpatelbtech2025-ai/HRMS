<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A tax invoice made at Finance › Invoice (App\Services\Finance\MasterInvoice): the customer, charges and tax in values. */
class FinanceInvoice extends Model
{
    use SoftDeletes;

    protected $fillable = ['format', 'company_id', 'invoice_no', 'invoice_date', 'customer', 'total', 'values', 'created_by', 'updated_by',
        'status', 'tds_rate', 'credit_note', 'received_on', 'received_amount', 'remarks', 'for_month'];

    /** Finance › Status Invoice. */
    public const STATUSES = ['Pending', 'Received', 'Partly received', 'Credit note', 'Cancelled'];

    protected $attributes = ['format' => 'master'];

    protected function casts(): array
    {
        return ['values' => 'array', 'invoice_date' => 'date', 'total' => 'decimal:2', 'received_on' => 'date', 'tds_rate' => 'decimal:2', 'credit_note' => 'decimal:2', 'received_amount' => 'decimal:2', 'for_month' => 'date'];
    }

    /**
     * The month the invoice is for (Finance › Expense Sheet): as set on it; else, as the firm's sheet counts them,
     * its date's month, or an earlier month its charges name most ("Labour Supply - Oct 26" raised in November is
     * October's). A month named after its date (next month's rent) doesn't move it, and an invoice naming a month
     * far from its date (a year's bonus, "April 25 to March 26") stays in its date's month.
     */
    public function serviceMonth(): ?\Carbon\CarbonImmutable
    {
        if ($this->for_month) {
            return \Carbon\CarbonImmutable::instance($this->for_month)->startOfMonth();
        }
        if (! $this->invoice_date) {
            return null;
        }
        $date = \Carbon\CarbonImmutable::instance($this->invoice_date)->startOfMonth();
        $text = collect($this->values['items'] ?? [])->merge($this->values['other_items'] ?? [])
            ->map(fn ($l) => ($l['description'] ?? '').' '.($l['detail'] ?? ''))->implode(' ');
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        preg_match_all('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?[\s\-\'\/]*(?:20)?(\d{2})\b/i', $text, $m, PREG_SET_ORDER);
        $named = collect($m)->map(fn ($x) => \Carbon\CarbonImmutable::create(2000 + (int) $x[2], $months[strtolower($x[1])], 1));
        if ($named->isEmpty() || $named->contains(fn ($n) => abs($n->diffInMonths($date, false)) > 3)) {
            return $date;
        }
        $earlier = $named->filter(fn ($n) => $n->lessThanOrEqualTo($date));
        if ($earlier->isEmpty()) {
            return $date;
        }
        // The month named most; on a tie, the later one.
        $counts = $earlier->countBy(fn ($n) => $n->format('Y-m'));

        return \Carbon\CarbonImmutable::parse($counts->sortKeysDesc()->sortDesc()->keys()->first().'-01');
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
