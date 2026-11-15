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

                <div>
                    <label for="letter-company" class="block text-13 font-medium text-ink-2">{{ __('Company') }}</label>
                    <select id="letter-company" name="company" onchange="this.form.employee.value = ''; this.form.submit()" class="{{ $select }}">
                        <option value="">{{ __('-- Choose a company --') }}</option>
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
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

            {{-- The chosen letter and language with nothing filled in: to print and fill by hand, or type into on the page. --}}
            <form method="POST" action="{{ route('employees.letters.print') }}" target="_blank" class="mt-4 space-y-2 border-t border-line pt-4">
                @csrf
                <input type="hidden" name="blank" value="1">
                <input type="hidden" name="letter" value="{{ $letter }}">
                <input type="hidden" name="language" value="{{ $language }}">
                <input type="hidden" name="letterhead" value="1">
                <p class="text-13 font-medium text-ink-2">{{ __('Blank letter') }}</p>
                <p class="text-xs text-ink-3">{{ __('The :letter as it is, with the places to fill in left empty. Print it and fill it in by hand, or type into it on the page.', ['letter' => __($letters[$letter]['title'])]) }}</p>
                @if ($letter === 'appointment')
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="annexure" value="1" checked class="rounded border-line-strong text-primary focus:ring-primary/20">
                        {{ __('With the blank salary structure (Annexure-A)') }}
                    </label>
                @endif
                <button type="submit" class="inline-flex h-9 w-full items-center justify-center rounded-md border border-line-strong bg-surface px-3.5 text-sm font-medium text-ink hover:bg-sunken">{{ __('Open blank letter') }}</button>
            </form>
        </aside>

        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            @if (! $employee)
                <x-empty-state :title="__('Choose an employee')" icon="users">{{ __('Pick the company and the employee on the left to fill in the letter.') }}</x-empty-state>
            @else
                <form method="POST" action="{{ route('employees.letters.print') }}" target="_blank" class="space-y-5">
                    @csrf
                    <input type="hidden" name="letter" value="{{ $letter }}">
                    <input type="hidden" name="language" value="{{ $language }}">
                    <input type="hidden" name="employee" value="{{ $employee->uuid }}">

                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="text-lg font-semibold text-ink">{{ __($letters[$letter]['title']) }} — {{ $employee->full_name }}</h3>
                        <span class="text-sm text-ink-3">{{ \App\Support\Letters::LANGUAGES[$language] }}</span>
                    </div>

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
                        <label class="flex items-center gap-2">
                            <input type="hidden" name="letterhead" value="0">
                            <input type="checkbox" name="letterhead" value="1" checked class="rounded border-line-strong text-primary focus:ring-primary/20">
                            {{ __('Print the logo and address at the top (untick for letterhead paper)') }}
                        </label>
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
