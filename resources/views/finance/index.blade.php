{{-- Finance › Invoice: the client formats to start a new invoice from, and the invoices made so far. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => '₹'.\App\Support\IndianNumber::format((float) $n);
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.store');
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Invoice') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Each client has its own invoice format. Pick one, fill it in like the sheet, and download it as that client\'s Excel sheet. A new invoice starts from the last one made on the same format.') }}</p>
    </div>

    @if ($canWrite)
        <section class="mb-6 rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="mb-3 font-semibold text-gray-900">{{ __('New invoice') }}</h3>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($formats as $key => $spec)
                    <a href="{{ route('finance.create', $key) }}" class="group flex items-center justify-between gap-3 rounded-md border border-gray-200 px-3.5 py-2.5 text-sm hover:border-primary hover:bg-gray-50">
                        <span>
                            <span class="font-medium text-gray-900 group-hover:text-primary">{{ $spec['name'] }}</span>
                            @if ($spec['annexure'])
                                <span class="ml-1 rounded bg-gray-100 px-1.5 py-0.5 text-xs text-gray-600">{{ __('Annexure') }}</span>
                            @endif
                        </span>
                        <x-icon name="plus" class="size-4 shrink-0 text-gray-400 group-hover:text-primary" />
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('finance.index') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3">
            <label class="text-sm text-gray-700">{{ __('Format') }}
                <select name="format" onchange="this.form.submit()" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary">
                    <option value="">{{ __('All formats') }}</option>
                    @foreach ($formats as $key => $spec)
                        <option value="{{ $key }}" @selected($format === $key)>{{ $spec['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm text-gray-700">{{ __('Search') }}
                <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Invoice no or customer') }}" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary">
            </label>
            <button class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Show') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-4 py-3">{{ __('Invoice no') }}</th>
                        <th class="px-4 py-3">{{ __('Date') }}</th>
                        <th class="px-4 py-3">{{ __('Format') }}</th>
                        <th class="px-4 py-3">{{ __('Customer / site') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Grand total') }}</th>
                        <th class="px-4 py-3">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($invoices as $invoice)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium"><a href="{{ route('finance.show', $invoice) }}" class="text-primary hover:underline">{{ $invoice->invoice_no ?? __('Annexure') }}</a></td>
                            <td class="px-4 py-3">{{ $invoice->invoice_date?->format('d-m-Y') ?? $invoice->created_at->format('d-m-Y') }}</td>
                            <td class="px-4 py-3 text-gray-700">{{ $invoice->formatName() }}</td>
                            <td class="px-4 py-3 text-gray-900">{{ $invoice->customer ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $money($invoice->total) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3 text-sm">
                                    <a href="{{ route('finance.show', $invoice) }}" class="text-primary hover:underline">{{ __('View') }}</a>
                                    <a href="{{ route('finance.download', $invoice) }}" class="text-primary hover:underline">{{ __('Excel') }}</a>
                                    @if ($canWrite)
                                        <a href="{{ route('finance.edit', $invoice) }}" class="text-primary hover:underline">{{ __('Edit') }}</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="6" icon="inbox">{{ __('No invoices yet.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-list-footer :paginator="$invoices" />
    </section>
</x-app-layout>
