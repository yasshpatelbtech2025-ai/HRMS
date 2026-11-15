{{--
    Employee › Full & Final: company and employee on the left; the settlement sheet on the right,
    laid out like the firm's Excel sheet, filled in and editable, with the totals worked out as you type.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    @php
        $select = 'mt-1.5 block w-full rounded-md border-line-strong bg-surface text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20';
        $cell = 'block w-full rounded border-line bg-surface px-2 py-1 text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20';
        $num = $cell.' text-right tabular-nums';
        $pad = fn (array $rows, int $n, array $blank) => array_pad(array_values($rows), $n, $blank);
        $state = $values ? array_merge($values, [
            'earnings' => $pad($values['earnings'] ?? [], \App\Support\FullAndFinal::EARNING_ROWS, ['label' => '', 'standard' => 0, 'previous' => 0, 'last' => 0]),
            'deductions' => $pad($values['deductions'] ?? [], \App\Support\FullAndFinal::DEDUCTION_ROWS, ['label' => '', 'amount' => 0]),
        ]) : [];
        $month = fn (?string $m) => $m ? \Carbon\CarbonImmutable::parse($m.'-01')->format('M-y') : '';
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Full & Final') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Choose the employee. The settlement sheet is filled in from their record and the payslips of their last two months; change anything you need, then save it or download the Excel sheet.') }}</p>
    </div>

    <div class="grid grid-cols-1 gap-4 xl:grid-cols-[18rem_1fr]">
        <aside class="self-start rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200">
            <form method="GET" action="{{ route('employees.full-final') }}" class="space-y-4">
                <div>
                    <label for="ff-company" class="block text-13 font-medium text-ink-2">{{ __('Company') }}</label>
                    <select id="ff-company" name="company" onchange="this.form.employee.value = ''; this.form.submit()" class="{{ $select }}">
                        <option value="">{{ __('-- Choose a company --') }}</option>
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="ff-employee" class="block text-13 font-medium text-ink-2">{{ __('Employee') }}</label>
                    <select id="ff-employee" name="employee" onchange="this.form.submit()" class="{{ $select }}" @disabled(! $company)>
                        <option value="">{{ $company ? __('-- Choose an employee --') : __('Choose a company first') }}</option>
                        @foreach ($employees as $option)
                            <option value="{{ $option->uuid }}" @selected($employee?->is($option))>{{ $option->employee_code }} - {{ $option->full_name }}{{ $option->separation_date ? ' ('.__('left :date', ['date' => $option->separation_date->format('d M Y')]).')' : '' }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-ink-3">{{ __('Employees who have left are listed first.') }}</p>
                </div>
                <noscript><button class="rounded-md border border-line-strong px-3 py-1.5 text-sm">{{ __('Show') }}</button></noscript>
            </form>

            @if ($employee)
                <div class="mt-4 space-y-2 border-t border-line pt-4 text-xs text-ink-3">
                    @if ($saved)
                        <p>{{ __('Saved :when by :who.', ['when' => $saved->updated_at->format('d M Y, H:i'), 'who' => $saved->editor?->name ?? __('someone')]) }}</p>
                    @elseif (! empty($values['payslips']))
                        <p>{{ __('Filled in from the payslips of :months.', ['months' => implode(' and ', $values['payslips'])]) }}</p>
                    @else
                        <p>{{ __('No payslip for these two months yet: the month columns start at 0.') }}</p>
                    @endif
                    @if ($hasSaved)
                        <a href="{{ route('employees.full-final', ['employee' => $employee->uuid, 'fresh' => 1]) }}" class="font-medium text-primary hover:underline">{{ __('Start again from the employee record') }}</a>
                    @endif
                    @if (! $employee->separation_date)
                        <p class="rounded-md bg-amber-50 px-2 py-1.5 text-amber-800">{{ __('This employee has no separation date: the sheet uses today as the date of relieving.') }}</p>
                    @endif
                </div>
            @endif
        </aside>

        <section class="min-w-0 rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            @if (! $employee)
                <x-empty-state :title="__('Choose an employee')" icon="users">{{ __('Pick the company and the employee on the left to fill in the Full & Final sheet.') }}</x-empty-state>
            @else
                <form method="POST" action="{{ route('employees.full-final.save', $employee) }}" x-data="fullFinal(@js($state))" class="space-y-5">
                    @csrf
                    <input type="hidden" name="basic_da" :value="v.basic_da">
                    <template x-for="p in v.payslips || []"><input type="hidden" name="payslips[]" :value="p"></template>

                    @if ($errors->any())
                        <div class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ __('Some figures could not be saved: :first', ['first' => $errors->first()]) }}</div>
                    @endif

                    <div class="rounded-md border border-line">
                        <h3 class="border-b border-line bg-sunken px-4 py-2 text-center font-semibold text-ink">{{ __('Full & Final Settlement') }}</h3>

                        {{-- Employee details --}}
                        <div class="grid grid-cols-1 gap-x-6 gap-y-3 p-4 sm:grid-cols-2">
                            <p class="text-sm font-semibold text-ink sm:col-span-2">{{ __('Employee Details:') }}</p>
                            @foreach (['name' => 'Name', 'code' => 'Emp No.', 'designation' => 'Designation & Department'] as $key => $label)
                                <label class="block text-13 text-ink-2 @if ($key === 'designation') sm:col-span-2 @endif">{{ __($label) }}
                                    <input name="{{ $key }}" x-model="v.{{ $key }}" class="{{ $cell }} mt-1">
                                </label>
                            @endforeach
                            <label class="block text-13 text-ink-2">{{ __('Date of Joining') }}<input type="date" name="joining" x-model="v.joining" class="{{ $cell }} mt-1"></label>
                            <label class="block text-13 text-ink-2">{{ __('Date of Relieving') }}<input type="date" name="relieving" x-model="v.relieving" class="{{ $cell }} mt-1"></label>
                            <label class="block text-13 text-ink-2">{{ __('Date of Resignation') }}<input type="date" name="resignation" x-model="v.resignation" class="{{ $cell }} mt-1"></label>
                            <div class="text-13 text-ink-2">{{ __('Service Period') }}<p class="mt-1 py-1 text-sm font-medium text-ink"><span x-text="service().toFixed(1)"></span> {{ __('years') }}</p></div>
                            <label class="block text-13 text-ink-2">{{ __('Paid Days') }}<input type="number" step="any" min="0" name="paid_days" x-model="v.paid_days" class="{{ $num }} mt-1"></label>
                            <label class="block text-13 text-ink-2">{{ __('Pr.Month Arrears') }}<input type="number" step="any" name="arrears" x-model="v.arrears" class="{{ $num }} mt-1"></label>
                            <label class="block text-13 text-ink-2">{{ __('Notice Days Short') }}<input type="number" step="any" min="0" name="notice_days" x-model="v.notice_days" x-on:input="noticeChanged()" class="{{ $num }} mt-1"></label>
                            <label class="block text-13 text-ink-2">{{ __('Basic (monthly, for leave, notice and C OFF)') }}<input type="number" step="any" min="0" name="basic" x-model="v.basic" class="{{ $num }} mt-1"></label>
                        </div>

                        {{-- Earnings and deductions --}}
                        <div class="overflow-x-auto border-t border-line">
                            <table class="w-full min-w-[54rem] text-sm">
                                <thead class="bg-sunken text-left text-xs text-ink-2">
                                    <tr>
                                        <th class="px-2 py-2 font-semibold">{{ __('Earnings:') }}</th>
                                        <th class="w-28 px-2 py-2 text-right font-semibold">{{ __('Standard') }}</th>
                                        <th class="w-32 px-2 py-2 text-right font-semibold"><input type="month" name="previous_month" x-model="v.previous_month" class="{{ $cell }} text-right" title="{{ __('Salary for') }}"></th>
                                        <th class="w-32 px-2 py-2 text-right font-semibold"><input type="month" name="last_month" x-model="v.last_month" class="{{ $cell }} text-right" title="{{ __('Salary for') }}"></th>
                                        <th class="w-28 px-2 py-2 text-right font-semibold">{{ __('Total Earning') }}</th>
                                        <th class="border-l border-line px-2 py-2 font-semibold">{{ __('Deduction') }}</th>
                                        <th class="w-28 px-2 py-2 text-right font-semibold">{{ __('Amount') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <template x-for="(row, i) in v.earnings" :key="i">
                                        <tr>
                                            <td class="px-2 py-1"><input :name="`earnings[${i}][label]`" x-model="row.label" class="{{ $cell }}"></td>
                                            <td class="px-2 py-1"><input type="number" step="any" :name="`earnings[${i}][standard]`" x-model="row.standard" class="{{ $num }}"></td>
                                            <td class="px-2 py-1"><input type="number" step="any" :name="`earnings[${i}][previous]`" x-model="row.previous" class="{{ $num }}"></td>
                                            <td class="px-2 py-1"><input type="number" step="any" :name="`earnings[${i}][last]`" x-model="row.last" class="{{ $num }}"></td>
                                            <td class="px-2 py-1 text-right tabular-nums" x-text="money(n(row.previous) + n(row.last))"></td>
                                            <td class="border-l border-line px-2 py-1"><template x-if="v.deductions[i]"><input :name="`deductions[${i}][label]`" x-model="v.deductions[i].label" class="{{ $cell }}"></template></td>
                                            <td class="px-2 py-1"><template x-if="v.deductions[i]"><input type="number" step="any" :name="`deductions[${i}][amount]`" x-model="v.deductions[i].amount" class="{{ $num }}"></template></td>
                                        </tr>
                                    </template>
                                </tbody>
                                <tfoot class="border-t-2 border-line-strong font-semibold text-ink">
                                    <tr>
                                        <td class="px-2 py-2">{{ __('Total (A)') }}</td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(sum('standard'))"></td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(sum('previous'))"></td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(sum('last'))"></td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(totalA())"></td>
                                        <td class="border-l border-line px-2 py-2">{{ __('Total') }}</td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(deductions())"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 py-2" colspan="4">{{ __('Total') }} <span class="font-normal text-ink-3">{{ __('(Total (A) + previous month arrears)') }}</span></td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(total())"></td>
                                        <td class="border-l border-line" colspan="2"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        {{-- Leave encashment --}}
                        <div class="overflow-x-auto border-t border-line">
                            <table class="w-full min-w-[40rem] text-sm">
                                <thead class="bg-sunken text-left text-xs text-ink-2">
                                    <tr>
                                        <th class="px-2 py-2 font-semibold">{{ __('Leave Encashment :') }}</th>
                                        <th class="w-32 px-2 py-2 text-right font-semibold">{{ __('Days / hours') }}</th>
                                        <th class="w-32 px-2 py-2 text-right font-semibold">{{ __('Amount') }}</th>
                                        <th class="px-2 py-2 font-semibold">{{ __('Remarks') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    <tr>
                                        <td class="px-2 py-1">{{ __('PL') }}</td>
                                        <td class="px-2 py-1"><input type="number" step="any" min="0" name="pl_days" x-model="v.pl_days" class="{{ $num }}"></td>
                                        <td class="px-2 py-1 text-right tabular-nums" x-text="money(pl())"></td>
                                        <td class="px-2 py-1 text-ink-3">(Basic * Days / 26)</td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 py-1">{{ __('C OFF(HRS)') }}</td>
                                        <td class="px-2 py-1"><input type="number" step="any" min="0" name="coff_hours" x-model="v.coff_hours" class="{{ $num }}"></td>
                                        <td class="px-2 py-1 text-right tabular-nums" x-text="money(coff())"></td>
                                        <td class="px-2 py-1 text-ink-3">(Basic /31/8*HRS )</td>
                                    </tr>
                                    <tr class="font-semibold">
                                        <td class="px-2 py-2" colspan="2">{{ __('Total (B)') }}</td>
                                        <td class="px-2 py-2 text-right tabular-nums" x-text="money(pl() + coff())"></td>
                                        <td></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {{-- Net --}}
                        <dl class="grid grid-cols-1 gap-2 border-t border-line p-4 text-sm sm:max-w-md">
                            <div class="flex justify-between"><dt>{{ __('Total Earnings (A+B)') }}</dt><dd class="tabular-nums" x-text="money(earned())"></dd></div>
                            <div class="flex justify-between"><dt>{{ __('Total Deductions') }}</dt><dd class="tabular-nums" x-text="money(deductions())"></dd></div>
                            <div class="flex justify-between rounded bg-amber-50 px-2 py-1.5 text-base font-bold text-ink"><dt>{{ __('Net Payable') }}</dt><dd class="tabular-nums" x-text="money(Math.round(earned() - deductions()))"></dd></div>
                        </dl>

                        {{-- Other eligibilities --}}
                        <div class="space-y-2 border-t border-line p-4 text-sm">
                            <p class="font-semibold text-ink">{{ __('Other Eligibilities :') }} <span class="font-normal text-ink-3">{{ __('(Not part of this Full & Final settlement sheet)') }}</span></p>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <p>{{ __('Service for Gratuity (yrs)') }}: <span class="font-medium" x-text="gratuity()[0] ?? 'NA'"></span></p>
                                <p>{{ __('Gratuity amount (Rs.)') }}: <span class="font-medium" x-text="gratuity()[1] === null ? 'NA' : money(gratuity()[1])"></span></p>
                            </div>
                            <p class="text-xs text-ink-3">{{ __('Gratuity: after 5 years; 15 days of Basic + DA (:amount a month) for each year, a last part-year over 6 months counting as a year; up to Rs. 20 lakh.', ['amount' => number_format((float) ($values['basic_da'] ?? 0), 2)]) }}</p>
                            <label class="block text-13 text-ink-2 sm:max-w-md">{{ __('PF :') }}<input name="pf" x-model="v.pf" class="{{ $cell }} mt-1"></label>
                        </div>
                    </div>

                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="submit" name="action" value="save" class="rounded-md border border-line-strong bg-surface px-4 py-2 text-sm font-semibold text-ink hover:bg-sunken">{{ __('Save') }}</button>
                        <x-primary-button name="action" value="download">{{ __('Save and download Excel') }}</x-primary-button>
                    </div>
                </form>

                <script>
                    function fullFinal(v) {
                        return {
                            v,
                            n: (x) => parseFloat(x) || 0,
                            money: (x) => (Math.round(x * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                            sum(key) { return this.v.earnings.reduce((s, r) => s + this.n(r[key]), 0); },
                            totalA() { return this.sum('previous') + this.sum('last'); },
                            total() { return this.totalA() + this.n(this.v.arrears); },
                            pl() { return this.n(this.v.basic) * this.n(this.v.pl_days) / 26; },
                            coff() { return this.n(this.v.basic) / 31 / 8 * this.n(this.v.coff_hours); },
                            earned() { return this.total() + this.pl() + this.coff(); },
                            deductions() { return this.v.deductions.reduce((s, r) => s + this.n(r.amount), 0); },
                            days() {
                                if (! this.v.joining || ! this.v.relieving) return null;
                                return (new Date(this.v.relieving) - new Date(this.v.joining)) / 86400000 + 1;
                            },
                            service() { const d = this.days(); return d === null ? 0 : Math.round(d / 365.25 * 10) / 10; },
                            gratuity() {
                                if (! this.v.joining || ! this.v.relieving) return [null, null];
                                const from = new Date(this.v.joining), to = new Date(this.v.relieving); to.setDate(to.getDate() + 1);
                                let years = to.getFullYear() - from.getFullYear();
                                const at = (y, m = 0) => { const d = new Date(from); d.setFullYear(d.getFullYear() + y); d.setMonth(d.getMonth() + m); return d; };
                                if (at(years) > to) years--;
                                if (years < 5) return [null, null];
                                if (at(years, 6) < to) years++;
                                return [years, Math.min({{ \App\Support\FullAndFinal::GRATUITY_CAP }}, Math.round(this.n(this.v.basic_da) * 15 / 26 * years))];
                            },
                            // Notice days short: Basic × days ÷ 26 into the "Notice Days Short" deduction (still editable).
                            noticeChanged() {
                                const row = this.v.deductions.find((r) => /notice/i.test(r.label || ''));
                                if (row) row.amount = Math.round(this.n(this.v.basic) * this.n(this.v.notice_days) / 26 * 100) / 100;
                            },
                        };
                    }
                </script>
            @endif
        </section>
    </div>
</x-app-layout>
