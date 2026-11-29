{{-- Employees › Bank account changes: held until the director approves them (App\Models\BankDetailChange). --}}
<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    @php
        $director = auth()->user()->isDirector();
        $bank = fn (array $d) => [$d['bank_name'] ?? null, \App\Models\BankDetailChange::shown($d['account_number'] ?? null, $full), $d['ifsc_code'] ?? null];
    @endphp

    <a href="{{ route('employees.index') }}" class="mb-3 inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink"><x-icon name="chevron-left" class="size-4" /> {{ __('Back to employee list') }}</a>

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Bank account changes') }}</h2>
        <p class="text-sm text-gray-500">{{ __('A new bank account entered on an employee (by anyone but the director) is used only once the director approves it here; until then the salary goes to the account they had.') }}</p>
    </div>

    @if ($errors->has('change'))
        <div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft px-4 py-3 text-sm text-danger">{{ $errors->first('change') }}</div>
    @endif

    <section class="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                <tr>
                    <th class="px-4 py-3">{{ __('Employee') }}</th>
                    <th class="px-4 py-3">{{ __('Company') }}</th>
                    <th class="px-4 py-3">{{ __('Account now') }}</th>
                    <th class="px-4 py-3">{{ __('New account asked') }}</th>
                    <th class="px-4 py-3">{{ __('Asked by') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($changes as $c)
                    <tr>
                        <td class="px-4 py-3">
                            @if ($c->employee && ! $c->employee->trashed())
                                <a href="{{ route('employees.show', $c->employee) }}" class="text-primary hover:underline">{{ $c->employee->full_name }}</a>
                                <div class="font-mono text-xs text-gray-400">{{ $c->employee->employee_code }}</div>
                            @else
                                {{ $c->employee?->full_name }}
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->employee?->company?->establishment_name }}</td>
                        @foreach ([$c->old, $c->new] as $details)
                            @php [$name, $account, $ifsc] = $bank($details); @endphp
                            <td class="px-4 py-3 {{ $loop->last ? 'font-semibold text-gray-900' : 'text-gray-600' }}">
                                <div class="font-mono">{{ $account }}</div>
                                <div class="text-xs {{ $loop->last ? 'text-gray-600' : 'text-gray-400' }}">{{ collect([$ifsc, $name])->filter()->implode(' · ') }}</div>
                            </td>
                        @endforeach
                        <td class="px-4 py-3 text-gray-600">{{ $c->requester?->name }}<div class="text-xs text-gray-400">{{ $c->updated_at->format('d-m-Y H:i') }}</div></td>
                        <td class="px-4 py-3">
                            @if ($c->status === 'pending')
                                @if ($director)
                                    <div class="flex gap-2">
                                        <form method="POST" action="{{ route('employees.bank-changes.approve', $c) }}" data-confirm="{{ __('Pay :name\'s salary to the new account from now on? Check it against the passbook or cancelled cheque first.', ['name' => $c->employee?->full_name]) }}">@csrf @method('PUT')
                                            <button class="h-8 rounded-md bg-primary px-3 text-xs font-medium text-white hover:bg-primary-hover">{{ __('Approve') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('employees.bank-changes.reject', $c) }}">@csrf @method('PUT')
                                            <button class="h-8 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">{{ __('Reject') }}</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 ring-1 ring-amber-200">{{ __('Waiting for the director') }}</span>
                                @endif
                            @else
                                <span class="rounded-full px-2 py-0.5 text-xs ring-1 {{ $c->status === 'approved' ? 'bg-green-50 text-green-700 ring-green-200' : 'bg-gray-100 text-gray-600 ring-gray-200' }}">{{ $c->status === 'approved' ? __('Approved') : __('Rejected') }}</span>
                                <div class="text-xs text-gray-400">{{ $c->decider?->name }} · {{ $c->decided_at?->format('d-m-Y H:i') }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="6" icon="inbox">{{ __('No bank account changes asked yet.') }}</x-empty-state>
                @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
