{{-- Finance › Status Invoice: the bill tracker, a row for every invoice made at Finance › Invoice. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $m = fn ($n) => \App\Support\IndianNumber::format((float) $n);
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.status.update');
        $field = 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary';
        $badge = ['Received' => 'bg-green-50 text-green-700 ring-green-200', 'Partly received' => 'bg-amber-50 text-amber-700 ring-amber-200',
            'Credit note' => 'bg-blue-50 text-blue-700 ring-blue-200', 'Cancelled' => 'bg-gray-100 text-gray-600 ring-gray-200', 'Pending' => 'bg-red-50 text-red-700 ring-red-200'];
        $num = 'px-3 py-2 text-right tabular-nums whitespace-nowrap';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Status Invoice') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Every invoice made at Finance › Invoice with its base amount, GST and total; mark what was received, the TDS and any credit note.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canWrite)
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'import-status')" class="inline-flex h-9 items-center gap-1.5 rounded-md border border-line-strong bg-surface px-3.5 text-sm font-medium text-ink shadow-hairline hover:bg-sunken">{{ __('Upload status sheet') }}</button>
            @endif
            {{-- The company always named ("" for all), or the top-bar company would be used instead of the page's. --}}
            <a href="{{ route('finance.status.download', ['company' => $filters['company'] ?? ''] + $filters) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">{{ __('Download Excel') }}</a>
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>
    @endif
    <x-import-errors />
    @if ($canWrite)
        <x-bulk-upload name="import-status" :title="__('Upload status sheet (Excel)')" :action="route('finance.status.import')" :template="route('finance.status.download', ['company' => $filters['company'] ?? ''] + $filters)"
                       :hint="__('The bill tracker (or this page downloaded as Excel): each row is matched by its Invoice No and its Invoice Status, TDS (%), Credit Note, Received Date, Received Amount and Remarks are saved. Rows whose invoice was not made at Finance › Invoice are skipped. Statuses: Pending, Received, Partly received, Credit note, Cancelled.')" />
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200" x-data="{ r: {} }">
        <form method="GET" action="{{ route('finance.status') }}" class="flex flex-wrap items-end gap-3 border-b border-gray-200 px-4 py-3">
            <label class="text-sm text-gray-700">{{ __('Company') }}
                <select name="company" onchange="this.form.submit()" class="{{ $field }}">
                    <option value="">{{ __('All companies') }}</option>
                    <option value="none" @selected(($filters['company'] ?? null) === 'none')>{{ __('No company linked') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected(($filters['company'] ?? null) === $option->uuid)>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm text-gray-700">{{ __('Status') }}
                <select name="status" onchange="this.form.submit()" class="{{ $field }}">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Models\FinanceInvoice::STATUSES as $s)
                        <option value="{{ $s }}" @selected(($filters['status'] ?? null) === $s)>{{ __($s) }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm text-gray-700">{{ __('Invoice month') }}
                <input type="month" name="month" value="{{ $filters['month'] ?? '' }}" onchange="this.form.submit()" class="{{ $field }}">
            </label>
            <label class="text-sm text-gray-700">{{ __('Search') }}
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Invoice no or customer') }}" class="{{ $field }}">
            </label>
            <button class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Show') }}</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        @foreach (\App\Http\Controllers\FinanceStatusController::HEADINGS as $h)
                            <th class="whitespace-nowrap px-3 py-2">{{ __($h) }}</th>
                        @endforeach
                        @if ($canWrite)<th class="px-3 py-2">{{ __('Action') }}</th>@endif
                    </tr>
                    <tr class="bg-gray-100 font-semibold text-gray-900">
                        <td class="px-3 py-2" colspan="8">{{ __('Total') }} ({{ $rows->count() }})</td>
                        <td class="{{ $num }}">{{ $m($sums['base']) }}</td><td></td>
                        <td class="{{ $num }}">{{ $m($sums['igst']) }}</td><td class="{{ $num }}">{{ $m($sums['cgst']) }}</td><td class="{{ $num }}">{{ $m($sums['sgst']) }}</td>
                        <td class="{{ $num }}">{{ $m($sums['total']) }}</td><td></td><td class="{{ $num }}">{{ $m($sums['tds']) }}</td>
                        <td class="{{ $num }}">{{ $m($sums['credit_note']) }}</td><td class="{{ $num }}">{{ $m($sums['receivable']) }}</td><td></td>
                        <td class="{{ $num }}">{{ $m($sums['received']) }}</td><td class="{{ $num }}">{{ $m($sums['pending']) }}</td>
                        <td colspan="{{ $canWrite ? 3 : 2 }}"></td>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($rows as $r)
                        <tr class="hover:bg-gray-50">
                            <td class="px-3 py-2">{{ $r['no'] }}</td>
                            <td class="px-3 py-2 text-gray-900">{{ $r['company'] }}</td>
                            <td class="px-3 py-2">{{ $r['cp'] }}</td>
                            <td class="whitespace-nowrap px-3 py-2 font-medium"><a href="{{ route('finance.show', $r['id']) }}" class="text-primary hover:underline">{{ $r['invoice_no'] }}</a></td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $r['date'] }}</td>
                            <td class="px-3 py-2"><span class="whitespace-nowrap rounded-full px-2 py-0.5 ring-1 {{ $badge[$r['status']] ?? $badge['Pending'] }}">{{ __($r['status']) }}</span></td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $r['month'] }}</td>
                            <td class="px-3 py-2">{{ $r['gst_no'] }}</td>
                            <td class="{{ $num }}">{{ $m($r['base']) }}</td>
                            <td class="{{ $num }}">{{ $r['gst_rate'] + 0 }}</td>
                            <td class="{{ $num }}">{{ $m($r['igst']) }}</td>
                            <td class="{{ $num }}">{{ $m($r['cgst']) }}</td>
                            <td class="{{ $num }}">{{ $m($r['sgst']) }}</td>
                            <td class="{{ $num }} font-medium">{{ $m($r['total']) }}</td>
                            <td class="{{ $num }}">{{ $r['tds_rate'] + 0 }}</td>
                            <td class="{{ $num }}">{{ $m($r['tds']) }}</td>
                            <td class="{{ $num }}">{{ $r['credit_note'] ? $m($r['credit_note']) : '' }}</td>
                            <td class="{{ $num }}">{{ $m($r['receivable']) }}</td>
                            <td class="whitespace-nowrap px-3 py-2">{{ $r['received_on'] }}</td>
                            <td class="{{ $num }}">{{ $r['received'] ? $m($r['received']) : '' }}</td>
                            <td class="{{ $num }} {{ $r['pending'] > 1 ? 'font-semibold text-red-700' : '' }}">{{ $m($r['pending']) }}</td>
                            <td class="px-3 py-2">{{ $r['details'] }}</td>
                            <td class="px-3 py-2">{{ $r['remarks'] }}</td>
                            @if ($canWrite)
                                <td class="px-3 py-2">
                                    <button type="button" class="text-primary hover:underline"
                                            x-on:click="r = {{ Js::from([
                                                'url' => route('finance.status.update', $r['id']), 'no' => $r['invoice_no'], 'receivable' => $m($r['receivable']),
                                                'status' => $r['status'], 'tds_rate' => $r['tds_rate'] + 0, 'credit_note' => $r['invoice']->credit_note === null ? '' : $r['credit_note'],
                                                'received_on' => $r['invoice']->received_on?->toDateString() ?? '', 'received_amount' => $r['invoice']->received_amount === null ? '' : $r['received'],
                                                'remarks' => $r['remarks'] ?? '',
                                            ]) }}; $dispatch('open-modal', 'update-status')">{{ __('Update') }}</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <x-empty-state colspan="24" icon="inbox">{{ __('No invoices yet. They come from Finance › Invoice.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($canWrite)
            <x-modal name="update-status" max-width="lg">
                <form method="POST" x-bind:action="r.url" class="space-y-4 px-6 py-5">
                    @csrf
                    @method('PUT')
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('Invoice') }} <span x-text="r.no"></span></h2>
                    <p class="text-sm text-gray-500">{{ __('Receivable') }}: ₹<span x-text="r.receivable"></span></p>
                    <div class="grid grid-cols-2 gap-4">
                        <label class="text-sm text-gray-700">{{ __('Invoice status') }}
                            <select name="status" x-model="r.status" class="{{ $field }} w-full">
                                @foreach (\App\Models\FinanceInvoice::STATUSES as $s)
                                    <option value="{{ $s }}">{{ __($s) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-sm text-gray-700">{{ __('TDS (%)') }}
                            <input type="number" step="0.01" min="0" max="100" name="tds_rate" x-model="r.tds_rate" required class="{{ $field }} w-full">
                        </label>
                        <label class="text-sm text-gray-700">{{ __('Received date') }}
                            <input type="date" name="received_on" x-model="r.received_on" class="{{ $field }} w-full">
                        </label>
                        <label class="text-sm text-gray-700">{{ __('Received amount') }}
                            <input type="number" step="0.01" min="0" name="received_amount" x-model="r.received_amount" class="{{ $field }} w-full">
                        </label>
                        <label class="text-sm text-gray-700">{{ __('Credit note') }}
                            <input type="number" step="0.01" min="0" name="credit_note" x-model="r.credit_note" class="{{ $field }} w-full">
                        </label>
                        <label class="col-span-2 text-sm text-gray-700">{{ __('Remarks') }}
                            <input type="text" name="remarks" maxlength="500" x-model="r.remarks" class="{{ $field }} w-full">
                        </label>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button type="button" x-on:click="$dispatch('close')" class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                        <button class="h-9 rounded-md bg-primary px-3.5 text-sm font-medium text-white hover:bg-primary-hover">{{ __('Save') }}</button>
                    </div>
                </form>
            </x-modal>
        @endif
    </section>
</x-app-layout>
