<x-app-layout>
    <x-slot name="header">{{ __('Profile') }}</x-slot>

    <div class="max-w-3xl space-y-6">
        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
            <div class="max-w-xl">
                <h2 class="text-lg font-medium text-gray-900">{{ __('Two-step sign-in') }}</h2>
                <p class="mt-1 text-sm text-gray-600">
                    {{ auth()->user()->hasTwoFactor() ? __('On: signing in asks for a code from your authenticator app.') : __('Off: add a code from an authenticator app to signing in.') }}
                </p>
                <a href="{{ route('two-factor.setup') }}" class="mt-4 inline-flex rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ auth()->user()->hasTwoFactor() ? __('Manage') : __('Set up') }}</a>
            </div>
        </div>
    </div>
</x-app-layout>
