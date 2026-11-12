{{-- The site attendance app's sign-in: mobile number and 4-digit PIN (SiteAuthController). --}}
<x-site-layout :title="__('Sign in')">
    <main class="flex min-h-screen flex-col items-center justify-center px-5 py-10">
        <div class="w-full max-w-sm">
            <div class="mb-8 flex flex-col items-center text-center">
                <img src="{{ asset('images/site-app/icon-192.png') }}" alt="" class="mb-4 h-16 w-16 rounded-2xl shadow-sm">
                <h1 class="text-2xl font-bold">{{ __('Site Attendance') }}</h1>
                <p class="mt-1 text-sm text-ink-3">{{ __('Srympex Staffing') }}</p>
            </div>

            <form method="POST" action="{{ route('site.login.store') }}" class="space-y-5 rounded-2xl border border-line bg-surface p-5 shadow-sm">
                @csrf
                <div>
                    <label for="mobile" class="mb-1.5 block text-sm font-semibold">{{ __('Mobile number') }}</label>
                    <input id="mobile" name="mobile" type="tel" inputmode="numeric" autocomplete="tel" maxlength="14" required autofocus
                           value="{{ old('mobile') }}" placeholder="98765 43210"
                           class="block w-full rounded-xl border-line bg-surface px-4 py-3.5 text-lg tracking-wide focus:border-primary focus:ring-2 focus:ring-primary/20">
                    @error('mobile')<p class="mt-1.5 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="pin" class="mb-1.5 block text-sm font-semibold">{{ __('PIN') }}</label>
                    <input id="pin" name="pin" type="password" inputmode="numeric" autocomplete="current-password" maxlength="4" pattern="\d{4}" required
                           placeholder="••••"
                           class="block w-full rounded-xl border-line bg-surface px-4 py-3.5 text-center text-2xl tracking-[0.6em] focus:border-primary focus:ring-2 focus:ring-primary/20">
                    @error('pin')<p class="mt-1.5 text-sm text-danger">{{ $message }}</p>@enderror
                </div>
                <button class="w-full rounded-xl bg-primary py-3.5 text-lg font-semibold text-white active:opacity-90">{{ __('Sign in') }}</button>
                <p class="text-center text-xs text-ink-3">{{ __('You stay signed in on this phone. Forgot your PIN? Ask the office.') }}</p>
            </form>
        </div>
    </main>
</x-site-layout>
