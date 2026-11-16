{{--
    Finance › Invoice › new / edit: the format's header cells and its item rows, laid out like the
    client's sheet. Amounts are worked out as you type; the tax and grand total are on the preview
    after saving (they are the sheet's own formulas).
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        $cell = 'block w-full min-w-[6rem] rounded border-gray-300 px-2 py-1 text-sm focus:border-primary focus:ring-primary';
        $old = fn (string $key, $default) => old($key, $default);
        $fields = $values['fields'] ?? [];

        // Rows for the form: what was typed (after an error), else the saved values.
        $blocks = [];
        foreach ($spec['blocks'] as $i => $block) {
            $rows = old("blocks.$i", $values['blocks'][$i] ?? []);
            $blank = array_fill_keys(array_keys(array_filter($block['columns'], fn ($c) => $c['type'] !== 'formula')), '')
                + array_fill_keys(array_keys($block['params']), '') + ($block['kinds'] ? ['kind' => array_key_first($block['kinds'])] : []);
            $rows = array_values(array_map(fn ($r) => array_merge($blank, array_map(fn ($v) => (string) $v, (array) $r)), (array) $rows)) ?: [$blank];
            $blocks[] = ['rows' => $rows, 'blank' => $blank];
        }

        // Each formula column as a small JS function of the row (formulas come from the config).
        // A formula column used by another (Total salary = Salary + Total OT) is put in its place.
        $js = function (string $formula, array $params, array $columns = [], int $depth = 0) use (&$js) {
            $expr = preg_replace_callback('#([A-Z]{1,3})\{r\}#', fn ($m) => ($columns[$m[1]]['type'] ?? null) === 'formula' && $depth < 5
                ? '('.$js($columns[$m[1]]['formula'], $params, $columns, $depth + 1).')'
                : 'n(row.'.$m[1].')', $formula);
            foreach (array_keys($params) as $p) {
                $expr = str_replace('{'.$p.'}', 'n(row.'.$p.')', $expr);
            }
            $expr = preg_replace('#(\d+(?:\.\d+)?)%#', '($1/100)', $expr);

            return preg_match('#^[\sA-Za-z0-9_.()+\-*/,]*$#', $expr) ? $expr : '0';
        };
        $label = fn (string $cell) => $cell === $spec['no'] ? __('Invoice number') : ($cell === $spec['date'] ? __('Invoice date') : __($spec['fields'][$cell]['label']));
        $action = $invoice ? route('finance.update', $invoice) : route('finance.store', $spec['key']);
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $invoice ? __('Edit invoice :no', ['no' => $invoice->invoice_no ?? '']) : __('New invoice') }}</h2>
            <p class="text-sm text-gray-500">
                {{ $spec['name'] }} ·
                @if ($invoice)
                    {{ __('Change anything, then save.') }}
                @elseif ($from)
                    {{ __('Started from :no of :date: change what is different this month.', ['no' => $from->invoice_no ?? __('the last one'), 'date' => $from->invoice_date?->format('d M Y') ?? $from->created_at->format('d M Y')]) }}
                @else
                    {{ __('Started from the client\'s sheet: change what is different this month.') }}
                @endif
            </p>
        </div>
        <a href="{{ $invoice ? route('finance.show', $invoice) : route('finance.index') }}" class="text-sm text-gray-600 hover:underline">{{ __('Cancel') }}</a>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <p class="font-semibold">{{ __('Please check these:') }}</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <datalist id="finance-descriptions">
        @foreach (config('finance_invoices.descriptions') as $text)
            <option value="{{ $text }}"></option>
        @endforeach
    </datalist>

    <form method="POST" action="{{ $action }}" class="space-y-6"
          x-data="financeInvoice(@js(array_map(fn ($b) => $b['rows'], $blocks)), @js(array_map(fn ($b) => $b['blank'], $blocks)))">
        @csrf
        @if ($invoice)
            @method('PUT')
        @endif

        {{-- Header --}}
        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="mb-3 font-semibold text-gray-900">{{ $spec['annexure'] ? __('Annexure') : __('Invoice') }}</h3>
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach (array_merge(array_filter([$spec['no'], $spec['date']]), array_keys($spec['fields'])) as $c)
                    @php
                        $type = $c === $spec['date'] ? 'date' : ($spec['fields'][$c]['type'] ?? 'text');
                        $value = (string) $old("fields.$c", $fields[$c] ?? '');
                        $long = $type === 'text' && (str_contains($value, "\n") || mb_strlen($value) > 70);
                    @endphp
                    <div @class(['md:col-span-2' => $long])>
                        <label for="f-{{ $c }}" class="block text-sm font-medium text-gray-700">{{ $label($c) }}</label>
                        @if ($long)
                            <textarea id="f-{{ $c }}" name="fields[{{ $c }}]" rows="{{ min(4, substr_count($value, "\n") + 2) }}" class="mt-1 {{ $input }}">{{ $value }}</textarea>
                        @else
                            <input id="f-{{ $c }}" name="fields[{{ $c }}]" value="{{ $value }}"
                                   type="{{ ['date' => 'date', 'month' => 'month'][$type] ?? 'text' }}" @if ($type === 'number') inputmode="decimal" @endif
                                   @required($c === $spec['no'] || $c === $spec['date']) class="mt-1 {{ $input }} {{ $type === 'number' ? 'text-right tabular-nums' : '' }}">
                        @endif
                        <x-input-error :messages="$errors->get('fields.'.$c)" class="mt-1" />
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Item rows --}}
        @foreach ($spec['blocks'] as $i => $block)
            @php $last = array_key_last($block['columns']); @endphp
            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-5 py-3">
                    <h3 class="font-semibold text-gray-900">{{ __($block['title'] ?? 'Rows') }}</h3>
                    <span class="text-xs text-gray-500" x-text="blocks[{{ $i }}].length + ' ' + (blocks[{{ $i }}].length === 1 ? @js(__('row')) : @js(__('rows')))"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs text-gray-600">
                            <tr>
                                @if ($block['serial'])<th class="w-10 px-2 py-2">{{ __('No') }}</th>@endif
                                @if ($block['kinds'])<th class="px-2 py-2">{{ __('Type') }}</th>@endif
                                @foreach ($block['columns'] as $col => $column)
                                    <th @class(['px-2 py-2 font-semibold', 'text-right' => in_array($column['type'], ['number', 'formula'])])>{{ __($column['label']) }}</th>
                                    @foreach ($block['params'] as $param => $plabel)
                                        @if ($column['type'] === 'formula' && str_contains($column['formula'], '{'.$param.'}'))
                                            <th class="px-2 py-2 text-right font-semibold">{{ __($plabel) }}</th>
                                        @endif
                                    @endforeach
                                @endforeach
                                <th class="w-20 px-2 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <template x-for="(row, k) in blocks[{{ $i }}]" :key="row._id">
                                <tr>
                                    @if ($block['serial'])<td class="px-2 py-1.5 text-gray-500" x-text="serial({{ $i }}, k)"></td>@endif
                                    @if ($block['kinds'])
                                        <td class="px-2 py-1.5">
                                            <select :name="`blocks[{{ $i }}][${k}][kind]`" x-model="row.kind" class="{{ $cell }}">
                                                @foreach ($block['kinds'] as $kind => $klabel)
                                                    <option value="{{ $kind }}">{{ __($klabel) }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @endif
                                    @foreach ($block['columns'] as $col => $column)
                                        @if ($column['type'] === 'formula')
                                            <td class="whitespace-nowrap px-2 py-1.5 text-right tabular-nums text-gray-900" x-text="fmt({{ $js($column['formula'], $block['params'], $block['columns']) }})"></td>
                                        @else
                                            <td class="px-2 py-1.5">
                                                <input :name="`blocks[{{ $i }}][${k}][{{ $col }}]`" x-model="row.{{ $col }}"
                                                       type="{{ $column['type'] === 'month' ? 'month' : 'text' }}" @if ($column['type'] === 'number') inputmode="decimal" @endif
                                                       @if ($column['suggest']) list="finance-descriptions" @endif
                                                       class="{{ $cell }} {{ $column['type'] === 'number' ? 'text-right tabular-nums' : '' }} {{ $column['suggest'] || in_array($column['label'], ['Name', 'Employee name', 'Designation']) ? 'min-w-[14rem]' : '' }}">
                                            </td>
                                        @endif
                                        @foreach ($block['params'] as $param => $plabel)
                                            @if ($column['type'] === 'formula' && str_contains($column['formula'], '{'.$param.'}'))
                                                <td class="px-2 py-1.5"><input :name="`blocks[{{ $i }}][${k}][{{ $param }}]`" x-model="row.{{ $param }}" inputmode="decimal" class="{{ $cell }} text-right tabular-nums"></td>
                                            @endif
                                        @endforeach
                                    @endforeach
                                    <td class="whitespace-nowrap px-2 py-1.5 text-right">
                                        <button type="button" @click="move({{ $i }}, k, -1)" :disabled="k === 0" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" title="{{ __('Move up') }}">↑</button>
                                        <button type="button" @click="move({{ $i }}, k, 1)" :disabled="k === blocks[{{ $i }}].length - 1" class="rounded p-1 text-gray-500 hover:bg-gray-100 disabled:opacity-30" title="{{ __('Move down') }}">↓</button>
                                        <button type="button" @click="remove({{ $i }}, k)" class="rounded p-1 text-red-600 hover:bg-red-50" title="{{ __('Remove row') }}">✕</button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        @if (in_array($block['columns'][$last]['type'], ['number', 'formula']))
                            <tfoot class="bg-gray-50 text-sm font-semibold">
                                <tr>
                                    <td colspan="99" class="px-2 py-2 text-right">
                                        {{ __(':label total', ['label' => __($block['columns'][$last]['label'])]) }}:
                                        <span class="ml-2 tabular-nums" x-text="fmt(blocks[{{ $i }}].reduce((s, row) => s + ({{ $block['columns'][$last]['type'] === 'formula' ? $js($block['columns'][$last]['formula'], $block['params'], $block['columns']) : 'n(row.'.$last.')' }}), 0))"></span>
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
                <div class="flex flex-wrap gap-2 border-t border-gray-200 px-5 py-3">
                    <button type="button" @click="add({{ $i }})" class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        <x-icon name="plus" class="size-4" />{{ __('Add a row') }}
                    </button>
                    <button type="button" @click="copyLast({{ $i }})" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Copy the last row') }}</button>
                </div>
            </section>
        @endforeach

        <div class="flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $invoice ? __('Save changes') : __('Save invoice') }}</x-primary-button>
            <span class="text-sm text-gray-500">{{ __('Rows left empty are skipped. After saving you see the invoice as it prints, with the tax and grand total, and can download the Excel sheet.') }}</span>
        </div>
    </form>

    <script>
        function financeInvoice(blocks, blanks) {
            let id = 0;
            const tag = (row) => ({ ...row, _id: ++id });
            return {
                blocks: blocks.map((rows) => rows.map(tag)),
                n(v) { const x = parseFloat(String(v ?? '').replace(/[,\s]/g, '')); return isNaN(x) ? 0 : x; },
                fmt(v) { return (Math.round(v * 100) / 100).toLocaleString('en-IN', { maximumFractionDigits: 2 }); },
                serial(b, k) {
                    let before = 0;
                    for (let i = 0; i < b; i++) { before += @js(collect($spec['blocks'])->map(fn ($bl) => (bool) $bl['serial'])->values())[i] ? this.blocks[i].length : 0; }
                    return before + k + 1;
                },
                add(b) { this.blocks[b].push(tag(blanks[b])); },
                copyLast(b) { const rows = this.blocks[b]; this.blocks[b].push(tag(rows.length ? rows[rows.length - 1] : blanks[b])); },
                remove(b, k) { this.blocks[b].splice(k, 1); if (! this.blocks[b].length) this.add(b); },
                move(b, k, d) { const rows = this.blocks[b]; const j = k + d; if (j < 0 || j >= rows.length) return; [rows[k], rows[j]] = [rows[j], rows[k]]; },
            };
        }
    </script>
</x-app-layout>
