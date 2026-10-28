{{-- The public joining form pages: no sign-in, no sidebar. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex, nofollow">

        <title>{{ __('Joining form') }} · {{ config('branding.name') }}</title>

        {{-- Apply the saved (or system) theme before first paint (no flash). --}}
        <script>try { var t = localStorage.getItem('theme'); if (t === 'dark' || (t !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <x-toasts />
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex max-w-6xl items-center px-4 py-3 sm:px-6">
                <x-brand-logo />
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
            {{ $slot }}
        </main>
    </body>
</html>
