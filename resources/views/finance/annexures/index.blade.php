{{-- Finance › Annexure: every annexure, by company and month, and a new one. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => '₹'.\App\Support\IndianNumber::format((float) $n);
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.annexures.store');
        $field = 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Annexure') }}</h2>
            <p class="text-sm text-gray-500">{{ __('All the annexures sent with invoices. A manpower annexure can take its employees, present days and CTC (gross with OT, PH wages and arrears, plus employer PF and ESIC) from the month\'s salary; a simple one has description and amount lines. Add the service charge, link it to its invoice, then print it or download it as Excel.') }}</p>
        </div>
        @if ($canWrite)
            <div class="flex flex-wrap items-center gap-2">
                {{-- Pick a company: its annexure fills in from its latest salary. --}}
                <form method="GET" action="{{ route('finance.annexures.create') }}">
                    <select name="company" onchange="if (this.value) this.form.submit()" aria-label="{{ __('New annexure for a company') }}" class="h-9 rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary">
                        <option value="">{{ __('New annexure for…') }}</option>
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}">{{ $option->establishment_name }}</option>
                        @endforeach
                    </select>
                </form>
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'upload-annexure')" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3.5 text-sm font-medium text-gray-700 shadow-hairline hover:bg-gray-50">
                    {{ __('Upload Excel') }}
                </button>
                <a href="{{ route('finance.annexures.create', array_filter(['company' => $company?->uuid])) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">
                    <x-icon name="plus" class="size-4" />{{ __('New annexure') }}
                </a>
            </div>
        @endif
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('finance.annexures') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3">
            <label class="text-sm text-gray-700">{{ __('Company') }}
                <select name="company" onchange="this.form.submit()" class="{{ $field }}">
                    <option value="">{{ __('All companies') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
        </form>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">{{ __('Month') }}</th><th class="px-4 py-2">{{ __('Annexure') }}</th><th class="px-4 py-2">{{ __('Site') }}</th><th class="px-4 py-2">{{ __('Type') }}</th><th class="px-4 py-2">{{ __('Invoice') }}</th><th class="px-4 py-2 text-right">{{ __('Total') }}</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($annexures as $a)
                        <tr class="hover:bg-gray-50">
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $a->month?->format('M Y') ?? '—' }}</td>
                            <td class="px-4 py-2"><a href="{{ route('finance.annexures.show', $a) }}" class="font-medium text-primary hover:underline">{{ $a->title }}</a></td>
                            <td class="px-4 py-2 text-gray-700">{{ $a->site }}</td>
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $a->type === 'manpower' ? __('Manpower') : __('Description & amount') }}</td>
                            <td class="whitespace-nowrap px-4 py-2">@if ($a->invoice)<a href="{{ route('finance.show', $a->invoice) }}" class="text-primary hover:underline">{{ $a->invoice->invoice_no }}</a>@else — @endif</td>
                            <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums">{{ $money($a->total) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">{{ __('No annexures yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $annexures->links() }}</div>
    </section>

    @if ($canWrite)
        @include('finance.annexures._upload', ['company' => $company])
    @endif
</x-app-layout>
