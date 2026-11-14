<x-app-layout>
    <x-slot name="header">{{ __('Two-step sign-in') }}</x-slot>

    <div class="max-w-3xl space-y-6">
        @if (session('status'))
            <p class="rounded-md bg-green-50 px-4 py-3 text-sm text-green-800" role="status">{{ session('status') }}</p>
        @endif

        @if ($recoveryCodes)
            <div class="rounded-lg bg-amber-50 p-4 ring-1 ring-amber-200 sm:p-6">
                <h3 class="font-semibold text-amber-900">{{ __('Save these recovery codes now') }}</h3>
                <p class="mt-1 text-sm text-amber-800">{{ __('If you lose your phone, each code signs you in once instead of the app. They are shown only this time: print them or write them down and keep them somewhere safe.') }}</p>
                <ul class="mt-3 grid grid-cols-2 gap-2 font-mono text-sm sm:grid-cols-4">
                    @foreach ($recoveryCodes as $code)<li class="rounded bg-white px-2 py-1 text-center ring-1 ring-amber-200">{{ $code }}</li>@endforeach
                </ul>
                <button type="button" onclick="window.print()" class="mt-3 rounded-md border border-amber-300 bg-white px-3 py-1.5 text-sm font-semibold text-amber-900 hover:bg-amber-100">{{ __('Print codes') }}</button>
            </div>
        @endif

        <div class="bg-white p-4 shadow sm:rounded-lg sm:p-8">
            @if ($user->hasTwoFactor())
                <h2 class="text-lg font-medium text-gray-900">{{ __('Two-step sign-in is on') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('Since :date, signing in asks for the code from your authenticator app after the password. :left recovery codes left.', ['date' => $user->two_factor_confirmed_at->format('d M Y'), 'left' => count($user->two_factor_recovery_codes ?? [])]) }}</p>

                <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="mt-6 space-y-3">
                    @csrf
                    <h3 class="text-sm font-semibold text-gray-900">{{ __('New recovery codes') }}</h3>
                    <div>
                        <x-input-label for="codes_password" :value="__('Your password')" />
                        <x-text-input id="codes_password" name="current_password" type="password" class="mt-1 block w-full max-w-sm" autocomplete="current-password" required />
                    </div>
                    <x-secondary-button type="submit">{{ __('Make new recovery codes') }}</x-secondary-button>
                </form>

                <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-8 space-y-3 border-t border-gray-200 pt-6">
                    @csrf
                    @method('DELETE')
                    <h3 class="text-sm font-semibold text-gray-900">{{ __('Switch off') }}</h3>
                    @if ($required)
                        <p class="text-sm text-gray-600">{{ __('Your account must use two-step sign-in: switching it off (e.g. for a new phone) asks you to set it up again straight away.') }}</p>
                    @endif
                    <div>
                        <x-input-label for="off_password" :value="__('Your password')" />
                        <x-text-input id="off_password" name="current_password" type="password" class="mt-1 block w-full max-w-sm" autocomplete="current-password" required />
                        <x-input-error :messages="$errors->get('current_password')" class="mt-2" />
                    </div>
                    <x-danger-button type="submit">{{ __('Switch off two-step sign-in') }}</x-danger-button>
                </form>
            @else
                <h2 class="text-lg font-medium text-gray-900">{{ __('Set up two-step sign-in') }}</h2>
                @if ($required)
                    <p class="mt-1 text-sm font-medium text-amber-800">{{ __('Your account must use two-step sign-in. Set it up to carry on.') }}</p>
                @endif
                <p class="mt-1 text-sm text-gray-600">{{ __('After the password, signing in will ask for a 6-digit code from an app on your phone, so a stolen password alone cannot get in.') }}</p>

                <ol class="mt-6 list-decimal space-y-5 ps-5 text-sm text-gray-800">
                    <li>{{ __('Install Google Authenticator or Microsoft Authenticator on your phone (free, from the Play Store or App Store).') }}</li>
                    <li>
                        {{ __('In the app, add an account and scan this QR code:') }}
                        <div id="two-factor-qr" class="mt-3 w-52 rounded bg-white p-2 ring-1 ring-gray-200" data-url="{{ $otpauth }}" role="img" aria-label="{{ __('QR code for the authenticator app') }}"></div>
                        <p class="mt-2 text-gray-600">{{ __('Cannot scan? Choose "Enter a setup key" and type:') }}</p>
                        <p class="mt-1 select-all break-all font-mono text-base tracking-wider text-gray-900">{{ trim(chunk_split($secret, 4, ' ')) }}</p>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('two-factor.enable') }}" class="space-y-3">
                            @csrf
                            <x-input-label for="code" :value="__('Type the 6-digit code the app shows')" />
                            <x-text-input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="block w-40 text-center font-mono text-lg tracking-widest" required autofocus />
                            <x-input-error :messages="$errors->get('code')" class="mt-2" />
                            <x-primary-button>{{ __('Switch on') }}</x-primary-button>
                        </form>
                    </li>
                </ol>

                <script src="{{ asset('js/qrcode-generator-1.4.4.js') }}"></script>
                <script>
                    (function () {
                        const box = document.getElementById('two-factor-qr');
                        const qr = qrcode(0, 'M');
                        qr.addData(box.dataset.url);
                        qr.make();
                        box.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: true });
                    })();
                </script>
            @endif
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="text-sm text-gray-600 hover:underline">{{ __('Sign out') }}</button>
        </form>
    </div>
</x-app-layout>
