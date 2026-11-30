<?php

namespace App\Models;

use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Employees › Bank account changes. The salary goes to the employee's bank account, so a new account number
 * or IFSC entered by anyone but the director is held here: the employee keeps the account they had, and is paid
 * there, until the director approves the change (or rejects it). Held wherever the change comes from - the
 * Edit employee form or an Excel import - as it is checked when the employee is saved (Employee::booted).
 * Not held: the director's own changes, an employee's first bank details (like adding an employee) and the
 * app itself with nobody signed in (console, scheduler).
 */
class BankDetailChange extends Model
{
    /** The bank details that change together. */
    public const FIELDS = ['bank_name', 'account_number', 'ifsc_code', 'branch_address', 'micr_code'];

    protected $fillable = ['employee_id', 'old', 'new', 'status', 'requested_by', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        // Encrypted at rest, like the employee's own account number.
        return ['old' => 'encrypted:array', 'new' => 'encrypted:array', 'decided_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes()->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Waiting for the director. */
    public function scopePending(Builder $query): void
    {
        $query->where('status', 'pending');
    }

    /** About employees the signed-in user can see (their companies). */
    public function scopeVisible(Builder $query): void
    {
        $query->whereIn('employee_id', Employee::withTrashed()->select('id'));
    }

    /**
     * As an employee is saved: a new account number or IFSC from anyone but the director is put back to what it
     * was and kept here, with the other bank details asked with it, for the director to approve.
     */
    public static function holdBack(Employee $employee): ?self
    {
        if (! $employee->exists || ! $employee->isDirty(['account_number', 'ifsc_code'])) {
            return null;
        }
        $old = collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => $employee->getOriginal($field)])->all();
        $user = Auth::hasUser() ? Auth::user() : null;
        if ((blank($old['account_number']) && blank($old['ifsc_code'])) || ! $user instanceof User || $user->isDirector()) {
            return null;
        }

        $new = collect(self::FIELDS)->mapWithKeys(fn (string $field) => [$field => $employee->getAttribute($field)])->all();
        foreach ($old as $field => $value) {
            $employee->setAttribute($field, $value);
        }
        // One request per employee: asked again before the director decides, the newer details replace the older.
        $change = self::pending()->firstOrNew(['employee_id' => $employee->getKey()]);
        $change->fill(['old' => $old, 'new' => $new, 'status' => 'pending', 'requested_by' => $user->getKey()])->save();
        Activity::record('updated', $employee, __('Bank account change sent to the director for approval'));
        \App\Support\Intimate::approvers(
            __('Bank account change for approval: :name', ['name' => $employee->full_name]),
            [
                __(':user changed the bank account of :name (:code, :company).', ['user' => $user->name, 'name' => $employee->full_name, 'code' => $employee->employee_code, 'company' => $employee->company?->establishment_name]),
                __('The salary keeps going to the old account until the director approves the new one.'),
            ],
            route('employees.bank-changes'), __('Review bank changes'),
        );

        return $employee->heldBankChange = $change;
    }

    /** Whether the employee still has the account this change was asked from (else it is out of date). */
    public function stillApplies(): bool
    {
        $employee = $this->employee;

        return $employee && (string) $employee->account_number === (string) ($this->old['account_number'] ?? '')
            && (string) $employee->ifsc_code === (string) ($this->old['ifsc_code'] ?? '');
    }

    /** The director's approval: the employee's bank details become the asked ones, and the salary goes there. */
    public function approve(User $director): void
    {
        DB::transaction(function () use ($director) {
            $this->employee->fill($this->new)->save();
            $this->update(['status' => 'approved', 'decided_by' => $director->getKey(), 'decided_at' => now()]);
        });
        Activity::record('updated', $this->employee, __('Bank account change approved by the director'));
    }

    public function reject(User $director): void
    {
        $this->update(['status' => 'rejected', 'decided_by' => $director->getKey(), 'decided_at' => now()]);
        Activity::record('updated', $this->employee, __('Bank account change rejected by the director'));
    }

    /** An account number as XXXXXX1234 (the full number for admins and the director). */
    public static function shown(?string $number, bool $full): string
    {
        return $full ? (string) $number : \App\Services\Compliance\ComplianceForms::mask($number);
    }
}
