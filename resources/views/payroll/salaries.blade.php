<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    @php $filters = array_filter(['salary_month' => $month, 'company' => $company?->uuid, 'search' => request('search')]); @endphp
    <div x-data="{ filtersOpen: @js($month || $company) }">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Employee salary') }}</h2>
            <div class="flex flex-wrap gap-2">
                @if ($month && $payslips->total())
                    {{-- The whole filtered month, not just this page. --}}
                    <a href="{{ route('payroll.salaries.download', $filters) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Download all (ZIP)') }}</a>
                    <form method="POST" action="{{ route('payroll.salaries.email', $filters) }}"
                          onsubmit="return confirm(@js(trans_choice('{1} Email the payslip to the employee?|[2,*] Email these :count payslips to the employees? Only approved salaries are sent.', $payslips->total(), ['count' => $payslips->total()])))">
                        @csrf
                        <button class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Email all') }}</button>
                    </form>
                @endif
                <button type="button" x-on:click="filtersOpen = ! filtersOpen" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Filter') }}</button>
            </div>
        </div>
        @unless ($month)
            <p class="mb-3 text-sm text-gray-500">{{ __('Pick a salary month in Filter to download or email a month\'s payslips together.') }}</p>
        @endunless
        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">

        <form method="GET" action="{{ route('payroll.salaries') }}" x-show="filtersOpen" x-transition class="flex flex-wrap items-end gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4" style="display: none;">
            <input type="month" name="salary_month" value="{{ $month }}" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" aria-label="{{ __('Salary month') }}">
            <select name="company" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" aria-label="{{ __('Company') }}">
                <option value="">{{ __('All companies') }}</option>
                @foreach ($companies as $option)
                    <option value="{{ $option->uuid }}" @selected($option->is($company))>{{ $option->label }}</option>
                @endforeach
            </select>
            <button class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Find') }}</button>
            <a href="{{ route('payroll.salaries') }}" class="rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">{{ __('Reset') }}</a>
        </form>

        @php $exportQuery = $filters; @endphp
        <x-list-toolbar :action="route('payroll.salaries')" :per-page="$perPage" copy print :exports="[
            __('CSV') => route('payroll.salaries.export', ['format' => 'csv'] + $exportQuery),
            __('Excel') => route('payroll.salaries.export', ['format' => 'xlsx'] + $exportQuery),
            __('PDF') => route('payroll.salaries.export', ['format' => 'pdf'] + $exportQuery),
        ]" />

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        @foreach (['Sl', 'Company name', 'Employee name', 'Salary month', 'Total salary', 'Action'] as $heading)
                            @if ($sortKey = ['Employee name' => 'employee', 'Salary month' => 'month', 'Total salary' => 'total'][$heading] ?? null)
                                <x-sort-header :column="$sortKey" class="px-4 py-3">{{ __($heading) }}</x-sort-header>
                            @else
                                <th class="px-4 py-3 {{ $heading === 'Action' ? 'print:hidden' : '' }}">{{ __($heading) }}</th>
                            @endif
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($payslips as $payslip)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-gray-500">{{ $payslips->firstItem() + $loop->index }}</td>
                            <td class="px-4 py-3">{{ $payslip->company->label }}</td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-gray-900">{{ $payslip->employee->full_name }}</span>
                                @if ($payslip->emailed_at)
                                    <span class="block text-xs text-gray-500" title="{{ $payslip->emailed_to }}">{{ __('Emailed :date', ['date' => $payslip->emailed_at->format('d M Y')]) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $payslip->month->format('Y-m') }}</td>
                            <td class="px-4 py-3 font-semibold">{{ number_format((float) $payslip->net_pay, 2) }}</td>
                            <td class="px-4 py-3 print:hidden">
                                <div class="flex flex-wrap gap-1">
                                    <a href="{{ route('payroll.payslips.show', $payslip) }}" class="rounded-md bg-brand-600 px-2 py-1 text-xs font-semibold text-white hover:bg-brand-700">{{ __('Payslip') }}</a>
                                    <a href="{{ route('payroll.payslips.pdf', $payslip) }}" class="rounded-md bg-brand-600 px-2 py-1 text-xs font-semibold text-white hover:bg-brand-700">{{ __('Download PDF') }}</a>
                                    @php($why = ! $payslip->sheet->isApproved() ? __('Approve the salary of this month first, then email the payslip.') : (blank(trim((string) $payslip->employee->email)) ? __('No email on the employee: add it on the employee first.') : null))
                                    <form method="POST" action="{{ route('payroll.payslips.email', $payslip) }}">
                                        @csrf
                                        <button @disabled($why) class="rounded-md border border-gray-300 px-2 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50" title="{{ $why ?? __('Send to :email', ['email' => $payslip->employee->email]) }}">{{ $payslip->emailed_at ? __('Email again') : __('Email') }}</button>
                                    </form>
                                    @unless ($payslip->sheet->isApproved())
                                        <form method="POST" action="{{ route('payroll.payslips.regenerate', $payslip) }}">
                                            @csrf
                                            @method('PUT')
                                            <button class="rounded-md border border-gray-300 px-2 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50">{{ __('Regenerate') }}</button>
                                        </form>
                                    @endunless
                                </div>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="6" icon="inbox">{{ __('No payslips yet. Generate salary on the Salary Generate tab.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-list-footer :paginator="$payslips" />
    </div>
    </div>
</x-app-layout>
