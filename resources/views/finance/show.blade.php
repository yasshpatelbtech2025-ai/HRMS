{{-- Finance › Invoice › one invoice: as it prints, with print (letterhead or not), Excel, edit and delete. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.update');
        $btn = 'inline-flex h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Invoice :no', ['no' => $invoice->invoice_no]) }}</h2>
            <p class="text-sm text-gray-500">
                {{ $invoice->customer }} · {{ $invoice->invoice_date?->format('d M Y') }}
                · {{ __('Grand total') }} <span class="font-semibold text-gray-900">₹{{ \App\Support\IndianNumber::format((float) $invoice->total) }}</span>
                · {{ __('Saved :when by :who', ['when' => $invoice->updated_at->format('d M Y, H:i'), 'who' => $invoice->editor?->name ?? __('someone')]) }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('finance.index') }}" class="{{ $btn }}">{{ __('All invoices') }}</a>
            <a href="{{ route('finance.print', $invoice) }}" target="_blank" class="{{ $btn }}">{{ __('Print on letterhead') }}</a>
            <a href="{{ route('finance.print', [$invoice, 'paper' => 'plain']) }}" target="_blank" class="{{ $btn }}">{{ __('Print without letterhead') }}</a>
            @if ($canWrite)
                <a href="{{ route('finance.edit', $invoice) }}" class="{{ $btn }}"><x-icon name="pencil" class="size-4" />{{ __('Edit') }}</a>
            @endif
            <a href="{{ route('finance.download', $invoice) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">
                <x-icon name="arrow-down" class="size-4" />{{ __('Download Excel') }}
            </a>
        </div>
    </div>

    @include('finance._invoice-styles')
    <div class="overflow-x-auto rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200">
        <div class="mx-auto" style="max-width: 190mm; min-width: 160mm;">@include('finance._invoice')</div>
    </div>

    @if ($canWrite && \App\Support\PageAccess::mayDelete(auth()->user(), 'finance.destroy'))
        <form method="POST" action="{{ route('finance.destroy', $invoice) }}" class="mt-6" onsubmit="return confirm(@js(__('Delete invoice :no?', ['no' => $invoice->invoice_no])))">
            @csrf @method('DELETE')
            <button class="text-sm font-medium text-red-700 hover:underline">{{ __('Delete this invoice') }}</button>
        </form>
    @endif
</x-app-layout>
