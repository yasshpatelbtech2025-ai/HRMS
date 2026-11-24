{{-- Finance › Annexure › one annexure: as it prints, with print (letterhead or not), Excel, edit and delete. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $canWrite = \App\Support\CompanyAccess::canWrite('finance.annexures.update');
        $btn = 'inline-flex h-9 items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50';
    @endphp

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $annexure->title }} · {{ $annexure->site }}</h2>
            <p class="text-sm text-gray-500">
                {{ $annexure->month?->format('F Y') }}
                @if ($annexure->invoice) · {{ __('with invoice') }} <a href="{{ route('finance.show', $annexure->invoice) }}" class="text-primary hover:underline">{{ $annexure->invoice->invoice_no }}</a>@endif
                · {{ __('Total') }} <span class="font-semibold text-gray-900">₹{{ \App\Support\IndianNumber::format((float) $annexure->total) }}</span>
                · {{ __('Saved :when by :who', ['when' => $annexure->updated_at->format('d M Y, H:i'), 'who' => $annexure->editor?->name ?? __('someone')]) }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('finance.annexures') }}" class="{{ $btn }}">{{ __('All annexures') }}</a>
            <a href="{{ route('finance.annexures.print', $annexure) }}" target="_blank" class="{{ $btn }}">{{ __('Print on letterhead') }}</a>
            <a href="{{ route('finance.annexures.print', [$annexure, 'paper' => 'plain']) }}" target="_blank" class="{{ $btn }}">{{ __('Print without letterhead') }}</a>
            @if ($canWrite)
                <a href="{{ route('finance.annexures.edit', $annexure) }}" class="{{ $btn }}"><x-icon name="pencil" class="size-4" />{{ __('Edit') }}</a>
            @endif
            <a href="{{ route('finance.annexures.download', $annexure) }}" class="inline-flex h-9 items-center gap-1.5 rounded-md bg-primary px-3.5 text-sm font-medium text-white shadow-hairline hover:bg-primary-hover">
                <x-icon name="arrow-down" class="size-4" />{{ __('Download Excel') }}
            </a>
        </div>
    </div>

    @include('finance._invoice-styles')
    <div class="overflow-x-auto rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200">
        <div class="mx-auto" style="max-width: 190mm; min-width: 160mm;">@include('finance.annexures._annexure')</div>
    </div>

    @if ($canWrite)
        <form method="POST" action="{{ route('finance.annexures.destroy', $annexure) }}" class="mt-6" onsubmit="return confirm(@js(__('Delete this annexure?')))">
            @csrf @method('DELETE')
            <button class="text-sm font-medium text-red-700 hover:underline">{{ __('Delete this annexure') }}</button>
        </form>
    @endif
</x-app-layout>
