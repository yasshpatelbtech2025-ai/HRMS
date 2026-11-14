<x-guest-layout>
    <h1 class="text-xl font-semibold text-ink">{{ __('Enter your code') }}</h1>
    <p class="mt-1 text-sm text-ink-3">{{ __('Open the authenticator app on your phone and type the 6-digit code for this HRMS. Lost your phone? Type one of your recovery codes instead.') }}</p>

    <form method="POST" action="{{ route('two-factor.verify') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <x-input-label for="code" :value="__('Code')" />
            <x-text-input id="code" class="mt-1.5 block w-full text-center font-mono text-lg tracking-widest" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required autofocus />
            <x-input-error :messages="$errors->get('code')" class="mt-1.5" />
        </div>
        <x-primary-button class="w-full">{{ __('Sign in') }}</x-primary-button>
    </form>
    <p class="mt-6 text-center text-13"><a href="{{ route('login') }}" class="text-primary hover:underline">{{ __('Back to sign in') }}</a></p>
</x-guest-layout>
