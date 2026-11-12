{{--
    The site attendance app's page: its own name, icon and install manifest, and nothing of the HRMS
    (no sidebar, no top bar), for site managers on a phone or a PC.
--}}
@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#DD2A1B">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ __('Attendance') }}">
        <link rel="manifest" href="{{ route('site.manifest') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/site-app/icon-192.png') }}">
        <link rel="icon" type="image/png" href="{{ asset('images/site-app/icon-192.png') }}">
        <title>{{ $title ? $title.' · ' : '' }}{{ __('Srympex Site Attendance') }}</title>
        <style>[x-cloak] { display: none !important; }</style>
        <script>try { var t = localStorage.getItem('theme'); if (t === 'dark' || (t !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => navigator.serviceWorker.register('/site-sw.js', { scope: '/site/' }).catch(() => {}));
            }
        </script>
    </head>
    <body class="bg-canvas font-sans text-ink antialiased">
        <x-toasts />
        {{ $slot }}
    </body>
</html>
