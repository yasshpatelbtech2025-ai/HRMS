<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    @php $money = fn ($n) => number_format((float) $n, 2); @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <a href="{{ route('payroll.index') }}" class="text-sm text-gray-600 hover:text-gray-900">← {{ __('Back to salary list') }}</a>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('payroll.wage-sheet', $sheet) }}" class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Wage sheet (Excel)') }}</a>
            <a href="{{ route('payroll.chart.export', [$sheet, 'format' => 'csv']) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('CSV') }}</a>
            <a href="{{ route('payroll.chart.export', $sheet) }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Excel') }}</a>
            <button type="button" onclick="window.print()" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Print') }}</button>
            {{-- Approving it: the director or an admin (config access.admin_only); undoing it: the director only (access.director_strict). --}}
            @if ($approval && ! \App\Support\CompanyAccess::canOpen($sheet->isApproved() ? 'payroll.unapprove' : 'payroll.approve'))
                @unless ($sheet->isApproved())
                    <span class="inline-flex items-center rounded-md bg-warn-soft px-3 py-2 text-sm font-medium text-warn">{{ __('Waiting for the director or an admin to approve') }}</span>
                @endunless
            @elseif ($approval)
                @if ($sheet->isApproved())
                    <form method="POST" action="{{ route('payroll.unapprove', $sheet) }}" data-confirm="{{ __('Undo the approval? Advance recoveries and loan installments recorded by it are reversed.') }}">
                        @csrf
                        @method('PUT')
                        <button class="rounded-md bg-amber-500 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-600">{{ __('Undo approval') }}</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('payroll.approve', $sheet) }}" data-confirm="{{ __('Approve this salary? Advance recoveries and loan installments on it will be recorded.') }}">
                        @csrf
                        @method('PUT')
                        <button class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Approve salary') }}</button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <div>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">{{ $approval ? __('Salary Approval') : __('Employee Salary Chart') }}</h2>
                <p class="text-sm text-gray-500">{{ $sheet->company->establishment_name }} · {{ $sheet->month->format('F Y') }}</p>
            </div>
            <span class="rounded-full px-3 py-1 text-sm font-medium {{ $sheet->isApproved() ? 'bg-success-soft text-success' : 'bg-warn-soft text-warn' }}">
                {{ $sheet->isApproved() ? __('Approved :date', ['date' => $sheet->approved_at->format('d-m-Y')]) : __('Not approved') }}
            </span>
        </div>
        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">

        @if ($chart['rows']->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-gray-500">{{ __('No payslips on this sheet.') }}</p>
        @else
            @php
                // The "Salary Generate" format: the same columns as the Excel download.
                $columns = $chart['columns'];
                $groups = collect($columns)->map(fn ($c) => $c[1])->chunkWhile(fn ($g, $k, $chunk) => $g === $chunk->last());
                $tone = ['Earnings' => 'bg-success-soft', 'Deductions' => 'bg-danger-soft', 'Employer Contribution' => 'bg-gray-100'];
                $strong = ['gross', 'total_earnings', 'total_deductions', 'net'];
                $show = fn ($key, $value) => match ($columns[$key][2]) {
                    'sl', 'text' => $value,
                    'days' => $value + 0,
                    default => $value ? $money($value) : '-',
                };
            @endphp
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-xs">
                    <thead class="bg-gray-50 text-center font-semibold text-gray-700">
                        <tr>
                            @foreach ($groups as $group)
                                @if ($group->first() === '')
                                    @foreach ($group as $key => $g)<th rowspan="2" class="{{ in_array($key, ['name', 'sl', 'code'], true) ? 'text-left' : '' }} {{ $key === 'net' ? 'border-l border-gray-200 bg-gray-100' : '' }} px-2 py-2 align-bottom">{{ __($columns[$key][0]) }}</th>@endforeach
                                @else
                                    <th colspan="{{ $group->count() }}" class="border-l border-gray-200 {{ $tone[$group->first()] }} px-2 py-1">{{ __($group->first()) }}</th>
                                @endif
                            @endforeach
                            <th rowspan="2" class="px-2 py-2 print:hidden"><span class="sr-only">{{ __('Payslip') }}</span></th>
                        </tr>
                        <tr>
                            @foreach ($columns as $key => [$heading, $group])
                                @if ($group !== '')<th class="border-l border-gray-100 {{ $tone[$group] }} px-2 py-1 {{ in_array($key, $strong, true) ? 'font-semibold' : 'font-medium' }}">{{ __($heading) }}</th>@endif
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-right">
                        @foreach ($chart['rows'] as $row)
                            <tr class="hover:bg-gray-50">
                                @foreach ($columns as $key => $c)
                                    <td class="{{ in_array($key, ['sl', 'name', 'code'], true) ? 'text-left' : '' }} {{ $key === 'name' ? 'whitespace-nowrap font-medium text-gray-900' : '' }} {{ $key === 'sl' ? 'text-gray-500' : '' }} {{ in_array($key, $strong, true) ? 'font-semibold '.($key === 'net' ? 'bg-gray-50 font-bold text-gray-900' : $tone[$c[1]]) : '' }} px-2 py-2">{{ $show($key, $row[$key] ?? 0) }}</td>
                                @endforeach
                                <td class="px-2 py-2 print:hidden"><a href="{{ route('payroll.payslips.show', $row['uuid']) }}" class="text-brand-600 hover:underline">{{ __('Payslip') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 text-right font-semibold">
                        <tr>
                            @foreach ($columns as $key => $c)
                                @if ($key === 'sl')
                                    <td colspan="3" class="px-2 py-2 text-left">{{ __('Total') }}</td>
                                @elseif (! in_array($key, ['name', 'code'], true))
                                    <td class="{{ $key === 'net' ? 'bg-gray-100 font-bold text-gray-900' : '' }} px-2 py-2">{{ $show($key, $chart['totals'][$key]) }}</td>
                                @endif
                            @endforeach
                            <td class="print:hidden"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
    </div>
</x-app-layout>
