{{-- Employee page and Edit form: a new bank account waiting for the director (App\Models\BankDetailChange). --}}
@php $heldBank = $e->exists ? \App\Models\BankDetailChange::pending()->where('employee_id', $e->id)->first() : null; @endphp
@if ($heldBank)
    <p class="{{ $spacing ?? '' }} rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 print:hidden">
        {{ __('New account :account (:ifsc) is waiting for the director\'s approval; until then the salary goes to the account above.', [
            'account' => \App\Models\BankDetailChange::shown($heldBank->new['account_number'] ?? null, false), 'ifsc' => $heldBank->new['ifsc_code'] ?? '',
        ]) }}
        <a href="{{ route('employees.bank-changes') }}" class="font-medium underline">{{ auth()->user()->isDirector() ? __('Approve or reject') : __('Bank account changes') }}</a>
    </p>
@endif
