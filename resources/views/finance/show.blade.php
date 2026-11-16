{{-- Finance › Invoice › one invoice: the client's sheet filled in, as it prints, and its Excel file. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => '₹'.\App\Support\IndianNumber::format((float) $n);
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.update');
        $btn = 'inline-flex h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3 print:hidden">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $invoice->invoice_no ? __('Invoice :no', ['no' => $invoice->invoice_no]) : $spec['name'] }}</h2>
            <p class="text-sm text-gray-500">
                {{ $spec['name'] }}
                @if ($invoice->invoice_date) · {{ $invoice->invoice_date->format('d M Y') }} @endif
                · {{ __('Grand total') }} <span class="font-semibold text-gray-900">{{ $money($invoice->total) }}</span>
                · {{ __('Saved :when by :who', ['when' => $invoice->updated_at->format('d M Y, H:i'), 'who' => $invoice->editor?->name ?? __('someone')]) }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('finance.index') }}" class="{{ $btn }}">{{ __('All invoices') }}</a>
            <button type="button" onclick="window.print()" class="{{ $btn }}">{{ __('Print') }}</button>
            @if ($canWrite)
                <a href="{{ route('finance.edit', $invoice) }}" class="{{ $btn }}"><x-icon name="pencil" class="size-4" />{{ __('Edit') }}</a>
            @endif
            <a href="{{ route('finance.download', $invoice) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">
                <x-icon name="arrow-down" class="size-4" />{{ __('Download Excel') }}
            </a>
        </div>
    </div>

    <style>
        .xl-sheet { border-collapse: collapse; table-layout: fixed; font-family: Calibri, Arial, sans-serif; font-size: 12px; color: #111827; background: #fff; }
        .xl-sheet td { padding: 2px 5px; vertical-align: middle; overflow: hidden; }
    </style>
    <div class="overflow-x-auto rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200 print:p-0 print:shadow-none print:ring-0">
        <div class="mx-auto w-max">{!! $preview !!}</div>
    </div>

    @if ($canWrite)
        <form method="POST" action="{{ route('finance.destroy', $invoice) }}" class="mt-6 print:hidden"
              onsubmit="return confirm(@js(__('Delete this invoice?')))">
            @csrf @method('DELETE')
            <button class="text-sm font-medium text-red-700 hover:underline">{{ __('Delete this invoice') }}</button>
        </form>
    @endif
</x-app-layout>
