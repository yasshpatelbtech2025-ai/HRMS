{{-- Finance › Invoice: the invoices made, and a new one for any company. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => '₹'.\App\Support\IndianNumber::format((float) $n);
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.store');
        $field = 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Invoice') }}</h2>
            <p class="text-sm text-gray-500">{{ __('One invoice for every company: pick the company, choose each charge from the standard descriptions, add the tax, then print it (on the letterhead or not) or download it as Excel.') }}</p>
        </div>
        @if ($canWrite)
            <div class="flex flex-wrap gap-2">
            <button type="button" x-data x-on:click="$dispatch('open-modal', 'import-invoices')" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-line-strong bg-surface px-3.5 text-sm font-medium text-ink shadow-hairline hover:bg-sunken">{{ __('Import Invoices') }}</button>
            <a href="{{ route('finance.create') }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">
                <x-icon name="plus" class="size-4" />{{ __('New invoice') }}
            </a>
            </div>
        @endif
    </div>

    <x-import-errors />
    @if ($canWrite)
        <x-bulk-upload name="import-invoices" :title="__('Import Invoices (Excel)')" :action="route('finance.import')" :template="route('finance.import.template')" multiple
                       :hint="__('Upload the invoices as printed for the clients (TOESL, Laxmi, GNAL, Rallis, Godrej, Trustin, WWSS…): choose one or more files; each tab with an Invoice No is an invoice, read with its customer, charges, service charge and GST, and its invoice number is kept. Or fill in the template: a row per charge. A row with a Company (as in the HRMS) or a Customer Name starts a new invoice; the rows under it with those left empty are more charges on it. The company fills the customer, GST, state, PO and tax as on New invoice, and what you type wins. Leave Invoice No empty to number them in order. Tax: IGST, CGST+SGST, SEZ or None. Line Type: Charge (service charge applies) or Other. Give the Amount, or the Qty and Rate. Nothing is saved unless every row is right.')" />
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('finance.index') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3">
            <label class="text-sm text-gray-700">{{ __('Company') }}
                <select name="company" onchange="this.form.submit()" class="{{ $field }}">
                    <option value="">{{ __('All companies') }}</option>
                    <option value="none" @selected(request('company') === 'none')>{{ __('No company linked') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm text-gray-700">{{ __('Search') }}
                <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Invoice no or customer') }}" class="{{ $field }}">
            </label>
            <button class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Show') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-4 py-3">{{ __('Invoice no') }}</th>
                        <th class="px-4 py-3">{{ __('Date') }}</th>
                        <th class="px-4 py-3">{{ __('Customer') }}</th>
                        <th class="px-4 py-3">{{ __('Company') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Grand total') }}</th>
                        <th class="px-4 py-3">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($invoices as $invoice)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-medium"><a href="{{ route('finance.show', $invoice) }}" class="text-primary hover:underline">{{ $invoice->invoice_no }}</a></td>
                            <td class="px-4 py-3">{{ $invoice->invoice_date?->format('d-m-Y') }}</td>
                            <td class="px-4 py-3 text-gray-900">{{ $invoice->customer }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ $invoice->company?->establishment_name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $money($invoice->total) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3 text-sm">
                                    <a href="{{ route('finance.show', $invoice) }}" class="text-primary hover:underline">{{ __('View') }}</a>
                                    <a href="{{ route('finance.print', $invoice) }}" target="_blank" class="text-primary hover:underline">{{ __('Print') }}</a>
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
