{{--
    Finance › Expense Sheet: each client's sales and costs for the month, the gross profit, the office expenses and
    the net. Figures from the HRMS show in grey: type over one to change it, clear it to take the HRMS's again.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $ax = \App\Services\Finance\ExpenseSheet::class;
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.expenses.save');
        $field = 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        $cell = 'block w-24 rounded border-gray-300 px-1.5 py-1 text-right text-xs tabular-nums focus:border-primary focus:ring-primary';
        $heads = ['sales' => 'Sales', 'credit' => 'Credit Notes'] + array_map(fn ($c) => $c[0], $ax::COSTS);
        $state = [
            'rows' => array_map(fn ($r) => ['key' => $r['key'], 'name' => $r['name'], 'group' => $r['group'], 'fetched' => (object) $r['fetched'],
                'typed' => (object) $r['typed'], 'added' => $r['fetched'] === [] && ! str_starts_with($r['key'], 'c')], $rows),
            'columns' => $columns,
            'office' => $office,
            'fetchedFields' => $ax::FETCHED,
        ];
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Expense Sheet') }} — {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Each client\'s sales, costs and gross profit, then the office expenses. Grey figures come from the HRMS (sales from the month\'s invoices before GST, or a WWSS site\'s annexures; salary = net pay; PF and ESIC = employee + employer; PT): type over one to change it, clear it to take the HRMS\'s again. Type the rest.') }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <form method="GET" action="{{ route('finance.expenses') }}">
                <label class="text-sm text-gray-700">{{ __('Month') }}
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="{{ $field }}">
                </label>
            </form>
            <a href="{{ route('finance.expenses.download', ['month' => $month->format('Y-m')]) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3.5 text-sm font-medium text-gray-700 shadow-hairline hover:bg-gray-50">{{ __('Download Excel') }}</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('finance.expenses.save') }}" x-data="expenseSheet(@js($state))" class="space-y-6">
        @csrf
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">

        <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="px-2 py-2">{{ __('Group') }}</th>
                            <th class="px-2 py-2">{{ __('Sr No') }}</th>
                            <th class="px-2 py-2">{{ __('Client Name') }}</th>
                            <th class="px-2 py-2 text-right">{{ __('Sales') }}</th>
                            <th class="px-2 py-2 text-right">{{ __('Credit Notes') }}</th>
                            <th class="px-2 py-2 text-right">{{ __('Net Sales') }}</th>
                            @foreach ($ax::COSTS as [$label])<th class="whitespace-nowrap px-2 py-2 text-right">{{ __($label) }}</th>@endforeach
                            {{-- Cost columns added on the sheet: the heading can be changed; cleared, or ✕, the column goes on Save. --}}
                            <template x-for="(col, c) in columns" :key="col.key">
                                <th class="whitespace-nowrap px-1 py-1 text-right">
                                    <input type="hidden" :name="`columns[${c}][key]`" :value="col.key">
                                    @if ($canWrite)
                                        <div class="flex items-center justify-end gap-0.5">
                                            <input :name="`columns[${c}][label]`" x-model="col.label" placeholder="{{ __('Column name') }}" class="block w-24 rounded border-gray-300 px-1.5 py-1 text-right text-xs font-semibold">
                                            <button type="button" @click="columns.splice(c, 1)" title="{{ __('Remove this column') }}" class="rounded p-0.5 font-normal text-red-600 hover:bg-red-50">✕</button>
                                        </div>
                                    @else
                                        <input type="hidden" :name="`columns[${c}][label]`" :value="col.label"><span x-text="col.label"></span>
                                    @endif
                                </th>
                            </template>
                            <th class="px-2 py-2 text-right">{{ __('Total EXP') }}</th>
                            <th class="px-2 py-2 text-right">{{ __('Gross Profit') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(row, k) in rows" :key="row.key">
                            <tr class="hover:bg-gray-50">
                                <td class="px-2 py-1">
                                    <select :name="`rows[${row.key}][group]`" x-model="row.group" @disabled(! $canWrite) class="rounded border-gray-300 py-1 pl-1.5 pr-6 text-xs">
                                        @foreach ($ax::GROUPS as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach
                                    </select>
                                </td>
                                <td class="px-2 py-1 text-gray-500" x-text="k + 1"></td>
                                <td class="whitespace-nowrap px-2 py-1">
                                    <template x-if="row.added"><input :name="`rows[${row.key}][name]`" x-model="row.name" placeholder="{{ __('Client name') }}" class="block w-56 rounded border-gray-300 px-1.5 py-1 text-xs"></template>
                                    <template x-if="! row.added"><span class="font-medium text-gray-900" x-text="row.name"></span></template>
                                </td>
                                @foreach (array_keys($heads) as $f)
                                    <td class="px-1 py-1">
                                        <input :name="`rows[${row.key}][{{ $f }}]`" x-model="row.typed.{{ $f }}" inputmode="decimal" @disabled(! $canWrite)
                                               :placeholder="fmt(row.fetched.{{ $f }} ?? '')" :title="hint(row, '{{ $f }}')"
                                               :class="changed(row, '{{ $f }}') ? 'bg-amber-50 border-amber-300' : ''" class="{{ $cell }} placeholder:text-gray-400">
                                    </td>
                                    @if ($f === 'credit')
                                        <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums text-gray-700" x-text="fmt(netSales(row))"></td>
                                    @endif
                                @endforeach
                                <template x-for="col in columns" :key="col.key">
                                    <td class="px-1 py-1"><input :name="`rows[${row.key}][${col.key}]`" x-model="row.typed[col.key]" inputmode="decimal" @disabled(! $canWrite) class="{{ $cell }}"></td>
                                </template>
                                <td class="whitespace-nowrap px-2 py-1 text-right font-semibold tabular-nums" x-text="fmt(total(row))"></td>
                                <td class="whitespace-nowrap px-2 py-1 text-right font-semibold tabular-nums" :class="profit(row) < 0 ? 'text-red-700' : 'text-gray-900'" x-text="fmt(profit(row))"></td>
                                <td class="px-1 py-1">
                                    <template x-if="row.added"><button type="button" @click="rows.splice(k, 1)" class="rounded p-1 text-red-600 hover:bg-red-50">✕</button></template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr>
                            <td colspan="3" class="px-2 py-2">{{ __('Total') }}</td>
                            @foreach (array_keys($heads) as $f)
                                <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums" x-text="fmt(sum('{{ $f }}'))"></td>
                                @if ($f === 'credit')<td class="whitespace-nowrap px-2 py-2 text-right tabular-nums" x-text="fmt(rows.reduce((s, r) => s + netSales(r), 0))"></td>@endif
                            @endforeach
                            <template x-for="col in columns" :key="col.key"><td class="whitespace-nowrap px-2 py-2 text-right tabular-nums" x-text="fmt(sum(col.key))"></td></template>
                            <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums" x-text="fmt(rows.reduce((s, r) => s + total(r), 0))"></td>
                            <td class="whitespace-nowrap px-2 py-2 text-right tabular-nums" x-text="fmt(grossProfit())"></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if ($canWrite)
                <div class="border-t border-gray-200 px-4 py-3">
                    <button type="button" @click="addRow()" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add a client row') }}</button>
                    <span class="ml-2 text-xs text-gray-500">{{ __('For a client not in the HRMS (e.g. TOESL PT).') }}</span>
                    <button type="button" @click="addColumn()" x-show="columns.length < {{ $ax::MAX_COLUMNS }}" class="ml-4 inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add a column') }}</button>
                    <span class="ml-2 text-xs text-gray-500">{{ __('A cost column, counted in Total EXP. Next month starts with the same columns.') }}</span>
                </div>
            @endif
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <div class="border-b border-gray-200 px-5 py-3">
                    <h3 class="font-semibold text-gray-900">{{ __('Office Exp') }} — {{ $month->format('M y') }}</h3>
                    @if ($office_from)<p class="text-xs text-gray-500">{{ __('Carried over from :month: change what is different this month.', ['month' => $office_from]) }}</p>@endif
                </div>
                <div class="space-y-2 px-5 py-4">
                    <template x-for="(o, k) in office" :key="k">
                        <div class="flex items-center gap-2">
                            <input :name="`office[${k}][label]`" x-model="o.label" @disabled(! $canWrite) class="block w-full rounded border-gray-300 px-2 py-1 text-sm" placeholder="{{ __('Expense') }}">
                            <input :name="`office[${k}][amount]`" x-model="o.amount" inputmode="decimal" @disabled(! $canWrite) class="block w-40 rounded border-gray-300 px-2 py-1 text-right text-sm tabular-nums" placeholder="0">
                            @if ($canWrite)<button type="button" @click="office.splice(k, 1)" class="rounded p-1 text-red-600 hover:bg-red-50">✕</button>@endif
                        </div>
                    </template>
                    @if ($canWrite)
                        <button type="button" @click="office.push({ label: '', amount: '' })" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="plus" class="size-4" />{{ __('Add an expense') }}</button>
                    @endif
                </div>
            </section>

            <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('Gross profit (all clients)') }}</dt><dd class="tabular-nums" x-text="'₹' + fmt(grossProfit())"></dd></div>
                    <div class="flex justify-between"><dt class="text-gray-600">{{ __('Office expenses') }}</dt><dd class="tabular-nums" x-text="'₹' + fmt(officeTotal())"></dd></div>
                    <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-semibold"><dt>{{ __('Net') }}</dt><dd class="tabular-nums" :class="grossProfit() - officeTotal() < 0 ? 'text-red-700' : ''" x-text="'₹' + fmt(grossProfit() - officeTotal())"></dd></div>
                </dl>
                @if ($saved)
                    <p class="mt-4 text-xs text-gray-500">{{ __('Last saved :when by :who.', ['when' => $saved->updated_at->format('d-m-Y H:i'), 'who' => $saved->editor?->name ?? '—']) }}</p>
                @endif
                @if ($canWrite)
                    <button class="mt-4 inline-flex h-9 items-center rounded-md bg-primary px-4 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">{{ __('Save') }}</button>
                @endif
            </section>
        </div>
    </form>

    <script>
        function expenseSheet(state) {
            const costs = @js(array_keys($ax::COSTS));
            state.rows.forEach((r) => { if (Array.isArray(r.typed)) r.typed = {}; });
            return {
                rows: state.rows, columns: state.columns, office: state.office, fetchedFields: state.fetchedFields,
                // A typed amount ("1,20,000" or "166581+23674+11200"), null when it isn't one.
                num(v) {
                    const t = String(v ?? '').replace(/[,₹\s]/g, '').replace(/^=/, '');
                    if (t === '' || ! /^-?\d+(\.\d+)?([+\-]\d+(\.\d+)?)*$/.test(t)) return null;
                    return (t.match(/[+\-]?\d+(\.\d+)?/g) || []).reduce((s, x) => s + parseFloat(x), 0);
                },
                amount(row, f) { const t = this.num(row.typed[f]); return t !== null ? t : Number(row.fetched[f] || 0); },
                changed(row, f) { return ! row.added && this.fetchedFields.includes(f) && this.num(row.typed[f]) !== null && Math.abs(this.num(row.typed[f]) - Number(row.fetched[f] || 0)) > 0.004; },
                hint(row, f) { return this.fetchedFields.includes(f) ? 'HRMS: ' + this.fmt(row.fetched[f] || 0) : ''; },
                netSales(row) { return this.amount(row, 'sales') - this.amount(row, 'credit'); },
                total(row) { return [...costs, ...this.columns.map((c) => c.key)].reduce((s, f) => s + this.amount(row, f), 0); },
                profit(row) { return this.netSales(row) - this.total(row); },
                sum(f) { return this.rows.reduce((s, r) => s + this.amount(r, f), 0); },
                grossProfit() { return this.rows.reduce((s, r) => s + this.profit(r), 0); },
                officeTotal() { return this.office.reduce((s, o) => s + (this.num(o.amount) || 0), 0); },
                fmt(n) { return n === '' || n === null ? '' : Number(n).toLocaleString('en-IN', { maximumFractionDigits: 0 }); },
                addColumn() {
                    this.columns.push({ key: 'x' + Date.now().toString(36), label: '' });
                    this.$nextTick(() => { const inputs = this.$root.querySelectorAll('thead input[placeholder]'); inputs[inputs.length - 1]?.focus(); });
                },
                addRow() { this.rows.push({ key: 'n' + Date.now().toString(36), name: '', group: 'Contract', fetched: {}, typed: {}, added: true }); },
            };
        }
    </script>
</x-app-layout>
