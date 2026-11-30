{{--
    Employee › Letters: company, employee, letter and language on the left (each change reloads),
    the letter's details on the right, filled in from the employee and editable, then Open letter.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    @php
        $select = 'mt-1.5 block w-full rounded-md border-line-strong bg-surface text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20';
        $input = $select;
        $languages = $letters[$letter]['languages'];
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Letters') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Choose the employee and the letter. The details are filled in from the employee\'s record; change anything you need, then open the letter to print it.') }}</p>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[18rem_1fr]">
        <aside class="self-start rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200">
            {{-- For an employee in the HRMS (filled in from their record), or a new letter for someone who is not: every detail typed in. --}}
            @php $tab = fn (bool $on) => 'rounded px-2 py-1.5 text-center text-13 font-medium '.($on ? 'bg-surface text-ink shadow-hairline' : 'text-ink-2 hover:text-ink'); @endphp
            <nav class="mb-4 grid grid-cols-2 gap-1 rounded-md bg-sunken p-1" aria-label="{{ __('Who the letter is for') }}">
                <a href="{{ route('employees.letters', ['letter' => $letter, 'language' => $language]) }}" class="{{ $tab(! $others) }}" @if (! $others) aria-current="page" @endif>{{ __('Employee in the HRMS') }}</a>
                <a href="{{ route('employees.letters', ['letter' => $letter, 'language' => $language, 'company' => 'others']) }}" class="{{ $tab($others) }}" @if ($others) aria-current="page" @endif>{{ __('New letter (not in the HRMS)') }}</a>
            </nav>
            <form method="GET" action="{{ route('employees.letters') }}" class="space-y-4">
                <div>
                    <label for="letter-type" class="block text-13 font-medium text-ink-2">{{ __('Letter') }}</label>
                    <select id="letter-type" name="letter" onchange="this.form.language.value = 'en'; this.form.submit()" class="{{ $select }}">
                        @foreach ($letters as $key => $option)
                            <option value="{{ $key }}" @selected($letter === $key)>{{ __($option['title']) }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-ink-3">{{ __($letters[$letter]['hint']) }}</p>
                </div>

                <div @class(['hidden' => count($languages) < 2])>
                    <label for="letter-language" class="block text-13 font-medium text-ink-2">{{ __('Language') }}</label>
                    <select id="letter-language" name="language" onchange="this.form.submit()" class="{{ $select }}">
                        @foreach ($languages as $code)
                            <option value="{{ $code }}" @selected($language === $code)>{{ \App\Support\Letters::LANGUAGES[$code] }}</option>
                        @endforeach
                    </select>
                </div>

                <div @class(['hidden' => $others])>
                    <label for="letter-company" class="block text-13 font-medium text-ink-2">{{ __('Company') }}</label>
                    <select id="letter-company" name="company" onchange="this.form.employee.value = ''; this.form.submit()" class="{{ $select }}">
                        <option value="">{{ __('-- Choose a company --') }}</option>
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                        @endforeach
                        <option value="others" @selected($others)>{{ __('Others (type in the company and details)') }}</option>
                    </select>
                </div>

                <div @class(['hidden' => $others])>
                    <label for="letter-employee" class="block text-13 font-medium text-ink-2">{{ __('Employee') }}</label>
                    <select id="letter-employee" name="employee" onchange="this.form.submit()" class="{{ $select }}" @disabled(! $company)>
                        <option value="">{{ $company ? __('-- Choose an employee --') : __('Choose a company first') }}</option>
                        @foreach ($employees as $option)
                            <option value="{{ $option->uuid }}" @selected($employee?->is($option))>{{ $option->employee_code }} - {{ $option->full_name }}{{ $option->separation_date ? ' ('.__('left').')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <noscript><button class="rounded-md border border-line-strong px-3 py-1.5 text-sm">{{ __('Show') }}</button></noscript>
            </form>

        </aside>

        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            @if (! $employee && ! $others)
                <x-empty-state :title="__('Choose an employee')" icon="users">{{ __('Pick the company and the employee on the left to fill in the letter.') }}</x-empty-state>
            @else
                <form method="POST" action="{{ route('employees.letters.print') }}" target="_blank" class="space-y-5">
                    @csrf
                    <input type="hidden" name="letter" value="{{ $letter }}">
                    <input type="hidden" name="language" value="{{ $language }}">
                    @if ($others)
                        <input type="hidden" name="others" value="1">
                    @else
                        <input type="hidden" name="employee" value="{{ $employee->uuid }}">
                    @endif

                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="text-lg font-semibold text-ink">{{ __($letters[$letter]['title']) }} — {{ $others ? __('Others') : $employee->full_name }}</h3>
                        <span class="text-sm text-ink-3">{{ \App\Support\Letters::LANGUAGES[$language] }}</span>
                    </div>
                    @if ($others)
                        <p class="rounded-md bg-sunken px-3 py-2 text-sm text-ink-2">{{ __('For someone who is not in the HRMS: type in the company and the person’s details. Anything left empty prints as a line to fill in by hand.') }}</p>
                    @endif

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @foreach ($letters[$letter]['fields'] as $key)
                            @php
                                [$label, $type, $hint] = \App\Support\Letters::field($key);
                                $options = \App\Support\Letters::field($key)[3] ?? [];
                                $id = 'letter-'.$key;
                                $value = old('v.'.$key, $values[$key] ?? null);
                            @endphp
                            @if ($type === 'check')
                                <label class="flex items-center gap-2 text-sm text-ink sm:col-span-2">
                                    <input type="hidden" name="v[{{ $key }}]" value="0">
                                    <input type="checkbox" name="v[{{ $key }}]" value="1" @checked($value) class="rounded border-line-strong text-primary focus:ring-primary/20" @if ($key === 'annexure') x-data x-on:change="document.getElementById('annexure-box').hidden = ! $el.checked" @endif>
                                    {{ __($label) }}
                                </label>
                            @else
                                <div @class(['sm:col-span-2' => in_array($type, ['textarea'], true) || in_array($key, ['name', 'work_location', 'salary_words', 'subject'], true)])>
                                    <label for="{{ $id }}" class="block text-13 font-medium text-ink-2">{{ __($label) }}</label>
                                    @if ($type === 'textarea')
                                        <textarea id="{{ $id }}" name="v[{{ $key }}]" rows="3" class="{{ $input }}">{{ $value }}</textarea>
                                    @elseif ($type === 'select')
                                        <select id="{{ $id }}" name="v[{{ $key }}]" class="{{ $select }}">
                                            @foreach ($options as $optionValue => $optionLabel)
                                                <option value="{{ $optionValue }}" @selected($value === $optionValue)>{{ $optionLabel }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input id="{{ $id }}" name="v[{{ $key }}]" type="{{ $type }}" value="{{ $value }}" @if ($type === 'number') step="1" min="0" @endif class="{{ $input }}">
                                    @endif
                                    @if ($hint)<p class="mt-1 text-xs text-ink-3">{{ __($hint) }}</p>@endif
                                    <x-input-error class="mt-1" :messages="$errors->get('v.'.$key)" />
                                </div>
                            @endif
                        @endforeach
                    </div>

                    @if ($letter === 'appointment')
                        <fieldset id="annexure-box" class="rounded-md border border-line p-4" @if (! old('v.annexure', $values['annexure'] ?? false)) hidden @endif>
                            <legend class="px-1 text-sm font-semibold text-ink">{{ __('Annexure-A: salary structure (monthly, Rs.)') }}</legend>
                            <p class="mb-3 text-xs text-ink-3">{{ __('Filled in from the employee\'s salary. PF, professional tax and ESIC are worked out as a starting point: check them. Yearly amounts are monthly × 12.') }}</p>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach (\App\Support\Letters::ANNEXURE as $key => $label)
                                    <div>
                                        <label for="letter-{{ $key }}" class="block text-13 font-medium text-ink-2">{{ __($label) }}</label>
                                        <input id="letter-{{ $key }}" name="v[{{ $key }}]" value="{{ old('v.'.$key, $values[$key] ?? '') }}" @if (! in_array($key, ['category', 'uan'], true)) type="number" step="1" min="0" @else type="text" @endif
                                               @if ($key === 'category') placeholder="{{ __('e.g. Skilled') }}" @endif class="{{ $input }}">
                                        <x-input-error class="mt-1" :messages="$errors->get('v.'.$key)" />
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-line pt-4 text-sm text-ink">
                        <fieldset class="flex flex-wrap items-center gap-x-4 gap-y-1">
                            <legend class="sr-only">{{ __('Letterhead') }}</legend>
                            <label class="flex items-center gap-2">
                                <input type="radio" name="paper" value="letterhead" checked class="border-line-strong text-primary focus:ring-primary/20">
                                {{ __('On the Srympex letterhead') }}
                            </label>
                            <label class="flex items-center gap-2">
                                <input type="radio" name="paper" value="plain" class="border-line-strong text-primary focus:ring-primary/20">
                                {{ __('Without letterhead') }}
                            </label>
                        </fieldset>
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="stamp" value="0">
                            <input type="checkbox" name="stamp" value="1" class="rounded border-line-strong text-primary focus:ring-primary/20">
                            {{ __('Add the stamp and signature') }}
                        </label>
                    </div>

                    <div class="flex justify-end">
                        <x-primary-button>{{ __('Open letter') }}</x-primary-button>
                    </div>
                </form>
            @endif
        </section>
    </div>
</x-app-layout>
