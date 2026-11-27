{{--
    Payroll › Salary Calculator: a salary split into the TOESL structure (Basic, HRA, Conveyance, Bonus, Leave),
    with PF, ESIC, PT, net pay and CTC, worked out in the browser as the figures are typed.

    Basic is the Basic % of the gross, but never under the minimum wage (per day × 26). Bonus and Leave are a % of
    Basic (or of the minimum wage), HRA a % of Basic, and Conveyance the balance, so the parts add up to the gross.
    The five calculators (as in the TOESL wage sheet):
      gross        the gross entered includes Bonus and Leave
      net          the net payable entered; the gross (with Bonus and Leave) is found to give it
      no-bonus     the gross excludes Bonus (it is paid separately, in the CTC)
      no-leave     the gross excludes Leave (likewise)
      no-both      the gross excludes both
    Deductions follow the wage sheets: PF 12% of Basic up to the 25,000 ceiling (employer 13%), ESIC 0.75% (employer
    3.25%) while its wage is up to 21,000, PT 200 from a gross of 12,000 (Gujarat). Each earning is rounded to the
    rupee, as is the net.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    @php $input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500'; @endphp

    <div x-data="salaryCalculator()" x-cloak>
        <h2 class="mb-4 text-2xl font-bold text-gray-900">{{ __('Salary Calculator') }}</h2>

        <div class="mb-4 flex flex-wrap gap-2" role="tablist" aria-label="{{ __('Calculator') }}">
            <template x-for="(label, key) in modes" :key="key">
                <button type="button" role="tab" x-on:click="mode = key" :aria-selected="mode === key"
                        :class="mode === key ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50'"
                        class="rounded-md px-3 py-2 text-sm font-medium shadow-sm ring-1" x-text="label"></button>
            </template>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
                <x-form-row :label="__('Amount')" for="calc-amount">
                    <input type="number" id="calc-amount" min="0" step="1" x-model.number="amount" class="{{ $input }}">
                    <p class="mt-1 text-xs text-gray-500" x-text="mode === 'net' ? @js(__('Net payable a month')) : (mode === 'gross' ? @js(__('Gross a month, with Bonus and Leave')) : @js(__('Gross a month, without')) + ' ' + excluded())"></p>
                </x-form-row>
                <div class="grid grid-cols-2 gap-3">
                    <x-form-row :label="__('Basic % of gross')" for="calc-basic">
                        <input type="number" id="calc-basic" min="0" max="100" step="0.01" x-model.number="basicPercent" class="{{ $input }}">
                    </x-form-row>
                    <x-form-row :label="__('Minimum wage / day')" for="calc-min">
                        <input type="number" id="calc-min" min="0" step="0.01" x-model.number="minimumWage" class="{{ $input }}">
                    </x-form-row>
                    <x-form-row :label="__('HRA % of Basic')" for="calc-hra">
                        <input type="number" id="calc-hra" min="0" step="0.01" x-model.number="hraPercent" class="{{ $input }}">
                    </x-form-row>
                    <x-form-row :label="__('Bonus %')" for="calc-bonus">
                        <input type="number" id="calc-bonus" min="0" step="0.01" x-model.number="bonusPercent" class="{{ $input }}">
                    </x-form-row>
                    <x-form-row :label="__('Leave %')" for="calc-leave">
                        <input type="number" id="calc-leave" min="0" step="0.01" x-model.number="leavePercent" class="{{ $input }}">
                    </x-form-row>
                    <x-form-row :label="__('Bonus & Leave on')" for="calc-on">
                        <select id="calc-on" x-model="bonusOn" class="{{ $input }}">
                            <option value="basic">{{ __('Basic') }}</option>
                            <option value="minimum">{{ __('Minimum wage') }}</option>
                        </select>
                    </x-form-row>
                    <x-form-row :label="__('ESIC on')" for="calc-esi">
                        <select id="calc-esi" x-model="esiOn" class="{{ $input }}">
                            <option value="basic">{{ __('Basic') }}</option>
                            <option value="gross">{{ __('Gross') }}</option>
                        </select>
                    </x-form-row>
                    <x-form-row :label="__('PT')" for="calc-pt">
                        <select id="calc-pt" x-model="pt" class="{{ $input }}">
                            <option value="gujarat">{{ __('Gujarat (200)') }}</option>
                            <option value="none">{{ __('None') }}</option>
                        </select>
                    </x-form-row>
                </div>
                <p class="text-xs text-gray-500">{{ __('Conveyance is the balance, so the parts add up to the gross. Basic is never under the minimum wage × 26.') }}</p>
            </div>

            <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200 lg:col-span-2">
                <template x-if="r">
                    <div>
                        <div x-show="r.warning" class="border-b border-warn/40 bg-warn-soft px-5 py-3 text-sm text-warn" x-text="r.warning"></div>
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                                <tr><th class="px-5 py-3">{{ __('Salary structure') }}</th><th class="px-5 py-3 text-right">{{ __('Per month') }}</th><th class="px-5 py-3 text-right">{{ __('Per day (÷ 26)') }}</th><th class="px-5 py-3 text-right">{{ __('Per year') }}</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <template x-for="line in r.earnings" :key="line.label">
                                    <tr>
                                        <td class="px-5 py-2.5" x-text="line.label"></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(line.amount)"></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums text-gray-500" x-text="money(line.amount / 26, 2)"></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums text-gray-500" x-text="money(line.amount * 12)"></td>
                                    </tr>
                                </template>
                                <tr class="bg-gray-50 font-semibold">
                                    <td class="px-5 py-2.5">{{ __('Gross') }}</td>
                                    <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(r.gross)"></td>
                                    <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(r.gross / 26, 2)"></td>
                                    <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(r.gross * 12)"></td>
                                </tr>
                                <template x-for="line in r.deductions" :key="line.label">
                                    <tr class="text-danger">
                                        <td class="px-5 py-2.5" x-text="'− ' + line.label"></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(line.amount, 2)"></td>
                                        <td></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(line.amount * 12)"></td>
                                    </tr>
                                </template>
                                <tr class="bg-brand-50 text-base font-bold">
                                    <td class="px-5 py-3">{{ __('Net payable') }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums" x-text="money(r.net)"></td>
                                    <td></td>
                                    <td class="px-5 py-3 text-right tabular-nums" x-text="money(r.net * 12)"></td>
                                </tr>
                                <template x-for="line in r.outside" :key="line.label">
                                    <tr class="text-gray-600">
                                        <td class="px-5 py-2.5" x-text="'+ ' + line.label"></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(line.amount, 2)"></td>
                                        <td></td>
                                        <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(line.amount * 12)"></td>
                                    </tr>
                                </template>
                                <tr class="bg-gray-50 font-semibold">
                                    <td class="px-5 py-2.5">{{ __('CTC') }}</td>
                                    <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(r.ctc)"></td>
                                    <td></td>
                                    <td class="px-5 py-2.5 text-right tabular-nums" x-text="money(r.ctc * 12)"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
                <p x-show="! r" class="px-5 py-10 text-center text-sm text-gray-500">{{ __('Enter an amount.') }}</p>
            </div>
        </div>
    </div>

    <script>
        function salaryCalculator() {
            const round = (n) => Math.round(n + 1e-9);
            return {
                modes: {
                    gross: @js(__('Only gross')), net: @js(__('Only net payable')), 'no-bonus': @js(__('Excluding bonus')),
                    'no-leave': @js(__('Excluding leave')), 'no-both': @js(__('Excluding leave & bonus')),
                },
                mode: 'gross', amount: 40000, basicPercent: 50, minimumWage: 534.5, hraPercent: 40,
                bonusPercent: 8.33, leavePercent: 5, bonusOn: 'basic', esiOn: 'basic', pt: 'gujarat',

                excluded() {
                    return { 'no-bonus': @js(__('Bonus')), 'no-leave': @js(__('Leave')), 'no-both': @js(__('Bonus and Leave')) }[this.mode] ?? '';
                },
                money(n, decimals = 0) {
                    return '₹' + Number(n).toLocaleString('en-IN', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
                },

                // The split of a gross, with the deductions, net and CTC.
                split(gross) {
                    const withBonus = this.mode === 'gross' || this.mode === 'net' || this.mode === 'no-leave';
                    const withLeave = this.mode === 'gross' || this.mode === 'net' || this.mode === 'no-bonus';
                    const minimum = round((Number(this.minimumWage) || 0) * 26);
                    const basic = Math.max(round(gross * (Number(this.basicPercent) || 0) / 100), minimum);
                    const base = this.bonusOn === 'minimum' && minimum ? minimum : basic;
                    const bonus = round(base * (Number(this.bonusPercent) || 0) / 100);
                    const leave = round(base * (Number(this.leavePercent) || 0) / 100);
                    const hra = round(basic * (Number(this.hraPercent) || 0) / 100);
                    const inGross = basic + hra + (withBonus ? bonus : 0) + (withLeave ? leave : 0);
                    const conveyance = gross - inGross;

                    const pfWage = Math.min(basic, 25000);
                    const pf = round(pfWage * 0.12);
                    const esiWage = this.esiOn === 'gross' ? gross : basic;
                    const esi = esiWage <= 21000 ? Math.ceil(esiWage * 0.0075) : 0;
                    const pt = this.pt === 'gujarat' && gross >= 12000 ? 200 : 0;
                    const employerPf = round(pfWage * 0.13);
                    const employerEsi = esiWage <= 21000 ? Math.ceil(esiWage * 0.0325) : 0;
                    const outsideGross = (withBonus ? 0 : bonus) + (withLeave ? 0 : leave);

                    const earnings = [{ label: @js(__('Basic')), amount: basic }, { label: @js(__('HRA')), amount: hra }, { label: @js(__('Conveyance')), amount: conveyance }];
                    if (withBonus) earnings.push({ label: @js(__('Bonus')), amount: bonus });
                    if (withLeave) earnings.push({ label: @js(__('Leave')), amount: leave });
                    const outside = [];
                    if (! withBonus) outside.push({ label: @js(__('Bonus (paid separately)')), amount: bonus });
                    if (! withLeave) outside.push({ label: @js(__('Leave (paid separately)')), amount: leave });
                    outside.push({ label: @js(__('Employer PF 13%')), amount: employerPf });
                    if (employerEsi) outside.push({ label: @js(__('Employer ESIC 3.25%')), amount: employerEsi });

                    const deductions = [{ label: @js(__('PF 12%')), amount: pf }];
                    if (esi) deductions.push({ label: @js(__('ESIC 0.75%')), amount: esi });
                    if (pt) deductions.push({ label: @js(__('PT')), amount: pt });

                    let warning = '';
                    if (conveyance < 0) warning = @js(__('Basic, HRA, Bonus and Leave come to more than the gross: lower the HRA % or the Basic %.'));
                    else if (basic > round(gross * (Number(this.basicPercent) || 0) / 100)) warning = @js(__('Basic is raised to the minimum wage × 26.'));

                    return {
                        gross, earnings, deductions, outside, warning,
                        net: round(gross - pf - esi - pt),
                        ctc: gross + outsideGross + employerPf + employerEsi,
                    };
                },

                get r() {
                    const amount = Number(this.amount) || 0;
                    if (amount <= 0) return null;
                    if (this.mode !== 'net') return this.split(round(amount));
                    // The lowest gross whose net payable is at least the amount.
                    for (let gross = round(amount); gross <= amount * 2; gross++) {
                        const result = this.split(gross);
                        if (result.net >= amount) return result;
                    }
                    return this.split(round(amount));
                },
            };
        }
    </script>
</x-app-layout>
