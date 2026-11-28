<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    @php
        $p = $payslip;
        $e = $p->employee;
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <div>
            <a href="{{ route('payroll.salaries', ['salary_month' => $p->month->format('Y-m')]) }}" class="text-sm text-gray-600 hover:text-gray-900">← {{ __('Back to employee salary') }}</a>
            @if ($p->emailed_at)
                <p class="text-xs text-gray-500">{{ __('Emailed to :email on :date', ['email' => $p->emailed_to, 'date' => $p->emailed_at->format('d M Y H:i')]) }}</p>
            @elseif (! $p->sheet->isApproved())
                <p class="text-xs text-gray-500">{{ __('It can be emailed to the employee once the salary is approved.') }}</p>
            @elseif (blank($e->email))
                <p class="text-xs text-gray-500">{{ __('Add an email on the employee to email them this payslip.') }}</p>
            @endif
        </div>
        <div class="flex gap-2">
            @unless ($p->sheet->isApproved())
                <form method="POST" action="{{ route('payroll.payslips.regenerate', $p) }}">
                    @csrf
                    @method('PUT')
                    <button class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Regenerate') }}</button>
                </form>
            @endunless
            {{-- Always shown: greyed out, with the reason, until it can be sent. --}}
            @php($why = ! $p->sheet->isApproved() ? __('Approve the salary of this month first, then email the payslip.') : (blank(trim((string) $e->email)) ? __('No email on the employee: add it on the employee first.') : null))
            <form method="POST" action="{{ route('payroll.payslips.email', $p) }}">
                @csrf
                <button @disabled($why) class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" title="{{ $why ?? __('Send to :email', ['email' => $e->email]) }}">{{ $p->emailed_at ? __('Email again') : __('Email to employee') }}</button>
            </form>
            <button type="button" onclick="window.print()" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Print') }}</button>
            <a href="{{ route('payroll.payslips.pdf', $p) }}" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Download PDF') }}</a>
        </div>
    </div>

    <article class="mx-auto max-w-3xl rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200 print:max-w-none print:p-0 print:shadow-none print:ring-0">
        @include('payroll._wage-slip', ['payslip' => $p])
    </article>

    @if ($print)
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</x-app-layout>
