{{-- Money › PF: a company's PF sheet for a salary month, from its payslips; Excel, PDF and the EPFO ECR file. --}}
<x-app-layout>
    <x-slot name="header">{{ __('PF') }}</x-slot>

    @php
        $money = fn ($n) => number_format((float) $n, 2);
        $input = 'mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $btn = 'inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50';
        $query = ['month' => $month->format('Y-m')];
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('PF') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Choose the company and the salary month to get its PF sheet from the generated salaries: wages, EE, EPS, ER and absent days per worker with the challan totals. Download it as Excel or PDF, or the ECR file to upload on the EPFO portal.') }}</p>
    </div>

    <form method="GET" action="{{ route('pf.index') }}" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200">
        <label class="text-xs font-medium text-gray-600">{{ __('Company') }}
            <select name="company" required class="{{ $input }} min-w-64">
                <option value="">{{ __('Choose a company') }}</option>
                @foreach ($companies as $c)
                    <option value="{{ $c->uuid }}" @selected($company?->is($c))>{{ $c->establishment_name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-medium text-gray-600">{{ __('Salary month') }}
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" required class="{{ $input }}">
        </label>
        <button class="inline-flex items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">{{ __('Show PF sheet') }}</button>
    </form>

    @if ($company && $sheet)
        <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4">
                <div>
                    <h3 class="font-semibold text-gray-900">{{ __('PF Contribution Statement') }}</h3>
                    <p class="text-sm text-gray-500">{{ $company->establishment_name }} &mdash; {{ $month->format('F Y') }}</p>
                </div>
                @if ($sheet['generated'])
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('pf.download', [$company, 'xlsx'] + $query) }}" class="{{ $btn }}"><x-icon name="download" class="h-4 w-4" /> {{ __('Excel') }}</a>
                        <a href="{{ route('pf.download', [$company, 'pdf'] + $query) }}" class="{{ $btn }}"><x-icon name="download" class="h-4 w-4" /> {{ __('PDF') }}</a>
                        @if ($ecr['lines']->isNotEmpty())
                            <a href="{{ route('pf.download', [$company, 'ecr'] + $query) }}" class="{{ $btn }}"><x-icon name="download" class="h-4 w-4" /> {{ __('ECR file (.txt)') }}</a>
                        @endif
                    </div>
                @endif
            </div>

            @if (! $sheet['generated'])
                <p class="px-5 py-6 text-sm text-amber-700">{{ __('No salary has been generated for :company for :month yet. Generate it at Payroll › Salary Generate, then come back here.', ['company' => $company->establishment_name, 'month' => $month->format('F Y')]) }}</p>
            @else
                @if ($ecr['missing']->isNotEmpty())
                    <div class="mx-5 mt-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                        <strong>{{ __(':n worker(s) have PF deducted but no 12-digit UAN, so they are left out of the ECR file:', ['n' => $ecr['missing']->count()]) }}</strong>
                        {{ $ecr['missing']->map(fn ($e) => trim(($e?->employee_code ?? '').' '.($e?->full_name ?? '')))->implode(', ') }}.
                        {{ __('Add their UAN in the employee\'s details and download the ECR again.') }}
                    </div>
                @endif

                <div class="overflow-x-auto px-5 py-4">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                            <tr>
                                @foreach (['Sr', 'Code', 'Name', 'UAN'] as $h)<th class="px-3 py-2">{{ __($h) }}</th>@endforeach
                                @foreach (['Gross', 'EPF wages', 'EPS wages', 'EDLI wages', 'EE (12%)', 'EPS (8.33%)', 'ER (3.67%)', 'Absent'] as $h)<th class="px-3 py-2 text-right">{{ __($h) }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($sheet['rows'] as $r)
                                <tr @class(['text-gray-400' => $r['ee'] <= 0])>
                                    <td class="px-3 py-1.5">{{ $loop->iteration }}</td>
                                    <td class="px-3 py-1.5">{{ $r['employee']?->employee_code }}</td>
                                    <td class="px-3 py-1.5">{{ $r['employee']?->full_name }}</td>
                                    <td class="px-3 py-1.5">{{ $r['employee']?->uan_code }}</td>
                                    @foreach (['gross', 'epf', 'eps', 'edli', 'ee', 'eps_share', 'er'] as $k)
                                        <td class="px-3 py-1.5 text-right tabular-nums">{{ $money($r[$k]) }}</td>
                                    @endforeach
                                    <td class="px-3 py-1.5 text-right tabular-nums">{{ $r['absent'] + 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>
                                <td colspan="4" class="px-3 py-2">{{ __('Total') }}</td>
                                @foreach (['gross', 'epf', 'eps', 'edli', 'ee', 'eps_share', 'er'] as $k)
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $money($sheet['sums'][$k]) }}</td>
                                @endforeach
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="grid gap-4 border-t border-gray-200 px-5 py-4 md:grid-cols-2">
                    <table class="text-sm">
                        <caption class="mb-2 text-left font-semibold text-gray-900">{{ __('Challan') }}</caption>
                        @foreach ($sheet['totals'] as $label => $amount)
                            <tr @class(['font-semibold' => in_array($label, ['TOTAL PF', 'AC 1'], true)])>
                                <td class="py-1 pr-6 text-gray-700">{{ $label }}</td>
                                <td class="py-1 text-right tabular-nums">{{ $money($amount) }}</td>
                            </tr>
                        @endforeach
                    </table>
                    <p class="text-xs text-gray-500">
                        {{ __('EE is the worker\'s 12%; EPS the employer\'s 8.33% pension share (on wages up to ₹15,000) and ER the employer\'s 3.67% EPF. AC 2 is 0.5% of EPF wages (at least ₹500) and AC 21 is 0.5% of EDLI wages. Workers in grey have no PF deducted this month and are not in the ECR file.') }}
                        <br><br>
                        {{ __('The ECR file has one line per worker in the EPFO format (UAN, name, gross, EPF / EPS / EDLI wages, EE, EPS, ER, absent days as NCP days), in whole rupees.') }}
                    </p>
                </div>
            @endif
        </section>
    @endif
</x-app-layout>
