{{--
    Salary info section of the employee form. Expects the employeeForm
    Alpine scope plus $e, $grossLabels, $deductionLabels, $cell.
--}}
<x-form-section :title="__('Salary info')" :fields="['pay_frequency', 'hourly_rate', 'daily_rate', 'daily_hour', 'tax_regime', 'weekly_leave_day', 'salary']">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {{-- Blank follows the company's salary basis (Configs › Payroll); a frequency of its own overrides it. --}}
        <x-select-field name="pay_frequency" :label="__('Pay frequency')" x-model="payFrequency">
            <option value="" x-text="@js(__('Company default')) + ' (' + (companyBasis === 'daily' ? @js(__('Daily')) : @js(__('Monthly'))) + ')'">{{ __('Company default') }}</option>
            @foreach (config('employee.pay_frequencies') as $frequency => $frequencyLabel)
                <option value="{{ $frequency }}">{{ __($frequencyLabel) }}</option>
            @endforeach
        </x-select-field>
        <div x-show="frequency === 'hourly'">
            <x-field name="hourly_rate" type="number" step="0.01" min="0" :label="__('Hourly rate')" x-model="hourlyRate" />
        </div>
        <div x-show="frequency === 'daily'">
            <x-field name="daily_rate" type="number" step="0.01" min="0" :label="__('Daily rate')" x-model="dailyRate" />
        </div>
        <x-field name="daily_hour" type="number" step="0.5" min="0" max="24" :label="__('Daily hour')" :value="$e->daily_hour ?? 8" />
        <x-select-field name="tax_regime" :label="__('Tax regime')" :value="$e->tax_regime ?? 'new'" :options="config('employee.tax_regimes')" />
        <x-select-field name="weekly_leave_day" :label="__('Weekly leave day')" :value="$e->weekly_leave_day" :placeholder="__('Select day')" :options="config('employee.weekdays')" />
    </div>

    <h3 class="mt-6 text-sm font-semibold text-gray-900">{{ __('Salary structure:') }}</h3>
    {{-- Daily-rate staff enter the day's amount (monthly = daily × 26); everyone else the month's (daily = monthly ÷ 26). --}}
    <p class="mt-1 text-xs text-gray-500" x-show="frequency === 'daily'">{{ __('Enter the daily amounts; monthly (× 26 working days) and yearly (× 12) follow.') }}</p>
    <p class="mt-1 text-xs text-gray-500" x-show="frequency !== 'daily'" style="display: none;">{{ __('Enter the monthly (or yearly) amounts; daily (÷ 26 working days) follows.') }}</p>

    @foreach ([['grossShown', $grossLabels, __('Select Gross Elements'), __('Element'), __('Monthly (value)'), __('Yearly (value)')], ['deductionsShown', $deductionLabels, __('Select Deduction Elements'), __('Element'), __('Monthly (% value)'), __('Yearly (% value)')]] as [$list, $labels, $pickerLabel, $headElement, $headMonthly, $headYearly])
        <div class="mt-3" x-data="{ picking: false }">
            <div class="relative inline-block">
                <button type="button" x-on:click="picking = ! picking" x-on:click.outside="picking = false" :aria-expanded="picking"
                        class="inline-flex items-center gap-1 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    {{ $pickerLabel }}
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" /></svg>
                </button>
                <div x-show="picking" x-transition class="absolute z-20 mt-1 w-72 rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5" style="display: none;">
                    @foreach ($labels as $key => $label)
                        @continue($key === 'basic')
                        <label class="flex items-center gap-2 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50" x-show="offered(@js($key))">
                            <input type="checkbox" :checked="{{ $list }}.includes(@js($key))" x-on:change="toggleElement(@js($list), @js($key))" class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="px-3 py-2">{{ $headElement }}</th>
                            @if ($list === 'grossShown')<th class="px-3 py-2">{{ __('Daily (value)') }}</th>@endif
                            <th class="px-3 py-2">{{ $headMonthly }}</th>
                            <th class="px-3 py-2">{{ $headYearly }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @if ($list === 'deductionsShown')
                            {{-- Statutory deductions are worked out from the company size and salary. --}}
                            <template x-for="row in (statutory || [])" :key="row.label">
                                <tr class="text-gray-600">
                                    <td class="px-3 py-2" x-text="row.label"></td>
                                    <td class="px-3 py-2" x-text="money(row.monthly)"></td>
                                    <td class="px-3 py-2" x-text="money(row.yearly)"></td>
                                </tr>
                            </template>
                            <tr x-show="! statutory"><td colspan="3" class="px-3 py-2 text-xs text-gray-500">{{ __('Choose a company to see PF, ESI, Prof Tax and LWF.') }}</td></tr>
                        @endif
                        @foreach ($labels as $key => $label)
                            <tr x-show="isShown(@js($key))" @if ($key !== 'basic') style="display: none;" @endif>
                                <td class="px-3 py-2 font-medium text-gray-700">
                                    {{ $label }}
                                    @if ($key === 'basic')<span class="text-red-600" x-show="frequency === 'monthly'">*</span>@endif
                                </td>
                                @php $perDay = $list === 'grossShown' && $key !== 'bonus'; @endphp
                                @if ($list === 'grossShown')
                                    <td class="px-3 py-2">
                                        @if ($perDay)
                                            <input type="number" step="0.0001" min="0" name="salary[{{ $key }}][daily]" x-model="salary.{{ $key }}.daily" x-on:input="dailyChanged(@js($key))"
                                                   :readonly="frequency !== 'daily'" :class="frequency !== 'daily' && 'bg-gray-50 text-gray-500'"
                                                   placeholder="0.00" class="{{ $cell }}" aria-label="{{ $label }} {{ __('daily') }}">
                                            <x-input-error class="mt-1" :messages="$errors->get('salary.'.$key.'.daily')" />
                                        @endif
                                    </td>
                                @endif
                                <td class="px-3 py-2">
                                    <input type="number" step="0.01" min="0" name="salary[{{ $key }}][monthly]" x-model="salary.{{ $key }}.monthly" x-on:input="monthlyChanged(@js($key))"
                                           @if ($perDay) :readonly="frequency === 'daily'" :class="frequency === 'daily' && 'bg-gray-50 text-gray-500'" @endif
                                           placeholder="0.00" class="{{ $cell }}" aria-label="{{ $label }} {{ __('monthly') }}">
                                    <x-input-error class="mt-1" :messages="$errors->get('salary.'.$key.'.monthly')" />
                                </td>
                                <td class="px-3 py-2">
                                    @unless ($key === 'bonus')
                                        <input type="number" step="0.01" min="0" name="salary[{{ $key }}][yearly]" x-model="salary.{{ $key }}.yearly" x-on:input="yearlyChanged(@js($key))"
                                               @if ($perDay) :readonly="frequency === 'daily'" :class="frequency === 'daily' && 'bg-gray-50 text-gray-500'" @endif
                                               placeholder="0.00" class="{{ $cell }}" aria-label="{{ $label }} {{ __('yearly') }}">
                                        <x-input-error class="mt-1" :messages="$errors->get('salary.'.$key.'.yearly')" />
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                        @if ($list === 'grossShown')
                            <tr class="bg-gray-50 font-semibold text-gray-900">
                                <td class="px-3 py-2">{{ __('Gross') }}</td>
                                <td class="px-3 py-2" x-text="money(grossMonthly / 26)"></td>
                                <td class="px-3 py-2" x-text="money(grossMonthly)"></td>
                                <td class="px-3 py-2" x-text="money(grossMonthly * 12)"></td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</x-form-section>
