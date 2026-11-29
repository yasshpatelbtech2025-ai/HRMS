{{--
    Add / edit login form, shown inside a modal.
    Expects: $user (new or existing), $modal (modal name), $companies.
--}}
@php
    $editing = $user->exists;
    $self = $editing && $user->is(auth()->user());
    // Repopulate from old input only for the form that was submitted.
    $mine = old('_modal') === $modal;
    $value = fn (string $field, $default = null) => $mine ? old($field, $default) : ($user->{$field} ?? $default);
    $error = fn (string $field) => $mine ? $errors->get($field) : [];
    $assigned = $mine ? array_map('intval', old('companies', [])) : $user->companies->modelKeys();
@endphp

<form method="POST" action="{{ $editing ? route('company.user-access.update', $user) : route('company.user-access.store') }}"
      x-data="{ role: @js($value('role', 'user')) }">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif
    <input type="hidden" name="_modal" value="{{ $modal }}">

    <div class="border-b border-gray-200 px-6 py-4">
        <h2 class="text-lg font-semibold text-gray-900">{{ $editing ? __('Edit login') : __('Add login') }}</h2>
    </div>

    <div class="space-y-4 px-6 py-5">
        <x-form-row :label="__('Name')" for="{{ $modal }}-name" required :messages="$error('name')">
            <x-text-input id="{{ $modal }}-name" name="name" class="block w-full" :value="$value('name')" required autocomplete="off" />
        </x-form-row>

        {{-- Admins and users sign in to the HRMS with an email and password. --}}
        <div class="space-y-4" x-show="role !== 'site'">
            <x-form-row :label="__('Email')" for="{{ $modal }}-email" required :messages="$error('email')">
                <x-text-input id="{{ $modal }}-email" name="email" type="email" class="block w-full" :value="$user->isSiteManager() ? old('email') : $value('email')" required autocomplete="off"
                              x-bind:disabled="role === 'site'" />
            </x-form-row>

            {{-- When editing, the password boxes stay off (and unsent) until asked for, so a browser filling in a saved password can't block the save. --}}
            <div class="space-y-4" x-data="{ changing: @js(! $editing || $user->isSiteManager() || $error('password') !== []) }">
                @if ($editing && ! $user->isSiteManager())
                    <x-form-row :label="__('Password')" x-show="! changing">
                        <button type="button" x-on:click="changing = true; $nextTick(() => $refs.password.focus())"
                                class="mt-1 rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Change password') }}</button>
                    </x-form-row>
                @endif

                <x-form-row :label="$editing && ! $user->isSiteManager() ? __('New password') : __('Password')" for="{{ $modal }}-password" required :messages="$error('password')" x-show="changing">
                    <x-text-input id="{{ $modal }}-password" name="password" type="password" class="block w-full" required autocomplete="new-password"
                                  x-ref="password" x-bind:disabled="! changing || role === 'site'" />
                </x-form-row>

                <x-form-row :label="__('Confirm password')" for="{{ $modal }}-password_confirmation" required x-show="changing">
                    <x-text-input id="{{ $modal }}-password_confirmation" name="password_confirmation" type="password" class="block w-full" required autocomplete="new-password"
                                  x-bind:disabled="! changing || role === 'site'" />
                </x-form-row>
            </div>
        </div>

        {{-- A site manager signs in to the site attendance app with a mobile number and a 4-digit PIN. --}}
        <div class="space-y-4" x-show="role === 'site'" x-cloak>
            <x-form-row :label="__('Mobile number')" for="{{ $modal }}-mobile" required :messages="$error('mobile')">
                <x-text-input id="{{ $modal }}-mobile" name="mobile" type="tel" inputmode="numeric" maxlength="14" class="block w-full" :value="$value('mobile')" required autocomplete="off"
                              x-bind:disabled="role !== 'site'" />
            </x-form-row>
            @php $pinRequired = ! $user->isSiteManager(); @endphp
            <x-form-row :label="$pinRequired ? __('4-digit PIN') : __('New PIN')" for="{{ $modal }}-pin" :required="$pinRequired" :messages="$error('pin')">
                <x-text-input id="{{ $modal }}-pin" name="pin" type="password" inputmode="numeric" maxlength="4" pattern="\d{4}" class="block w-full" autocomplete="new-password"
                              :required="$pinRequired" x-bind:disabled="role !== 'site'" />
                @unless ($pinRequired)
                    <p class="mt-1 text-xs text-gray-500">{{ __('Leave blank to keep their PIN.') }}</p>
                @endunless
            </x-form-row>
            <x-form-row :label="__('Confirm PIN')" for="{{ $modal }}-pin_confirmation" :required="$pinRequired">
                <x-text-input id="{{ $modal }}-pin_confirmation" name="pin_confirmation" type="password" inputmode="numeric" maxlength="4" class="block w-full" autocomplete="new-password"
                              :required="$pinRequired" x-bind:disabled="role !== 'site'" />
            </x-form-row>
            <p class="text-xs text-gray-500">{{ __('They sign in at :url with this mobile number and PIN. Tell them the PIN yourself; nothing is sent.', ['url' => route('site.login')]) }}</p>
        </div>

        <x-form-row :label="__('Role')" required :messages="$error('role')">
            <div class="flex flex-wrap gap-4 pt-2">
                @foreach (\App\Models\User::ROLES as $key => $label)
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="radio" name="role" value="{{ $key }}" x-model="role" @disabled($self && $key !== $user->role)
                               class="border-gray-300 text-brand-600 focus:ring-brand-500">
                        {{ __($label) }}
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-gray-500" x-show="role === 'director'">{{ __('The director sees and does everything, signs in from any computer, and is the only one who sets what each user and admin can open (Page access) and sees the office attendance.') }}</p>
            <p class="mt-1 text-xs text-gray-500" x-show="role === 'admin'">{{ __('Admins see every company and can delete. They have every section (such as Firm and Invoice) unless the director limits their pages (Page access). They sign in only from their own office computer.') }}</p>
            <p class="mt-1 text-xs text-gray-500" x-show="role === 'user'">{{ __('Users see only the companies ticked below, only the pages the director allows (Page access), and cannot delete. They sign in only from their own office computer.') }}</p>
            <p class="mt-1 text-xs text-gray-500" x-show="role === 'site'">{{ __('Site managers only mark the daily attendance of the sites ticked below, from their phone (:url). They see nothing else.', ['url' => route('site.attendance')]) }}</p>
        </x-form-row>

        <x-form-row :label="__('Status')">
            <label class="flex items-center gap-2 pt-2 text-sm text-gray-700">
                <input type="hidden" name="is_active" value="{{ $self ? 1 : 0 }}">
                <input type="checkbox" name="is_active" value="1" @checked($value('is_active', true)) @disabled($self)
                       class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                {{ __('Active (can sign in)') }}
            </label>
        </x-form-row>

        <x-form-row :label="__('Companies')" x-show="role !== 'admin' && role !== 'director'" required :messages="array_merge($error('companies'), $error('companies.*'))">
            <div class="max-h-60 space-y-1 overflow-y-auto rounded-md border border-gray-200 p-2"
                 x-data="{ none: @js($mine ? (bool) old('no_company') : $editing && ! in_array($user->role, ['admin', 'director'], true) && $assigned === []) }">
                {{-- No company: a login that works on no client company's data (e.g. office staff). --}}
                <label class="flex items-center gap-2 rounded border-b border-gray-100 px-2 py-1 text-sm font-medium text-gray-800 hover:bg-gray-50">
                    <input type="checkbox" name="no_company" value="1" x-model="none"
                           x-on:change="if (none) $el.closest('div').querySelectorAll('input[name=\'companies[]\']').forEach((box) => box.checked = false)"
                           class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                    {{ __('No company') }}
                </label>
                @forelse ($companies as $company)
                    <label class="flex items-center gap-2 rounded px-2 py-1 text-sm text-gray-700 hover:bg-gray-50" x-bind:class="none && 'opacity-50'">
                        <input type="checkbox" name="companies[]" value="{{ $company->id }}" @checked(in_array($company->id, $assigned, true)) x-bind:disabled="none"
                               class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                        {{ $company->establishment_name }}
                    </label>
                @empty
                    <p class="px-2 py-1 text-sm text-gray-500">{{ __('Add a company first.') }}</p>
                @endforelse
            </div>
        </x-form-row>
    </div>

    <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
        <x-danger-button type="button" x-on:click="$dispatch('close')">{{ __('Close') }}</x-danger-button>
        <x-primary-button>{{ __('Save') }}</x-primary-button>
    </div>
</form>
