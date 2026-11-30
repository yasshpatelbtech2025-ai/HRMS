{{-- Payroll › OT details: the TOESL sites' monthly sheets, made from the HRMS, to download as the firm's Excel. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('OT details') }} — {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-gray-500">{{ __('The TOESL sites\' monthly sheets, laid out as the firm\'s own, from the generated salary, attendance and Finance › Invoice.') }}</p>
        </div>
        <form method="GET" action="{{ route('payroll.ot-details') }}">
            <label class="text-sm text-gray-700">{{ __('Month') }}
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
            </label>
        </form>
    </div>

    <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <ul class="divide-y divide-gray-100">
            @foreach ($reports as $key => [$title, , $hint])
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <div>
                        <p class="font-medium text-gray-900">{{ __($title) }}</p>
                        <p class="text-sm text-gray-500">{{ __($hint) }}</p>
                    </div>
                    <a href="{{ route('payroll.ot-details.download', ['report' => $key, 'month' => $month->format('Y-m')]) }}"
                       class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><x-icon name="download" class="size-4" />{{ __('Download Excel') }}</a>
                </li>
            @endforeach
        </ul>
        <div class="border-t border-gray-200 px-5 py-3 text-xs text-gray-500">
            {{ __('Sites') }}: {{ $sites->map(fn ($c) => \App\Services\Payroll\OtDetails::siteName($c))->implode(', ') ?: __('none — a client is a TOESL site when its contract (Company › Client) is TOESL.') }}.
            {{ __('Org. Code comes from Company › Client › Client org code.') }}
        </div>
    </div>
</x-app-layout>
