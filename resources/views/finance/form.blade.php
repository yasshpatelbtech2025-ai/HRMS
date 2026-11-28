{{--
    Finance › Invoice › new / edit: the company (and a month, to take the charges from its salary sheet),
    the customer, the charges (each description chosen from the standard list or typed), service charge,
    other charges and tax, with the totals worked out as you type.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $mi = \App\Services\Finance\MasterInvoice::class;
        $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        $cell = 'block w-full rounded border-gray-300 px-2 py-1 text-sm focus:border-primary focus:ring-primary';
        $old = fn (string $key, $default) => old($key, $default);
        $lines = fn (string $list) => array_values(array_map(fn ($l) => array_map('strval', (array) $l + $mi::LINE), (array) old("v.$list", $values[$list])));
        $state = [
            'items' => $lines('items') ?: [$mi::LINE],
            'other_items' => $lines('other_items'),
            'service_rate' => (string) $old('v.service_rate', $values['service_rate'] ?: ''),
            'tax_mode' => $old('v.tax_mode', $values['tax_mode']),
            'tax_rate' => (string) $old('v.tax_rate', $values['tax_rate']),
        ];
        $action = $invoice ? route('finance.update', $invoice) : route('finance.store');
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $invoice ? __('Edit invoice :no', ['no' => $invoice->invoice_no]) : __('New invoice') }}</h2>
            <p class="text-sm text-gray-500">
                @if ($payroll)
                    {{ __('Charges filled in from the salary sheet of :month; the customer from :from.', ['month' => $month->format('F Y'), 'from' => $from ? __('invoice :no', ['no' => $from]) : __('the company record')]) }}
                @elseif ($payroll === false)
                    {{ __('No salary sheet for :month yet: add the charges yourself.', ['month' => $month->format('F Y')]) }}
                @elseif ($from)
                    {{ __('Started from invoice :no for this company: change what is different this time.', ['no' => $from]) }}
                @elseif (! $invoice)
                    {{ __('Pick the company to fill in the customer; add a month to take the charges from its salary sheet.') }}
                @endif
            </p>
        </div>
        <a href="{{ $invoice ? route('finance.show', $invoice) : route('finance.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('Cancel') }}</a>
    </div>

    @unless ($invoice)
        <form method="GET" action="{{ route('finance.create') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <label class="min-w-[16rem] text-sm font-medium text-gray-700">{{ __('Company') }}
                <select name="company" class="{{ $input }}">
                    <option value="">{{ __('-- Any customer (type the details) --') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-gray-700">{{ __('Salary month (optional)') }}
                <input type="month" name="month" value="{{ $month?->format('Y-m') }}" class="{{ $input }}">
            </label>
            <button class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Fill in') }}</button>
        </form>
    @endunless

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <p class="font-semibold">{{ __('Please check these:') }}</p>
            <ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ $action }}" class="space-y-6" x-data="masterInvoice(@js($state))">
        @csrf
        @if ($invoice)
            @method('PUT')
        @endif
        <input type="hidden" name="company" value="{{ $company?->uuid }}">

        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="mb-3 font-semibold text-gray-900">{{ __('Invoice and customer') }}</h3>
            <p class="mb-4 rounded-md bg-gray-50 px-3 py-2 text-xs text-gray-600">
                {{ __('From Firm details:') }}
                @foreach (['sac' => 'SAC', 'hsn' => 'HSN', 'lut' => 'LUT', 'msme' => 'MSME', 'category' => 'Service category'] as $key => $label)
                    <span class="me-3"><span class="font-medium text-gray-700">{{ $label }}</span> {{ $firmDetails[$key] !== '' ? $firmDetails[$key] : '—' }}</span>
                @endforeach
                @if (\App\Support\CompanyAccess::canOpen('firm.index'))<a href="{{ route('firm.index') }}" class="text-primary hover:underline">{{ __('Change') }}</a>@endif
                <br>{{ __('The customer’s GST and PO number come from the company (Company › Company › Edit).') }}
            </p>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="text-sm font-medium text-gray-700">{{ __('Invoice number') }}
                    <input name="invoice_no" value="{{ $old('invoice_no', $invoiceNo) }}" required class="{{ $input }}">
                    <x-input-error :messages="$errors->get('invoice_no')" class="mt-1" />
                </label>
                <label class="text-sm font-medium text-gray-700">{{ __('Invoice date') }}
                    <input type="date" name="invoice_date" value="{{ $old('invoice_date', $invoiceDate) }}" required class="{{ $input }}">
                </label>
                {{-- Finance › Expense Sheet counts the invoice in this month; empty: the month its charges name, else its date's. --}}
                <label class="text-sm font-medium text-gray-700">{{ __('For the month of') }}
                    <input type="month" name="for_month" value="{{ $old('for_month', $forMonth ?? null) }}" class="{{ $input }}">
                    <span class="mt-0.5 block text-xs font-normal text-gray-500">{{ __('Optional: the month it bills (for the expense sheet).') }}</span>
                </label>
                <label class="text-sm font-medium text-gray-700">{{ __('PO number') }}
                    <input name="v[po_no]" value="{{ $old('v.po_no', $values['po_no']) }}" class="{{ $input }}">
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">{{ __('Bill to (customer name)') }}
                    <input name="v[bill_name]" value="{{ $old('v.bill_name', $values['bill_name']) }}" required class="{{ $input }}">
                    <x-input-error :messages="$errors->get('v.bill_name')" class="mt-1" />
                </label>
                <label class="text-sm font-medium text-gray-700">{{ __('Customer GST number') }}
                    <input name="v[bill_gst]" value="{{ $old('v.bill_gst', $values['bill_gst']) }}" class="{{ $input }} uppercase">
                </label>
                <label class="text-sm font-medium text-gray-700">{{ __('State (and code)') }}
                    <input name="v[bill_state]" value="{{ $old('v.bill_state', $values['bill_state']) }}" placeholder="{{ __('e.g. Gujarat (24)') }}" class="{{ $input }}">
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">{{ __('Address') }}
                    <textarea name="v[bill_address]" rows="3" class="{{ $input }}">{{ $old('v.bill_address', $values['bill_address']) }}</textarea>
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">{{ __('Ship to (site, if different)') }}
                    <textarea name="v[ship_to]" rows="3" class="{{ $input }}">{{ $old('v.ship_to', $values['ship_to']) }}</textarea>
                </label>
            </div>
        </section>

        @foreach (['items' => [__('Charges'), __('The service charge, if any, is added on these.')], 'other_items' => [__('Other charges'), __('Added after the service charge (overtime, guest house, food ...): no service charge on these.')]] as $list => [$title, $hint])
            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <div class="border-b border-gray-200 px-5 py-3">
                    <h3 class="font-semibold text-gray-900">{{ $title }}</h3>
                    <p class="text-xs text-gray-500">{{ $hint }} {{ __('Give the qty and rate to have the amount worked out, or type the amount.') }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs text-gray-600">
                            <tr><th class="w-8 px-2 py-2">{{ __('No') }}</th><th class="px-2 py-2">{{ __('Description') }}</th><th class="px-2 py-2">{{ __('Details (name / designation)') }}</th>
                                <th class="px-2 py-2 text-right">{{ __('Qty') }}</th><th class="px-2 py-2">{{ __('Unit') }}</th><th class="px-2 py-2 text-right">{{ __('Rate') }}</th><th class="px-2 py-2 text-right">{{ __('Amount') }}</th><th class="w-20"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="(row, k) in {{ $list }}" :key="row._id">
                                <tr class="align-top">
                                    <td class="px-2 py-1.5 text-gray-500" x-text="{{ $list === 'items' ? 'k + 1' : 'items.length + k + 1' }}"></td>
                                    <td class="min-w-[22rem] px-2 py-1.5">
                                        <select @change="row.description = $event.target.value; $event.target.value = ''" class="{{ $cell }} mb-1 text-gray-500" aria-label="{{ __('Choose a description') }}">
                                            <option value="">{{ __('Choose a description…') }}</option>
                                            @foreach (config('invoice.descriptions') as $group => $texts)
                                                <optgroup label="{{ $group }}">
                                                    @foreach ($texts as $text)<option value="{{ $text }}">{{ \Illuminate\Support\Str::limit($text, 90) }}</option>@endforeach
                                                </optgroup>
                                            @endforeach
                                        </select>
                                        <input :name="`v[{{ $list }}][${k}][description]`" x-model="row.description" placeholder="{{ __('…or type it') }}" class="{{ $cell }}">
                                    </td>
                                    <td class="min-w-[11rem] px-2 py-1.5"><input :name="`v[{{ $list }}][${k}][detail]`" x-model="row.detail" class="{{ $cell }}"></td>
                                    <td class="w-24 px-2 py-1.5"><input :name="`v[{{ $list }}][${k}][qty]`" x-model="row.qty" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                    <td class="w-24 px-2 py-1.5"><input :name="`v[{{ $list }}][${k}][unit]`" x-model="row.unit" list="finance-units" class="{{ $cell }}"></td>
                                    <td class="w-28 px-2 py-1.5"><input :name="`v[{{ $list }}][${k}][rate]`" x-model="row.rate" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                    <td class="w-32 px-2 py-1.5">
                                        <input :name="`v[{{ $list }}][${k}][amount]`" x-model="row.amount" inputmode="decimal" x-show="! worked(row)" class="{{ $cell }} text-right tabular-nums">
                                        <p x-show="worked(row)" class="py-1 text-right tabular-nums text-gray-900" x-text="fmt(amount(row))"></p>
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-1.5 text-right">
                                        <button type="button" @click="move({{ $list }}, k, -1)" :disabled="k === 0" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" title="{{ __('Move up') }}">↑</button>
                                        <button type="button" @click="move({{ $list }}, k, 1)" :disabled="k === {{ $list }}.length - 1" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" title="{{ __('Move down') }}">↓</button>
                                        <button type="button" @click="{{ $list }}.splice(k, 1)" class="rounded p-1 text-red-600 hover:bg-red-50" title="{{ __('Remove') }}">✕</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center gap-2 border-t border-gray-200 px-5 py-3">
                    <button type="button" @click="{{ $list }}.push(blank())" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add a line') }}</button>
                    <button type="button" @click="{{ $list }}.push(copy({{ $list }}))" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Copy the last line') }}</button>
                    @if ($list === 'items')
                        <label class="ml-auto flex items-center gap-2 text-sm text-gray-700">{{ __('Service charge %') }}
                            <input name="v[service_rate]" x-model="service_rate" inputmode="decimal" placeholder="0" class="w-24 rounded-md border-gray-300 text-right text-sm shadow-sm focus:border-primary focus:ring-primary">
                        </label>
                    @endif
                </div>
            </section>
        @endforeach
        <datalist id="finance-units"><option value="Day"></option><option value="Hour"></option><option value="Month"></option><option value="Nos"></option></datalist>

        <section class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <h3 class="mb-3 font-semibold text-gray-900">{{ __('Tax') }}</h3>
                <div class="grid grid-cols-2 gap-4">
                    <label class="text-sm font-medium text-gray-700">{{ __('GST') }}
                        <select name="v[tax_mode]" x-model="tax_mode" class="{{ $input }}">
                            @foreach ($mi::TAX_MODES as $mode => $label)<option value="{{ $mode }}">{{ __($label) }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm font-medium text-gray-700">{{ __('Rate %') }}
                        <input name="v[tax_rate]" x-model="tax_rate" inputmode="decimal" class="{{ $input }} text-right">
                    </label>
                </div>
                <p class="mt-2 text-xs text-gray-500">{{ __('Srympex is in Maharashtra (27): customers in another state pay IGST, customers in Maharashtra CGST + SGST. SEZ / LUT shows IGST and takes it off, with the SEZ declaration.') }}</p>
            </div>
            <div class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <h3 class="mb-3 font-semibold text-gray-900">{{ __('Totals') }}</h3>
                <dl class="space-y-1 text-sm tabular-nums">
                    <div class="flex justify-between"><dt>{{ __('Sub total') }}</dt><dd x-text="fmt(totals().sub)"></dd></div>
                    <div class="flex justify-between" x-show="n(service_rate) > 0"><dt x-text="'Service charges @ ' + pct(n(service_rate))"></dt><dd x-text="fmt(totals().service)"></dd></div>
                    <div class="flex justify-between" x-show="other_items.length"><dt>{{ __('Other charges') }}</dt><dd x-text="fmt(totals().other)"></dd></div>
                    <div class="flex justify-between font-semibold"><dt>{{ __('Total') }}</dt><dd x-text="fmt(totals().total)"></dd></div>
                    <template x-for="tax in totals().taxes"><div class="flex justify-between"><dt x-text="tax[0]"></dt><dd x-text="fmt(tax[1])"></dd></div></template>
                    <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-bold"><dt>{{ __('Grand total') }}</dt><dd x-text="'₹' + fmt(totals().grand)"></dd></div>
                </dl>
            </div>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $invoice ? __('Save changes') : __('Save invoice') }}</x-primary-button>
            <span class="text-sm text-gray-500">{{ __('Empty lines are skipped. After saving you can print it (on the letterhead or not) or download it as Excel.') }}</span>
        </div>
    </form>

    <script>
        function masterInvoice(state) {
            let id = 0;
            const tag = (row) => ({ ...row, _id: ++id });
            const empty = { description: '', detail: '', qty: '', unit: '', rate: '', amount: '' };
            return {
                items: state.items.map(tag),
                other_items: state.other_items.map(tag),
                service_rate: state.service_rate, tax_mode: state.tax_mode, tax_rate: state.tax_rate,
                n(v) { const x = parseFloat(String(v ?? '').replace(/[,\s₹]/g, '')); return isNaN(x) ? 0 : x; },
                has(v) { return String(v ?? '').trim() !== '' && ! isNaN(parseFloat(String(v).replace(/[,\s₹]/g, ''))); },
                worked(row) { return this.has(row.qty) && this.has(row.rate); },
                amount(row) { return this.round(this.worked(row) ? this.n(row.qty) * this.n(row.rate) : this.n(row.amount)); },
                round(v) { return Math.round(v * 100) / 100; },
                fmt(v) { return v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                pct(v) { return String(this.round(v)) + '%'; },
                blank() { return tag(empty); },
                copy(list) { return tag(list.length ? list[list.length - 1] : empty); },
                move(list, k, d) { const j = k + d; if (j < 0 || j >= list.length) return; [list[k], list[j]] = [list[j], list[k]]; },
                totals() {
                    const sub = this.round(this.items.reduce((s, r) => s + this.amount(r), 0));
                    const service = this.round(sub * this.n(this.service_rate) / 100);
                    const other = this.round(this.other_items.reduce((s, r) => s + this.amount(r), 0));
                    const total = this.round(sub + service + other);
                    const rate = this.n(this.tax_rate);
                    let taxes = [];
                    if (this.tax_mode === 'igst') taxes = [['IGST @ ' + this.pct(rate), this.round(total * rate / 100)]];
                    if (this.tax_mode === 'cgst_sgst') taxes = [['CGST @ ' + this.pct(rate / 2), this.round(total * rate / 200)], ['SGST @ ' + this.pct(rate / 2), this.round(total * rate / 200)]];
                    if (this.tax_mode === 'sez') { const igst = this.round(total * rate / 100); taxes = [['IGST @ ' + this.pct(rate), igst], ['Less: IGST (SEZ Exemption)', -igst]]; }
                    return { sub, service, other, total, taxes, grand: this.round(total + taxes.reduce((s, t) => s + t[1], 0)) };
                },
            };
        }
    </script>
</x-app-layout>
