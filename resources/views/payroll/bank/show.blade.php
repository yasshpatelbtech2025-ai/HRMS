{{-- One bank file: what was sent, downloads, cancel. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php $money = fn ($n) => number_format((float) $n, 2); @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Bank file :ref', ['ref' => $payment->reference]) }}
                @if ($payment->is_test)<span class="ms-2 rounded bg-warn-soft px-2 py-0.5 align-middle text-sm font-semibold text-warn">{{ __('TEST') }}</span>@endif
                @if ($payment->isCancelled())<span class="ms-2 rounded bg-danger-soft px-2 py-0.5 align-middle text-sm text-danger">{{ __('Cancelled') }}</span>@endif
            </h2>
            <p class="text-sm text-gray-500">{{ __(':month salary · paid on :date · made by :user on :made', ['month' => $payment->month->format('F Y'), 'date' => $payment->payment_date->format('d/m/Y'), 'user' => $payment->maker?->name ?? '—', 'made' => $payment->created_at->format('d M Y, H:i')]) }}</p>
            @if ($payment->isCancelled())
                <p class="text-sm text-danger">{{ __('Cancelled by :user on :when: :reason', ['user' => $payment->canceller?->name ?? '—', 'when' => $payment->cancelled_at->format('d M Y, H:i'), 'reason' => $payment->cancel_reason]) }}</p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('finance.bank') }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('All bank files') }}</a>
            @unless ($payment->isCancelled())
                <a href="{{ route('finance.bank.download', [$payment, 'xlsx']) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Download Excel') }}</a>
                <a href="{{ route('finance.bank.download', [$payment, 'txt']) }}" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Download upload file (.txt)') }}</a>
            @endunless
        </div>
    </div>

    <x-stat-strip :items="[
        ['label' => __('Payments'), 'value' => $payment->line_count],
        ['label' => __('Total'), 'value' => '₹'.$money($payment->total), 'tone' => 'success'],
        ['label' => __('Companies'), 'value' => $payment->lines->pluck('company_id')->unique()->count()],
    ]" />

    <div class="mb-6 rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-3 py-2">#</th><th class="px-3 py-2">{{ __('Type') }}</th><th class="px-3 py-2">{{ __('Employee') }}</th>
                        <th class="px-3 py-2">{{ __('Name to bank') }}</th><th class="px-3 py-2">{{ __('Account') }}</th><th class="px-3 py-2">{{ __('IFSC') }}</th>
                        <th class="px-3 py-2">{{ __('Bank') }}</th><th class="px-3 py-2 text-right">{{ __('Amount') }}</th><th class="px-3 py-2">{{ __('Narration') }}</th><th class="px-3 py-2">{{ __('Email') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($payment->lines as $line)
                        <tr>
                            <td class="px-3 py-2 text-gray-500">{{ $line->serial }}</td>
                            <td class="px-3 py-2 font-mono">{{ $line->transaction_type }}</td>
                            <td class="px-3 py-2">{{ $line->employee?->employee_code }}<div class="text-xs text-gray-500">{{ $line->company?->establishment_name }}</div></td>
                            <td class="px-3 py-2">{{ $line->name }}</td>
                            <td class="px-3 py-2 font-mono">{{ $line->account_number }}</td>
                            <td class="px-3 py-2 font-mono">{{ $line->ifsc }}</td>
                            <td class="px-3 py-2">{{ $line->bank_name }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ $money($line->amount) }}</td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $line->narration }}</td>
                            <td class="px-3 py-2 text-xs">{{ $line->email }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="bg-gray-50 font-semibold">
                    <tr><td colspan="7" class="px-3 py-2 text-right">{{ __('Total') }}</td><td class="px-3 py-2 text-right tabular-nums">{{ $money($payment->total) }}</td><td colspan="2"></td></tr>
                </tfoot>
            </table>
        </div>
    </div>

    @unless ($payment->isCancelled())
        <form method="POST" action="{{ route('finance.bank.cancel', $payment) }}" class="max-w-xl rounded-lg bg-white p-5 shadow-sm ring-1 ring-red-200">
            @csrf
            @method('PUT')
            <h3 class="font-semibold text-danger">{{ __('Cancel this bank file') }}</h3>
            <p class="mt-1 text-sm text-gray-600">{{ $payment->is_test ? __('A test file: cancelling it only marks it cancelled in the list.') : __('Only if the bank did not pay it (e.g. the upload was rejected) or it was never uploaded. Its salaries become unpaid again and can go in a new file.') }}</p>
            <label for="cancel-reason" class="mt-3 block text-sm font-medium text-gray-700">{{ __('Why') }}</label>
            <input id="cancel-reason" name="reason" required maxlength="255" class="mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
            <x-input-error class="mt-1" :messages="$errors->get('reason')" />
            <button type="submit" class="mt-3 rounded-md bg-danger px-4 py-2 text-sm font-semibold text-white hover:opacity-90">{{ __('Cancel bank file') }}</button>
        </form>
    @endunless
</x-app-layout>
