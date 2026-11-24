<x-app-layout>
    <x-slot name="header">{{ __('Settings') }}</x-slot>

    <x-section-tabs section="configs" />

    @php
        $select = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $yesNo = ['0' => __('No'), '1' => __('Yes')];
        $value = fn (string $field) => old($field, is_bool($setting?->{$field}) ? (int) $setting->{$field} : $setting?->{$field});
        $questions = [
            'probation_period_months' => ['Employee Prohibition Period ? (In Months)', 'number'],
            'notice_period_days' => ['Employee Notice Period ? (In Days)', 'number'],
            'salary_structure' => ['Employee Salary Structure ?', \App\Http\Controllers\PayrollSettingController::STRUCTURES],
            'bonus_frequency' => ['Employee Bouns Paid Frequency ?', \App\Http\Controllers\PayrollSettingController::BONUS_FREQUENCIES],
            'tax_deduction' => ['Employee Tax Deducation ?', $yesNo],
            'lwf_paid_by_company' => ['LWF Contribution by Company ?', $yesNo],
            'pf_effect_on' => ['Employee PF Deduction Effect On ?', config('attendance.effect_on')],
            'esi_effect_on' => ['Employee ESI Deduction Effect On ?', ['gross' => 'On Gross Salary', 'basic' => 'On Basic Salary']],
            'holiday_work_pay' => ['Public Holiday Worked Paid As ?', \App\Http\Controllers\PayrollSettingController::HOLIDAY_WORK_PAY],
            'ot_effect_on' => ['Overtime Calculated On ?', ['basic' => 'Per day basic', 'gross' => 'Per day gross']],
            'ph_effect_on' => ['PH Present Wages Calculated On ?', ['basic' => 'Per day basic', 'gross' => 'Per day gross']],
            'round_earnings' => ['Round Each Earning To The Rupee ?', $yesNo],
            'round_ot_rate' => ['Round The OT / PH Hourly Rate To The Rupee ?', $yesNo],
            'exact_ot' => ['Wage Register: Pay OT At The Exact Rate ?', $yesNo],
            'round_wages' => ['Wage Register: Round Wages And Net Pay To The Rupee ?', $yesNo],
        ];
    @endphp

    <div>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Payroll setting') }}</h2>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('configs.payroll') }}">
                    <label for="payroll-company" class="sr-only">{{ __('Company') }}</label>
                    <select id="payroll-company" name="company" onchange="this.form.submit()" class="{{ $select }} min-w-56">
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->label }}</option>
                        @endforeach
                    </select>
                </form>
                @if ($company)
                    <x-add-button modal="create-payroll-rule">{{ __('Create setting') }}</x-add-button>
                @endif
            </div>
        </div>
        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">

        @if (! $company)
            <p class="px-5 py-10 text-center text-sm text-gray-500">
                {{ __('Add a company first.') }} <a href="{{ route('company.index') }}" class="text-brand-600 hover:underline">{{ __('Go to Company') }}</a>
            </p>
        @else
            <form method="POST" action="{{ route('configs.payroll.update', $company) }}" class="space-y-6 px-5 py-6">
                @csrf
                @method('PUT')
                <h3 class="text-center text-xl font-semibold text-gray-900">{{ $company->establishment_name }}</h3>

                {{-- The salary basis (monthly or daily) and calculation method, with every method's rules side by side so HR can see how they differ. --}}
                @php
                    $methods = config('salary_methods.methods');
                    $bases = config('salary_methods.bases');
                    $chosen = $value('calculation_method') ?? 'standard';
                    $chosenBasis = $value('salary_basis') ?? 'monthly';
                    // A method with rules of its own for daily-rate staff is compared as a monthly and a daily column.
                    $columns = collect($methods)->flatMap(fn ($method, $key) => isset($method['daily_rules'])
                        ? [
                            ['method' => $key, 'basis' => 'monthly', 'label' => __($method['label']).' · '.__('Monthly'), 'source' => $method['source'], 'rules' => $method['rules']],
                            ['method' => $key, 'basis' => 'daily', 'label' => __($method['label']).' · '.__('Daily'), 'source' => null, 'rules' => $method['daily_rules'] + $method['rules']],
                        ]
                        : [['method' => $key, 'basis' => null, 'label' => __($method['label']), 'source' => $method['source'], 'rules' => $method['rules']]]);
                    $selected = fn (array $column) => 'method === '.\Illuminate\Support\Js::from($column['method']).($column['basis'] ? ' && basis === '.\Illuminate\Support\Js::from($column['basis']) : '');
                @endphp
                <div x-data="{ method: @js($chosen), basis: @js($chosenBasis) }" class="space-y-4 rounded-lg border border-gray-200 p-4">
                    <div>
                        <label for="payroll-salary_basis" class="mb-2 block text-sm font-semibold text-gray-900">{{ __('Salary basis ?') }}</label>
                        <select id="payroll-salary_basis" name="salary_basis" x-model="basis" class="{{ $select }} max-w-md">
                            @foreach ($bases as $key => $basis)
                                <option value="{{ $key }}" @selected($chosenBasis === $key)>{{ __($basis['label']) }}</option>
                            @endforeach
                        </select>
                        @foreach ($bases as $key => $basis)
                            <p x-show="basis === @js($key)" @unless ($chosenBasis === $key) style="display: none" @endunless class="mt-2 text-sm text-gray-600">{{ __($basis['summary']) }}</p>
                        @endforeach
                        <p class="mt-1 text-xs text-gray-500">{{ __('Employees on "Company default" follow this; an employee given a pay frequency of their own keeps it.') }}</p>
                        <x-input-error class="mt-1" :messages="$errors->get('salary_basis')" />
                    </div>

                    <div>
                        <label for="payroll-calculation_method" class="mb-2 block text-sm font-semibold text-gray-900">{{ __('Salary Calculation Method ?') }}</label>
                        <select id="payroll-calculation_method" name="calculation_method" x-model="method" class="{{ $select }} max-w-md">
                            @foreach ($methods as $key => $method)
                                <option value="{{ $key }}" @selected($chosen === $key)>{{ __($method['label']) }}</option>
                            @endforeach
                        </select>
                        @foreach ($methods as $key => $method)
                            <p x-show="method === @js($key)" @unless ($chosen === $key) style="display: none" @endunless class="mt-2 text-sm text-gray-600">{{ __($method['summary']) }}</p>
                        @endforeach
                        <x-input-error class="mt-1" :messages="$errors->get('calculation_method')" />
                    </div>

                    <details @if ($errors->has('calculation_method')) open @endif>
                        <summary class="cursor-pointer text-sm font-medium text-brand-700">{{ __('Compare the methods') }}</summary>
                        <p class="mt-2 text-xs text-gray-500">{{ __('Highlighted rows are where the methods differ. Pick the method whose rules match the company\'s own wage sheet.') }}</p>
                        <div class="mt-3 overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left align-top text-gray-700">
                                    <tr>
                                        <th class="px-3 py-2 font-semibold">{{ __('Rule') }}</th>
                                        @foreach ($columns as $column)
                                            <th class="min-w-56 px-3 py-2" x-bind:class="{{ $selected($column) }} && 'bg-brand-50'">
                                                <span class="block font-semibold text-gray-900">{{ $column['label'] }}</span>
                                                @if ($column['source'])
                                                    <span class="block text-xs font-normal text-gray-500">{{ __('From :sheet', ['sheet' => $column['source']]) }}</span>
                                                @endif
                                                @unless ($column['basis'] === 'daily')
                                                    <span class="block text-xs font-normal text-gray-500">
                                                        {{ __('Used by: :companies', ['companies' => ($methodCompanies[$column['method']] ?? collect())->implode(', ') ?: __('no company yet')]) }}
                                                    </span>
                                                @endunless
                                            </th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 align-top">
                                    @foreach (config('salary_methods.rules') as $rule => $ruleLabel)
                                        @php $differs = $columns->pluck("rules.{$rule}")->unique()->count() > 1; @endphp
                                        <tr @class(['bg-amber-50' => $differs])>
                                            <th class="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-900">
                                                {{ __($ruleLabel) }}
                                                @if ($differs)
                                                    <span class="inline-block rounded bg-white px-2 text-xs font-medium uppercase tracking-wide text-amber-800 ring-1 ring-amber-200">{{ __('Differs') }}</span>
                                                @endif
                                            </th>
                                            @foreach ($columns as $column)
                                                <td class="px-3 py-2 text-gray-700" x-bind:class="{{ $selected($column) }} && 'bg-brand-50'">{{ __($column['rules'][$rule] ?? '-') }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                </div>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    @foreach ($questions as $field => [$question, $kind])
                        <div class="rounded-lg border border-gray-200 p-4">
                            <label for="payroll-{{ $field }}" class="mb-2 block text-sm font-semibold text-gray-900">{{ __($question) }}</label>
                            @if ($kind === 'number')
                                <input type="number" min="0" id="payroll-{{ $field }}" name="{{ $field }}" value="{{ $value($field) }}" class="{{ $select }}">
                            @else
                                <select id="payroll-{{ $field }}" name="{{ $field }}" class="{{ $select }}">
                                    @foreach ($kind as $option => $label)
                                        <option value="{{ $option }}" @selected((string) $value($field) === (string) $option)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            @endif
                            @if ($field === 'salary_structure')
                                <p class="mt-1 text-xs text-gray-500">{{ __('New Structure limits salary elements to Basic, Allowance and Bonus, with Basic at least half of gross.') }}</p>
                            @endif
                            @if ($field === 'holiday_work_pay')
                                <p class="mt-1 text-xs text-gray-500">{{ __('Present + 8 hrs OT: the day\'s wage and PH present wages of 2 × basic per day. Two presents: the day counts twice, so two days\' gross (PF and ESI on it). A half day worked on a holiday is one present and 4 hrs OT, or one and a half presents. Either way a holiday not worked is one paid day.') }}</p>
                            @endif
                            @if ($field === 'round_ot_rate')
                                <p class="mt-1 text-xs text-gray-500">{{ __('For daily-rate staff: the overtime rate (per day ÷ 8 × 2) and the PH present rate are rounded to the rupee, then multiplied by the hours (as the Grasim sheet does).') }}</p>
                            @endif
                            @if ($field === 'exact_ot')
                                <p class="mt-1 text-xs text-gray-500">{{ __('For the wage register method: Yes pays overtime at Basic + DA ÷ 26 ÷ 8 × 2 in paise (as the Songwon sheet does) and PH present wages at that rate, rounded once. No rounds the hourly rate to the rupee first (as the Amneal sheet does).') }}</p>
                            @endif
                            @if ($field === 'round_wages')
                                <p class="mt-1 text-xs text-gray-500">{{ __('For the wage register method: Yes rounds the month\'s wages to the rupee (a ROUND OFF line) and the net pay too, as the Amneal and Songwon sheets do. No keeps both in paise, as the Daramic sheet does.') }}</p>
                            @endif
                            @if ($field === 'round_earnings')
                                <p class="mt-1 text-xs text-gray-500">{{ __('Basic, HRA, conveyance and bonus are each rounded to the rupee (as the RPSPL, PepsiCo and PI sheets do); overtime stays exact.') }}</p>
                            @endif
                            @if (in_array($field, ['ot_effect_on', 'ph_effect_on'], true))
                                <p class="mt-1 text-xs text-gray-500">{{ __('For employees without a shift of their own; a shift\'s overtime settings still apply to those on it.') }}</p>
                            @endif
                            <x-input-error class="mt-1" :messages="$errors->get($field)" />
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end">
                    <x-primary-button>{{ __('Save') }}</x-primary-button>
                </div>
            </form>

            <div class="border-t border-gray-200">
                <h3 class="px-5 pt-5 text-lg font-semibold text-gray-900">{{ __('Payroll rules') }}</h3>
                <div class="overflow-x-auto">
                    <table class="mt-3 min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                            <tr>
                                <th class="px-5 py-3">{{ __('Sl') }}</th>
                                <th class="px-5 py-3">{{ __('Type') }}</th>
                                <th class="px-5 py-3">{{ __('Name') }}</th>
                                <th class="px-5 py-3">{{ __('Month') }}</th>
                                <th class="px-5 py-3">{{ __('Amount') }}</th>
                                <th class="px-5 py-3">{{ __('Status') }}</th>
                                <th class="px-5 py-3">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($rules as $rule)
                                @php $modal = 'edit-payroll-rule-'.$rule->uuid; @endphp
                                <tr class="hover:bg-gray-50">
                                    <td class="px-5 py-3 text-gray-500">{{ $loop->iteration }}</td>
                                    <td class="px-5 py-3">{{ \App\Models\PayrollRule::TYPES[$rule->type] ?? $rule->type }}</td>
                                    <td class="px-5 py-3 font-medium text-gray-900">{{ $rule->name }}</td>
                                    <td class="px-5 py-3">{{ $rule->month->format('F Y') }}</td>
                                    <td class="px-5 py-3">
                                        {{ $rule->is_percent ? rtrim(rtrim($rule->amount, '0'), '.').'% '.__('of :basis', ['basis' => $rule->effect_on]) : number_format((float) $rule->amount, 2) }}
                                    </td>
                                    <td class="px-5 py-3"><x-status-badge :active="$rule->is_active" /></td>
                                    <td class="px-5 py-3">
                                        <x-row-actions :edit-modal="$modal" :delete-url="route('configs.payroll.rules.destroy', $rule)"
                                                       :delete-confirm="__('Delete rule :name?', ['name' => $rule->name])" />
                                        <x-modal :name="$modal" :show="old('_modal') === $modal" max-width="2xl">
                                            @include('configs._payroll-rule-form')
                                        </x-modal>
                                    </td>
                                </tr>
                            @empty
                                <x-empty-state colspan="7" icon="inbox">{{ __('No payroll rules yet. Use "Create setting" to add a variable bonus.') }}</x-empty-state>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
    </div>

    @if ($company)
        <x-modal name="create-payroll-rule" :show="old('_modal') === 'create-payroll-rule'" max-width="2xl">
            @include('configs._payroll-rule-form', ['rule' => new \App\Models\PayrollRule(['company_id' => $company->id, 'is_active' => true, 'effect_on' => 'basic']), 'modal' => 'create-payroll-rule'])
        </x-modal>
    @endif
</x-app-layout>
