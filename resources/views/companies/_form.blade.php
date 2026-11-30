{{--
    Add / edit company form, shown inside a modal.
    Expects: $company, $modal (modal name).
--}}
@php
    $editing = $company->exists;
    // Repopulate from old input only for the form that was submitted.
    $mine = old('_modal') === $modal;
    $value = fn (string $field) => $mine ? old($field) : $company->{$field};
    $error = fn (string $field) => $mine ? $errors->get($field) : [];

    // In address order; fields with a list suggest values but accept new ones.
    $addressFields = [
        'address_line_1' => ['Address Line 1', null],
        'address_line_2' => ['Address Line 2', null],
        'city' => ['City', 'company-cities'],
        'village' => ['Village', null],
        'taluka' => ['Taluka', 'company-talukas'],
        'district' => ['District', 'company-districts'],
        'state' => ['State', 'company-states'],
        'country' => ['Country', 'company-countries'],
        'pincode' => ['Pincode', null],
    ];
    // New companies start in India.
    $addressValue = fn (string $field) => $field === 'country' && ! $editing && ! $mine ? 'India' : $value($field);
@endphp

<form method="POST" action="{{ $editing ? route('company.update', $company) : route('company.store') }}">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif
    <input type="hidden" name="_modal" value="{{ $modal }}">

    <div class="border-b border-gray-200 px-6 py-4">
        <h2 class="text-lg font-semibold text-gray-900">{{ $editing ? __('Edit company') : __('Add company') }}</h2>
    </div>

    <div class="space-y-4 px-6 py-5">
        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-establishment_name" class="block pt-2 text-sm font-medium text-gray-700">
                {{ __('Client Name') }} <span class="text-red-600">*</span>
            </label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-establishment_name" name="establishment_name" class="block w-full"
                              :value="$value('establishment_name')" :placeholder="__('Client Name')" required autocomplete="off" />
                <x-input-error class="mt-2" :messages="$error('establishment_name')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-gst_no" class="block pt-2 text-sm font-medium text-gray-700">{{ __('GST No') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-gst_no" name="gst_no" class="block w-full uppercase" maxlength="15"
                              :value="$value('gst_no')" placeholder="24AAACD0097R1ZD" autocomplete="off" />
                <x-input-error class="mt-2" :messages="$error('gst_no')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-gst_state_code" class="block pt-2 text-sm font-medium text-gray-700">{{ __('GST State Code') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-gst_state_code" name="gst_state_code" class="block w-full" maxlength="2" inputmode="numeric"
                              :value="$value('gst_state_code')" placeholder="24" autocomplete="off" />
                <p class="mt-1 text-xs text-gray-500">{{ __('2 digits, e.g. 24 for Gujarat. Left blank, it is taken from the first two digits of the GST No.') }}</p>
                <x-input-error class="mt-2" :messages="$error('gst_state_code')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-po_no" class="block pt-2 text-sm font-medium text-gray-700">{{ __('PO No') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-po_no" name="po_no" class="block w-full" maxlength="50"
                              :value="$value('po_no')" :placeholder="__('Purchase order number, printed on invoices')" autocomplete="off" />
                <x-input-error class="mt-2" :messages="$error('po_no')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-pt_no" class="block pt-2 text-sm font-medium text-gray-700">{{ __('PT No') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-pt_no" name="pt_no" class="block w-full uppercase" maxlength="30"
                              :value="$value('pt_no')" :placeholder="__('Professional Tax registration no')" autocomplete="off" />
                <x-input-error class="mt-2" :messages="$error('pt_no')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-bank_narration_code" class="block pt-2 text-sm font-medium text-gray-700">{{ __('Bank narration code') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-bank_narration_code" name="bank_narration_code" class="block w-full uppercase" maxlength="12"
                              :value="$value('bank_narration_code')" placeholder="HINDALCO" autocomplete="off" />
                <p class="mt-1 text-xs text-gray-500">{{ __('Used in the salary bank file: HINDALCO becomes the narration HINDALCOSALSEP26. Letters and digits, up to 12.') }}</p>
                <x-input-error class="mt-2" :messages="$error('bank_narration_code')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-org_code" class="block pt-2 text-sm font-medium text-gray-700">{{ __('Client org code') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-org_code" name="org_code" class="block w-full uppercase" maxlength="20"
                              :value="$value('org_code')" placeholder="A02" autocomplete="off" />
                <p class="mt-1 text-xs text-gray-500">{{ __('The site\'s code with the principal employer (TOESL\'s Org. Code), shown on Payroll › OT details.') }}</p>
                <x-input-error class="mt-2" :messages="$error('org_code')" />
            </div>
        </div>

        <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
            <label for="{{ $modal }}-contract" class="block pt-2 text-sm font-medium text-gray-700">{{ __('Contract') }}</label>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <x-text-input id="{{ $modal }}-contract" name="contract" list="company-contracts" class="block w-full"
                              :value="$value('contract')" :placeholder="__('Select contract or type a new one')" autocomplete="off" />
                <x-input-error class="mt-2" :messages="$error('contract')" />
            </div>
        </div>

        <div class="space-y-4">
            @foreach ($addressFields as $field => [$label, $list])
                <div class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
                    <label for="{{ $modal }}-{{ $field }}" class="block pt-2 text-sm font-medium text-gray-700">{{ __($label) }}</label>
                    <div class="mt-1 lg:col-span-3 lg:mt-0">
                        @if ($list)
                            <x-text-input id="{{ $modal }}-{{ $field }}" :name="$field" :list="$list" class="block w-full"
                                          :value="$addressValue($field)" :placeholder="__('Select :field or type a new one', ['field' => strtolower(__($label))])" autocomplete="off" />
                        @else
                            <x-text-input id="{{ $modal }}-{{ $field }}" :name="$field" class="block w-full"
                                          :value="$addressValue($field)" :placeholder="__($label)" autocomplete="off" />
                        @endif
                        <x-input-error class="mt-2" :messages="$error($field)" />
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Default forms: ticked first (and listed at the top) on Compliance › Print forms for this company. --}}
        @php
            $printable = \App\Services\Compliance\ComplianceForms::printable();
            $defaults = $mine ? (array) old('default_forms', []) : (array) ($company->default_forms ?? []);
        @endphp
        <input type="hidden" name="default_forms_shown" value="1">
        <fieldset class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4" x-data="{ open: {{ $defaults ? 'true' : 'false' }} }">
            <legend class="block pt-2 text-sm font-medium text-gray-700 lg:float-left">{{ __('Default forms') }}</legend>
            <div class="mt-1 lg:col-span-3 lg:mt-0">
                <p class="text-xs text-gray-500">
                    {{ __('The forms this company prints. On Compliance › Print forms they are ticked and listed first; the rest stay below to add.') }}
                    <button type="button" class="ms-1 font-medium text-brand-700 hover:underline" x-on:click="open = ! open"
                            x-text="open ? @js(__('Hide list')) : @js(__('Choose forms (:count ticked)', ['count' => count($defaults)]))"></button>
                </p>
                <div x-show="open" x-cloak class="mt-2 max-h-80 space-y-3 overflow-y-auto rounded-md border border-gray-200 p-3">
                    @foreach ($printable as $act)
                        <div>
                            <p class="mb-1 text-xs font-bold uppercase text-gray-700">{{ $act['title'] }}</p>
                            <div class="grid gap-1 sm:grid-cols-2">
                                @foreach ($act['forms'] as $key => $form)
                                    <label class="flex items-start gap-2 text-sm text-gray-700">
                                        <input type="checkbox" name="default_forms[]" value="{{ $key }}" @checked(in_array($key, $defaults, true)) class="mt-0.5 rounded border-gray-300 text-primary focus:ring-primary">
                                        <span>{{ $form['title'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <x-input-error class="mt-2" :messages="$error('default_forms')" />
            </div>
        </fieldset>

        @if (isset($team) && $team->isNotEmpty())
            {{-- Team access: who can work on this company (admin and director see every company). --}}
            @php
                $given = $mine ? array_map('intval', (array) old('team', [])) : ($editing ? $team->filter(fn ($u) => $u->companies->contains('id', $company->id))->pluck('id')->all() : []);
            @endphp
            <input type="hidden" name="team_shown" value="1">
            <fieldset class="lg:grid lg:grid-cols-4 lg:items-start lg:gap-4">
                <legend class="block pt-2 text-sm font-medium text-gray-700 lg:float-left">{{ __('Team access') }}</legend>
                <div class="mt-1 lg:col-span-3 lg:mt-0">
                    <p class="text-xs text-gray-500">{{ __('Team members who can work on this company. Admin and director see every company.') }}</p>
                    <div class="mt-2 grid gap-1 sm:grid-cols-2">
                        @foreach ($team as $member)
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="team[]" value="{{ $member->id }}" @checked(in_array($member->id, $given, true)) class="rounded border-gray-300 text-primary focus:ring-primary">
                                {{ $member->name }}@if ($member->role === 'site') <span class="text-xs text-gray-500">({{ __('site') }})</span>@endif
                            </label>
                        @endforeach
                    </div>
                </div>
            </fieldset>
        @endif
    </div>

    <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
        <x-danger-button type="button" x-on:click="$dispatch('close')">{{ __('Close') }}</x-danger-button>
        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </div>
</form>
