{{-- Payroll › Bank Transfer: choose month, payment date and companies; the files made so far. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => number_format((float) $n, 2);
        $input = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $ready = $companies->filter(fn ($c) => $c['sheet']?->isApproved());
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Bank Transfer') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Makes the HDFC salary file from approved salaries. Every worker is checked first; you see exactly who is paid and the total before anything is made.') }}</p>
    </div>

    <div class="mb-6 rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('finance.bank') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-5 py-4">
            <label class="text-xs font-medium text-gray-600">{{ __('Salary month') }}
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="mt-1 block {{ $input }}">
            </label>
            <noscript><button class="rounded-md border px-3 py-2 text-sm">{{ __('Show') }}</button></noscript>
        </form>

        <form method="GET" action="{{ route('finance.bank.check') }}" class="px-5 py-4" x-data="{ test: false, picked: @js(array_values(array_intersect($chosen, $ready->map(fn ($c) => $c['company']->uuid)->all()))) }">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <x-input-error class="mb-3" :messages="array_merge($errors->get('companies'), $errors->get('month'), $errors->get('date'))" />

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="w-10 px-3 py-2"></th>
                            <th class="px-3 py-2">{{ __('Company') }}</th>
                            <th class="px-3 py-2">{{ __(':month salary', ['month' => $month->format('F Y')]) }}</th>
                            <th class="px-3 py-2 text-right">{{ __('Workers') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('Net pay') }}</th>
                            <th class="px-3 py-2">{{ __('Narration code') }}</th>
                            <th class="px-3 py-2">{{ __('In a bank file') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($companies->filter(fn ($c) => $c['sheet']) as $row)
                            @php
                                $sheet = $row['sheet']; $company = $row['company'];
                                $approved = $sheet->isApproved();
                                $code = \App\Services\Payroll\BankTransfer::narrationCode($company);
                                $all = $row['paid'] >= $sheet->payslips_count && $sheet->payslips_count > 0;
                            @endphp
                            <tr @class(['bg-gray-50 text-gray-400' => ! $approved])>
                                <td class="px-3 py-2">
                                    <input type="checkbox" name="companies[]" value="{{ $company->uuid }}" x-model="picked" @if ($all) disabled @elseif (! $approved) :disabled="! test" disabled @endif
                                           class="rounded border-gray-300 text-brand-600 focus:ring-brand-500 disabled:opacity-40" aria-label="{{ $company->establishment_name }}">
                                </td>
                                <td class="px-3 py-2 font-medium">{{ $company->establishment_name }}</td>
                                <td class="px-3 py-2">
                                    @if ($approved)
                                        <span class="rounded bg-success-soft px-2 py-0.5 text-xs font-medium text-success">{{ __('Approved') }}</span>
                                    @else
                                        <a href="{{ route('payroll.approval', $sheet) }}" class="rounded bg-warn-soft px-2 py-0.5 text-xs font-medium text-warn underline">{{ __('Not approved') }}</a>
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-right">{{ $sheet->payslips_count }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">₹{{ $money($sheet->payslips_sum_net_pay) }}</td>
                                <td class="px-3 py-2">
                                    @if ($code)
                                        <span class="font-mono">{{ $code }}</span>
                                    @else
                                        <span class="text-danger">{{ __('Not set') }}</span> · <a href="{{ route('company.index', ['search' => $company->establishment_name]) }}" class="underline">{{ __('add on the company') }}</a>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    @if ($all){{ __('All paid') }}@elseif ($row['paid']){{ __(':n of :total paid', ['n' => $row['paid'], 'total' => $sheet->payslips_count]) }}@else — @endif
                                </td>
                            </tr>
                        @endforeach
                        @if ($companies->filter(fn ($c) => $c['sheet'])->isEmpty())
                            <x-empty-state colspan="7">{{ __('No salary generated for :month yet.', ['month' => $month->format('F Y')]) }}</x-empty-state>
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="mt-4 flex flex-wrap items-end justify-between gap-3">
                <p class="text-xs text-gray-500">{{ __('Only approved salaries can be paid. Workers already in a standing bank file are left out automatically.') }}</p>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="flex items-center gap-2 rounded-md bg-warn-soft px-3 py-2 text-sm text-warn ring-1 ring-amber-200">
                        <input type="checkbox" name="test" value="1" x-model="test" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                        {{ __('Test file only (marks nothing paid; unapproved salaries allowed)') }}
                    </label>
                    <label class="text-xs font-medium text-gray-600">{{ __('Payment date') }}
                        <input type="date" name="date" value="{{ $date }}" required class="mt-1 block {{ $input }}">
                    </label>
                    <button type="submit" :disabled="! picked.length" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ __('Check workers') }}
                    </button>
                </div>
            </div>
        </form>
    </div>

    <h3 class="mb-2 text-lg font-semibold text-gray-900">{{ __('Bank files made') }}</h3>
    <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-3 py-2">{{ __('File') }}</th>
                        <th class="px-3 py-2">{{ __('Salary month') }}</th>
                        <th class="px-3 py-2">{{ __('Payment date') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('Payments') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('Total') }}</th>
                        <th class="px-3 py-2">{{ __('Made by') }}</th>
                        <th class="px-3 py-2">{{ __('Status') }}</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($payments as $payment)
                        <tr @class(['text-gray-400' => $payment->isCancelled()])>
                            <td class="px-3 py-2 font-mono"><a href="{{ route('finance.bank.show', $payment) }}" class="text-brand-700 underline">{{ $payment->reference }}</a></td>
                            <td class="px-3 py-2">{{ $payment->month->format('M Y') }}</td>
                            <td class="px-3 py-2">{{ $payment->payment_date->format('d/m/Y') }}</td>
                            <td class="px-3 py-2 text-right">{{ $payment->line_count }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">₹{{ $money($payment->total) }}</td>
                            <td class="px-3 py-2">{{ $payment->maker?->name }} <span class="text-xs text-gray-500">{{ $payment->created_at->format('d M, H:i') }}</span></td>
                            <td class="px-3 py-2">@if ($payment->is_test)<span class="me-1 rounded bg-warn-soft px-2 py-0.5 text-xs font-semibold text-warn">{{ __('TEST') }}</span>@endif
                                @if ($payment->isCancelled())<span class="rounded bg-danger-soft px-2 py-0.5 text-xs text-danger">{{ __('Cancelled') }}</span>@elseif ($payment->is_test)<span class="text-xs text-gray-500">{{ __('nothing marked paid') }}</span>@else<span class="rounded bg-success-soft px-2 py-0.5 text-xs text-success">{{ __('Made') }}</span>@endif</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                @unless ($payment->isCancelled())
                                    <a href="{{ route('finance.bank.download', [$payment, 'txt']) }}" class="rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">{{ __('Upload file (.txt)') }}</a>
                                    <a href="{{ route('finance.bank.download', [$payment, 'xlsx']) }}" class="rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">{{ __('Excel') }}</a>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="8">{{ __('No bank files made yet.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $payments->links() }}</div>
    </div>
</x-app-layout>
