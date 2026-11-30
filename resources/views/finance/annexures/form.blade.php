{{--
    Finance › Annexure › new / edit: company, month and type (a manpower annexure takes its employees from the month's
    salary), the title, site and invoice it goes with, the lines, extra lines and service charge, with totals as you type.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $ax = \App\Services\Finance\Annexure::class;
        $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        $cell = 'block w-full rounded border-gray-300 px-2 py-1 text-sm focus:border-primary focus:ring-primary';
        $type = old('type', $type);
        $rows = array_values(array_map(fn ($r) => array_map('strval', (array) $r + $ax::ROW[$type]), (array) old('v.rows', $values['rows'])));
        $state = [
            'type' => $type,
            'rows' => $rows ?: [$ax::ROW[$type]],
            // The extra lines (arrears …), with blank ones to fill: three at least.
            'extras' => array_pad(array_values(array_map(fn ($r) => array_map('strval', (array) $r + $ax::EXTRA), (array) old('v.extras', $values['extras']))), $ax::FREE_ROWS, $ax::EXTRA),
            // The Service Charge, typed in as an amount; an older annexure's "@ x%" comes in as the amount it made.
            'service_amount' => (string) old('v.service_amount', ($values['service_amount'] ?? '') !== '' ? $values['service_amount']
                : ((float) ($values['service_rate'] ?? 0) > 0 ? (string) $ax::totals($values, $type)['service'] : '')),
        ];
        $action = $annexure ? route('finance.annexures.update', $annexure) : route('finance.annexures.store');
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $annexure ? __('Edit :title', ['title' => $annexure->title]) : __('New annexure') }}</h2>
            <p class="text-sm text-gray-500">
                @if ($uploaded ?? null)
                    {{ __('Filled in from :file: check it, pick the company and month, then save.', ['file' => $uploaded]) }}
                @elseif ($fromSalary !== null)
                    {{ __(':n employees filled in from the :month salary of :company: check and change what you need.', ['n' => count($fromSalary), 'month' => $month->format('F Y'), 'company' => $company->establishment_name]) }}
                    {{ __('CTC as on the wage sheet: the gross pay plus the employer PF and ESIC. Type the Service Charge at the end.') }}
                @elseif ($company && $month && $type === 'manpower' && ! $annexure)
                    {{ __('No salary generated for :month yet: type the employees.', ['month' => $month->format('F Y')]) }}
                @elseif (! $annexure)
                    {{ __('Pick the company: a manpower annexure fills in from its latest salary (change the month for another). Or upload an Excel annexure.') }}
                @endif
            </p>
        </div>
        <div class="flex items-center gap-3">
            @unless ($annexure)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'upload-annexure')" class="inline-flex h-9 items-center rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Upload Excel') }}</button>
            @endunless
            <a href="{{ $annexure ? route('finance.annexures.show', $annexure) : route('finance.annexures') }}" class="text-sm text-gray-600 hover:underline">{{ __('Cancel') }}</a>
        </div>
    </div>

    @unless ($annexure)
        @include('finance.annexures._upload')
    @endunless

    @unless ($annexure)
        <form method="GET" action="{{ route('finance.annexures.create') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <label class="min-w-[16rem] text-sm font-medium text-gray-700">{{ __('Company') }}
                <select name="company" onchange="this.form.month.value = ''; this.form.submit()" class="{{ $input }}">
                    <option value="">{{ __('-- Choose --') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-gray-700">{{ __('Month') }}
                <input type="month" name="month" value="{{ $month?->format('Y-m') }}" onchange="if (this.form.company.value) this.form.submit()" class="{{ $input }}">
            </label>
            <label class="text-sm font-medium text-gray-700">{{ __('Type') }}
                <select name="type" onchange="if (this.form.company.value) this.form.submit()" class="{{ $input }}">
                    @foreach ($ax::TYPES as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ __($label) }}</option>@endforeach
                </select>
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

    <form method="POST" action="{{ $action }}" class="space-y-6" x-data="annexureForm(@js($state))">
        @csrf
        @if ($annexure)
            @method('PUT')
        @endif
        <input type="hidden" name="company" value="{{ $company?->uuid }}">
        <input type="hidden" name="type" value="{{ $type }}">

        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="text-sm font-medium text-gray-700">{{ __('Title') }}
                    <input name="title" value="{{ old('title', $title) }}" required maxlength="100" class="{{ $input }}">
                </label>
                <label class="text-sm font-medium text-gray-700">{{ __('Month') }}
                    <input type="month" name="month" value="{{ old('month', $month?->format('Y-m')) }}" class="{{ $input }}">
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">{{ __('Site') }}
                    <input name="site" value="{{ old('site', $site) }}" maxlength="255" placeholder="{{ __('e.g. Micron Semiconductor Technology India Pvt Ltd, Sanand') }}" class="{{ $input }}">
                </label>
                <label class="text-sm font-medium text-gray-700 md:col-span-2">{{ __('Goes with invoice (optional)') }}
                    <select name="finance_invoice_id" class="{{ $input }}">
                        <option value="">{{ __('-- None --') }}</option>
                        @foreach ($invoices as $inv)
                            <option value="{{ $inv->id }}" @selected((int) old('finance_invoice_id', $invoiceId) === $inv->id)>{{ $inv->invoice_no }} · {{ $inv->customer }} · {{ $inv->invoice_date?->format('d-m-Y') }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="self-end text-sm text-gray-600 md:col-span-2">{{ __('Type') }}: <strong>{{ __($ax::TYPES[$type]) }}</strong></p>
            </div>
        </section>

        <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
            <div class="border-b border-gray-200 px-5 py-3"><h3 class="font-semibold text-gray-900">{{ $type === 'manpower' ? __('Employees') : __('Lines') }}</h3></div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-600">
                        @if ($type === 'manpower')
                            <tr><th class="w-8 px-2 py-2">{{ __('No') }}</th><th class="px-2 py-2">{{ __('Emp code') }}</th><th class="px-2 py-2">{{ __('Employee name') }}</th><th class="px-2 py-2 text-right">{{ __('Present days') }}</th><th class="px-2 py-2 text-right">{{ __('CTC') }}</th><th class="px-2 py-2">{{ __('Remarks') }}</th><th class="w-20"></th></tr>
                        @else
                            <tr><th class="w-8 px-2 py-2">{{ __('No') }}</th><th class="px-2 py-2">{{ __('Description') }}</th><th class="px-2 py-2 text-right">{{ __('Amount') }}</th><th class="w-20"></th></tr>
                        @endif
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(row, k) in rows" :key="row._id">
                            <tr>
                                <td class="px-2 py-1.5 text-gray-500" x-text="k + 1"></td>
                                @if ($type === 'manpower')
                                    <td class="w-28 px-2 py-1.5"><input :name="`v[rows][${k}][code]`" x-model="row.code" class="{{ $cell }}"></td>
                                    <td class="min-w-[16rem] px-2 py-1.5"><input :name="`v[rows][${k}][name]`" x-model="row.name" class="{{ $cell }}"></td>
                                    <td class="w-24 px-2 py-1.5"><input :name="`v[rows][${k}][days]`" x-model="row.days" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                    <td class="w-32 px-2 py-1.5"><input :name="`v[rows][${k}][ctc]`" x-model="row.ctc" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                    <td class="min-w-[10rem] px-2 py-1.5"><input :name="`v[rows][${k}][remarks]`" x-model="row.remarks" class="{{ $cell }}"></td>
                                @else
                                    <td class="min-w-[24rem] px-2 py-1.5"><input :name="`v[rows][${k}][description]`" x-model="row.description" class="{{ $cell }}" placeholder="{{ __('e.g. Room rent monthly charges (November 26)') }}"></td>
                                    <td class="w-36 px-2 py-1.5"><input :name="`v[rows][${k}][amount]`" x-model="row.amount" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                @endif
                                <td class="whitespace-nowrap px-2 py-1.5 text-right">
                                    <button type="button" @click="move(rows, k, -1)" :disabled="k === 0" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30">↑</button>
                                    <button type="button" @click="move(rows, k, 1)" :disabled="k === rows.length - 1" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30">↓</button>
                                    <button type="button" @click="rows.splice(k, 1)" class="rounded p-1 text-red-600 hover:bg-red-50">✕</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-5 py-3">
                <button type="button" @click="rows.push(blank())" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add a line') }}</button>
            </div>
        </section>

        @if ($type === 'manpower')
            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <div class="border-b border-gray-200 px-5 py-3">
                    <h3 class="font-semibold text-gray-900">{{ __('Extra lines') }}</h3>
                    <p class="text-xs text-gray-500">{{ __('Added under the employees, before the total (e.g. Wage Arrears for the month of Sep 26).') }}</p>
                </div>
                <div class="space-y-2 px-5 py-3">
                    <template x-for="(row, k) in extras" :key="row._id">
                        <div class="flex gap-2">
                            <input :name="`v[extras][${k}][description]`" x-model="row.description" class="{{ $cell }}" placeholder="{{ __('Description') }}">
                            <input :name="`v[extras][${k}][amount]`" x-model="row.amount" inputmode="decimal" class="{{ $cell }} w-40 text-right tabular-nums" placeholder="{{ __('Amount') }}">
                            <button type="button" @click="extras.splice(k, 1)" class="rounded p-1 text-red-600 hover:bg-red-50">✕</button>
                        </div>
                    </template>
                    <button type="button" @click="extras.push(blankExtra())" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add an extra line') }}</button>
                </div>
            </section>
        @endif

        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200 lg:max-w-md">
            <label class="mb-3 flex items-center justify-between gap-2 text-sm text-gray-700">{{ __('Service charge (₹)') }}
                <input name="v[service_amount]" x-model="service_amount" inputmode="decimal" placeholder="0.00" class="w-36 rounded-md border-gray-300 text-right text-sm shadow-sm focus:border-primary focus:ring-primary">
                <input type="hidden" name="v[service_rate]" value="0">
            </label>
            <p class="-mt-2 mb-3 text-xs text-gray-500">{{ __('Typed in: it prints as the Service Charge line after the Total.') }}</p>
            <dl class="space-y-1 text-sm tabular-nums">
                <div class="flex justify-between font-semibold"><dt>{{ __('Total') }}</dt><dd x-text="fmt(totals().total)"></dd></div>
                <div class="flex justify-between" x-show="n(service_amount) > 0"><dt>{{ __('Service Charge') }}</dt><dd x-text="fmt(totals().service)"></dd></div>
                <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-bold"><dt>{{ __('Grand total') }}</dt><dd x-text="'₹' + fmt(totals().grand)"></dd></div>
            </dl>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $annexure ? __('Save changes') : __('Save annexure') }}</x-primary-button>
            <span class="text-sm text-gray-500">{{ __('Empty lines are skipped.') }}</span>
        </div>
    </form>

    <script>
        function annexureForm(state) {
            let id = 0;
            const tag = (row) => ({ ...row, _id: ++id });
            const empty = state.type === 'manpower' ? { code: '', name: '', days: '', ctc: '', remarks: '' } : { description: '', amount: '' };
            return {
                rows: state.rows.map(tag), extras: state.extras.map(tag), service_amount: state.service_amount,
                n(v) { const x = parseFloat(String(v ?? '').replace(/[,\s₹]/g, '')); return isNaN(x) ? 0 : x; },
                round(v) { return Math.round(v * 100) / 100; },
                fmt(v) { return v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
                blank() { return tag(empty); },
                blankExtra() { return tag({ description: '', amount: '' }); },
                move(list, k, d) { const j = k + d; if (j < 0 || j >= list.length) return; [list[k], list[j]] = [list[j], list[k]]; },
                totals() {
                    const rows = this.rows.reduce((s, r) => s + this.n(state.type === 'manpower' ? r.ctc : r.amount), 0);
                    const total = this.round(rows + this.extras.reduce((s, r) => s + this.n(r.amount), 0));
                    const service = this.round(this.n(this.service_amount));
                    return { total, service, grand: this.round(total + service) };
                },
            };
        }
    </script>
</x-app-layout>
