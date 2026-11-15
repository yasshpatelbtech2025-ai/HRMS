<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One worker's payment in a bank file, exactly as it went to the bank.
 * live_payslip_id is the payslip while the file stands (unique: a salary is never in two
 * standing files) and null once the file is cancelled.
 */
#[Fillable([
    'bank_payment_id', 'payslip_id', 'employee_id', 'company_id', 'salary_sheet_id', 'serial', 'transaction_type', 'account_number',
    'amount', 'name', 'instruction_reference', 'narration', 'ifsc', 'bank_name', 'email', 'live_payslip_id',
])]
class BankPaymentLine extends Model
{
    protected function casts(): array
    {
        return ['account_number' => 'encrypted', 'amount' => 'decimal:2'];
    }

    public function bankPayment(): BelongsTo
    {
        return $this->belongsTo(BankPayment::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }
}
