{{-- Employee page: ask for a new employee code (the director approves it; the director's own apply at once). --}}
@php $pending = \App\Models\EmployeeCodeChange::where('employee_id', $e->id)->where('status', 'pending')->first(); @endphp
@if ($pending)
    <a href="{{ route('employees.code-changes') }}" class="inline-flex h-9 items-center rounded-md bg-amber-50 px-3.5 text-sm font-medium text-amber-700 ring-1 ring-amber-200">{{ __('Code change to :code awaiting approval', ['code' => $pending->new_code]) }}</a>
@else
    <button type="button" x-data x-on:click="$dispatch('open-modal', 'change-code')" class="inline-flex h-9 items-center rounded-md border border-line-strong bg-surface px-3.5 text-sm font-medium text-ink hover:bg-sunken">{{ __('Change code') }}</button>
    <x-modal name="change-code" :show="$errors->has('new_code')" max-width="md">
        <form method="POST" action="{{ route('employees.code-changes.store', $e) }}" class="space-y-4 px-6 py-5">
            @csrf
            <h2 class="text-lg font-semibold text-gray-900">{{ __('Change employee code') }}</h2>
            <p class="text-sm text-gray-500">
                {{ __('Current code: :code.', ['code' => $e->employee_code]) }}
                {{ auth()->user()->isDirector() ? __('As the director, your change applies at once.') : __('The new code is used only once the director approves it.') }}
            </p>
            <x-form-row :label="__('New code')" for="new_code" required :messages="$errors->get('new_code')">
                <input id="new_code" name="new_code" value="{{ old('new_code') }}" required maxlength="20" class="block w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-primary focus:ring-primary">
            </x-form-row>
            <x-form-row :label="__('Reason')" for="reason" :messages="$errors->get('reason')">
                <input id="reason" name="reason" value="{{ old('reason') }}" maxlength="500" placeholder="{{ __('e.g. the same code is given to someone at another site') }}" class="block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary">
            </x-form-row>
            <div class="flex justify-end gap-2">
                <button type="button" x-on:click="$dispatch('close')" class="h-9 rounded-md border border-gray-300 bg-white px-3 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                <button class="h-9 rounded-md bg-primary px-3.5 text-sm font-medium text-white hover:bg-primary-hover">{{ auth()->user()->isDirector() ? __('Change code') : __('Send for approval') }}</button>
            </div>
        </form>
    </x-modal>
@endif
