{{-- Payroll › Bank Transfer › Check: every worker exactly as the file will have them; who is left out and why; confirm and make. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Finance') }}</x-slot>

    <x-section-tabs section="finance" />

    @php
        $money = fn ($n) => number_format((float) $n, 2);
        $types = ['N' => 'NEFT', 'I' => 'HDFC to HDFC', 'R' => 'RTGS'];
        $back = route('finance.bank', ['month' => $month->format('Y-m'), 'date' => $date->toDateString(), 'companies' => $companies->pluck('uuid')->all(), 'test' => $test ? 1 : null]);
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Check the bank file') }}</h2>
            <p class="text-sm text-gray-500">{{ __(':month salary, paid on :date: :companies', ['month' => $month->format('F Y'), 'date' => $date->format('d/m/Y'), 'companies' => $companies->pluck('establishment_name')->implode(', ')]) }}</p>
        </div>
        <a href="{{ $back }}" class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Back') }}</a>
    </div>

    <x-stat-strip :items="[
        ['label' => __('Workers paid'), 'value' => $check['count'], 'tone' => 'success'],
        ['label' => __('Total to send'), 'value' => '₹'.$money($check['total'])],
        ['label' => __('Left out'), 'value' => count($check['left_out']), 'tone' => count($check['left_out']) ? 'danger' : null],
    ]" />

    @if ($test)
        <div class="mb-3 rounded-md bg-warn-soft px-4 py-3 text-sm font-semibold text-warn ring-1 ring-amber-200">{{ __('TEST FILE: making it marks nothing paid and locks nothing. Do not upload it to pay salaries.') }}</div>
    @endif
    @foreach ($check['problems'] as $problem)
        <div class="mb-3 rounded-md bg-danger-soft px-4 py-3 text-sm text-danger ring-1 ring-red-200">{{ $problem }}</div>
    @endforeach

    @if ($check['left_out'])
        <div class="mb-6 rounded-lg bg-white shadow-sm ring-1 ring-red-200">
            <div class="border-b border-red-200 bg-danger-soft px-5 py-3">
                <h3 class="font-semibold text-danger">{{ __(':n worker(s) NOT in this file', ['n' => count($check['left_out'])]) }}</h3>
                <p class="text-sm text-danger">{{ __('They are not paid by this file. Fix the employee record (or the salary) and check again, or pay them in a later file.') }}</p>
            </div>
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr><th class="px-3 py-2">{{ __('Company') }}</th><th class="px-3 py-2">{{ __('Employee') }}</th><th class="px-3 py-2 text-right">{{ __('Net pay') }}</th><th class="px-3 py-2">{{ __('Why') }}</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($check['left_out'] as $line)
                        <tr>
                            <td class="px-3 py-2">{{ $line['company'] }}</td>
                            <td class="px-3 py-2">{{ $line['code'] }} · {{ $line['name'] }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">₹{{ $money($line['amount']) }}</td>
                            <td class="px-3 py-2 text-danger">{{ implode(' ', $line['errors']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="border-b border-gray-200 px-5 py-3">
            <h3 class="font-semibold text-gray-900">{{ __('In the file (:n)', ['n' => $check['count']]) }}</h3>
            <p class="text-sm text-gray-500">{{ __('Exactly what goes to the bank. Amounts are the net pay on each payslip, paise included.') }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-3 py-2">#</th>
                        <th class="px-3 py-2">{{ __('Type') }}</th>
                        <th class="px-3 py-2">{{ __('Employee') }}</th>
                        <th class="px-3 py-2">{{ __('Name to bank') }}</th>
                        <th class="px-3 py-2">{{ __('Account') }}</th>
                        <th class="px-3 py-2">{{ __('IFSC') }}</th>
                        <th class="px-3 py-2">{{ __('Bank') }}</th>
                        <th class="px-3 py-2 text-right">{{ __('Amount') }}</th>
                        <th class="px-3 py-2">{{ __('Narration') }}</th>
                        <th class="px-3 py-2">{{ __('Email') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($check['lines'] as $line)
                        <tr @class(['bg-warn-soft/40' => $line['notes']])>
                            <td class="px-3 py-2 text-gray-500">{{ $line['serial'] }}</td>
                            <td class="px-3 py-2"><span class="font-mono">{{ $line['type'] }}</span> <span class="text-xs text-gray-500">{{ $types[$line['type']] }}</span></td>
                            <td class="px-3 py-2">{{ $line['code'] }}<div class="text-xs text-gray-500">{{ $line['company'] }}</div></td>
                            <td class="px-3 py-2">{{ $line['name'] }}
                                @foreach ($line['notes'] as $note)<div class="text-xs text-warn">{{ $note }}</div>@endforeach
                            </td>
                            <td class="px-3 py-2 font-mono">{{ $line['account'] }}</td>
                            <td class="px-3 py-2 font-mono">{{ $line['ifsc'] }}</td>
                            <td class="px-3 py-2">{{ $line['bank'] }}</td>
                            <td class="px-3 py-2 text-right font-medium tabular-nums">{{ $money($line['amount']) }}</td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $line['narration'] }}</td>
                            <td class="px-3 py-2 text-xs">{{ $line['email'] }}</td>
                        </tr>
                    @empty
                        <x-empty-state colspan="10">{{ __('Nobody can be paid from what was chosen.') }}</x-empty-state>
                    @endforelse
                </tbody>
                @if ($check['count'])
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr><td colspan="7" class="px-3 py-2 text-right">{{ __('Total') }}</td><td class="px-3 py-2 text-right tabular-nums">{{ $money($check['total']) }}</td><td colspan="2"></td></tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($check['count'])
            <form method="POST" action="{{ route('finance.bank.store') }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4">
                @csrf
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                @foreach ($companies as $company)<input type="hidden" name="companies[]" value="{{ $company->uuid }}">@endforeach
                @foreach ($check['lines'] as $line)<input type="hidden" name="payslips[]" value="{{ $line['payslip_id'] }}">@endforeach
                <input type="hidden" name="total" value="{{ $check['total'] }}">
                @if ($test)<input type="hidden" name="test" value="1">@endif
                <div>
                    <label class="flex items-start gap-2 text-sm text-gray-800">
                        <input type="checkbox" name="confirm" value="1" required class="mt-0.5 rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                        <span>{{ __('I have checked it: pay :count worker(s), total Rs. :total, on :date.', ['count' => $check['count'], 'total' => $money($check['total']), 'date' => $date->format('d/m/Y')]) }}</span>
                    </label>
                    <x-input-error class="mt-1" :messages="$errors->get('confirm')" />
                    <p class="mt-1 text-xs text-gray-500">{{ $test ? __('Test file: nothing is marked paid or locked.') : __('Making the file marks these salaries as paid and locks them until the file is cancelled.') }}</p>
                </div>
                <button type="submit" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ $test ? __('Make TEST file') : __('Make bank file') }}</button>
            </form>
        @endif
    </div>
</x-app-layout>
