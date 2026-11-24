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
        {{-- Import: 1. bulk upload (the template) or a client's invoice format; 2. which format (and company); 3. the files. --}}
        @php
            $formatCompanies = collect(config('invoice.import_formats'))->map(fn ($f) => $f['company'] ? $companies->firstWhere('establishment_name', $f['company'])?->uuid : null);
            $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        @endphp
        <x-modal name="import-invoices" :show="$errors->has('file') || $errors->has('files.*') || $errors->has('format')" max-width="2xl">
            <form method="POST" action="{{ route('finance.import') }}" enctype="multipart/form-data"
                  x-data="{ mode: @js(old('mode', 'format')), format: @js(old('format', '')), company: @js(old('company', '')), companies: @js($formatCompanies) }">
                @csrf
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('Import Invoices') }}</h2>
                </div>
                <div class="space-y-5 px-6 py-5">
                    <fieldset>
                        <legend class="text-sm font-medium text-gray-900">{{ __('1. How are you uploading?') }}</legend>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border p-3 text-sm" :class="mode === 'format' ? 'border-primary bg-primary/5' : 'border-gray-300'">
                                <input type="radio" name="mode" value="format" x-model="mode" class="mt-0.5 text-primary focus:ring-primary">
                                <span><span class="font-medium text-gray-900">{{ __('Client invoice format') }}</span><br><span class="text-gray-500">{{ __('The invoices as made for the client (TOESL, Laxmi, GNAL …): one or more files, an invoice per tab.') }}</span></span>
                            </label>
                            <label class="flex cursor-pointer items-start gap-2 rounded-md border p-3 text-sm" :class="mode === 'bulk' ? 'border-primary bg-primary/5' : 'border-gray-300'">
                                <input type="radio" name="mode" value="bulk" x-model="mode" class="mt-0.5 text-primary focus:ring-primary">
                                <span><span class="font-medium text-gray-900">{{ __('Bulk upload (template)') }}</span><br><span class="text-gray-500">{{ __('Many invoices in the HRMS template, a row per charge.') }}</span></span>
                            </label>
                        </div>
                    </fieldset>

                    <div x-show="mode === 'format'" class="grid gap-4 sm:grid-cols-2">
                        <label class="text-sm font-medium text-gray-900">{{ __('2. Which invoice format?') }}
                            <select name="format" x-model="format" x-on:change="company = companies[format] || ''" :required="mode === 'format'" class="{{ $input }}">
                                <option value="">{{ __('Choose the format') }}</option>
                                @foreach (config('invoice.import_formats') as $key => $f)<option value="{{ $key }}">{{ $f['label'] }}</option>@endforeach
                            </select>
                            <x-input-error class="mt-1" :messages="$errors->get('format')" />
                        </label>
                        <label class="text-sm font-medium text-gray-900">{{ __('Company') }}
                            <select name="company" x-model="company" class="{{ $input }}">
                                <option value="">{{ __('As named on the invoice') }}</option>
                                @foreach ($companies as $option)<option value="{{ $option->uuid }}">{{ $option->establishment_name }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                    <div x-show="mode === 'bulk'" class="text-sm text-gray-700">
                        {{ __('2. Fill in the template: a row per charge. A row with a Company or Customer Name starts a new invoice; rows under it with those empty are more charges on it.') }}
                        <a href="{{ route('finance.import.template') }}" class="ms-1 font-medium text-primary hover:underline">{{ __('Download the template') }}</a>
                    </div>

                    <label class="block text-sm font-medium text-gray-900">{{ __('3. Choose the file(s) and upload') }}
                        <input type="file" name="files[]" accept=".xlsx,.csv" required multiple
                               class="mt-1 block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
                        <span class="mt-1 block text-xs font-normal text-gray-500" x-show="mode === 'format'">{{ __('Select all the invoice files at once (not the annexures). Each invoice keeps its own number; one with a problem is listed and the others are still imported.') }}</span>
                        <span class="mt-1 block text-xs font-normal text-gray-500" x-show="mode === 'bulk'">{{ __('One .xlsx or .csv file. Nothing is saved unless every row is right.') }}</span>
                        <x-input-error class="mt-1" :messages="array_merge($errors->get('file'), $errors->get('files.*'))" />
                    </label>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
                    <x-danger-button type="button" x-on:click="$dispatch('close')">{{ __('Close') }}</x-danger-button>
                    <x-primary-button>{{ __('Upload') }}</x-primary-button>
                </div>
            </form>
        </x-modal>
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <form method="GET" action="{{ route('finance.index') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3">
            <label class="text-sm text-gray-700">{{ __('Company') }}
                <select name="company" onchange="this.form.submit()" class="{{ $field }}">
                    <option value="">{{ __('All companies') }}</option>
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
