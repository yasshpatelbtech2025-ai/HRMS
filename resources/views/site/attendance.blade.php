{{--
    The site attendance app (SiteAttendanceController): a phone page a site manager installs to the home
    screen and marks the day's attendance on, one card per employee.
--}}
@php
    $codes = \App\Http\Controllers\SiteAttendanceController::CODES;
    $tone = [
        'P' => 'peer-checked:bg-success peer-checked:text-white peer-checked:border-success',
        'A' => 'peer-checked:bg-danger peer-checked:text-white peer-checked:border-danger',
        'WO' => 'peer-checked:bg-warn peer-checked:text-white peer-checked:border-warn',
        'PH' => 'peer-checked:bg-info peer-checked:text-white peer-checked:border-info',
        'H' => 'peer-checked:bg-violet-600 peer-checked:text-white peer-checked:border-violet-600',
        'EL' => 'peer-checked:bg-teal-600 peer-checked:text-white peer-checked:border-teal-600',
    ];
    $today = \Carbon\CarbonImmutable::today();
    // Each employee's mark as saved, or old input after a failed save.
    $state = $employees->mapWithKeys(function ($e) use ($marks, $holiday) {
        $mark = $marks->get($e->id);
        $old = old("marks.{$e->uuid}");

        return [$e->uuid => [
            'code' => $old['code'] ?? $mark?->code ?? '',
            'ot' => $old['ot'] ?? ($mark && (float) $mark->ot_hours > 0 ? (float) $mark->ot_hours : ''),
            'holiday_worked' => (bool) ($old['holiday_worked'] ?? $mark?->holiday_worked ?? ($holiday !== null)),
        ]];
    });
@endphp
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
        <title>{{ __('Site Attendance') }} · {{ config('branding.name') }}</title>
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

        <header class="sticky top-0 z-30 border-b border-line bg-surface/95 px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))] backdrop-blur">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-medium uppercase tracking-wide text-ink-3">{{ __('Site Attendance') }}</p>
                    <p class="truncate text-sm text-ink-2">{{ auth()->user()->name }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-md border border-line px-3 py-1.5 text-sm font-medium text-ink-2 active:bg-sunken">{{ __('Sign out') }}</button>
                </form>
            </div>

            @if ($companies->count() > 1)
                <form method="GET" action="{{ route('site.attendance') }}" class="mt-3">
                    <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                    <label for="site" class="sr-only">{{ __('Site') }}</label>
                    <select id="site" name="company" onchange="this.form.submit()"
                            class="block w-full rounded-lg border-line bg-surface py-2.5 text-base font-semibold">
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($option->is($company))>{{ $option->establishment_name }}</option>
                        @endforeach
                    </select>
                </form>
            @elseif ($company)
                <p class="mt-2 text-base font-semibold">{{ $company->establishment_name }}</p>
            @endif

            {{-- Today and the days that can still be corrected. --}}
            <nav class="mt-3 grid grid-cols-4 gap-2" aria-label="{{ __('Day') }}">
                @foreach ($dates as $day)
                    <a href="{{ route('site.attendance', array_filter(['company' => $company?->uuid, 'date' => $day->toDateString()])) }}"
                       @class(['rounded-lg border px-1 py-1.5 text-center leading-tight', 'border-primary bg-primary text-white' => $day->equalTo($date), 'border-line bg-surface text-ink-2' => ! $day->equalTo($date)])>
                        <span class="block text-xs">{{ $day->equalTo($today) ? __('Today') : $day->format('D') }}</span>
                        <span class="block text-sm font-semibold">{{ $day->format('d M') }}</span>
                    </a>
                @endforeach
            </nav>
        </header>

        <main class="mx-auto max-w-xl px-4 pb-32 pt-4">
            @if (! $company)
                <p class="rounded-lg border border-line bg-surface p-4 text-sm">{{ __('No site is assigned to your login yet. Ask the office to add your site.') }}</p>
            @else
                @if ($errors->any())
                    <div class="mb-4 rounded-lg border border-danger/30 bg-danger-soft p-3 text-sm text-danger" role="alert">
                        @foreach ($errors->all() as $message)
                            <p>{{ $message }}</p>
                        @endforeach
                    </div>
                @endif
                @if ($locked)
                    <p class="mb-4 rounded-lg border border-line bg-sunken p-3 text-sm">{{ __('The salary for :month is approved, so this day can no longer be changed.', ['month' => $date->format('F Y')]) }}</p>
                @endif
                @if ($holiday)
                    <p class="mb-4 rounded-lg border border-info/30 bg-info-soft p-3 text-sm text-info">{{ __(':holiday is a holiday. Mark Holiday for those off; for those working, mark Present and keep "Worked the holiday" ticked.', ['holiday' => $holiday]) }}</p>
                @endif

                @if ($employees->isEmpty())
                    <p class="rounded-lg border border-line bg-surface p-4 text-sm">{{ __('No employees are on this site on :date.', ['date' => $date->format('d M Y')]) }}</p>
                @else
                    <form method="POST" action="{{ route('site.attendance.store') }}"
                          x-data="{ marks: @js($state), weeklyOff: @js($weeklyOff->mapWithKeys(fn ($off, $id) => [$employees->firstWhere('id', $id)->uuid => $off])),
                                    get left() { return Object.values(this.marks).filter((m) => ! m.code).length },
                                    count(code) { return Object.values(this.marks).filter((m) => m.code === code).length },
                                    fillPresent() { for (const [uuid, m] of Object.entries(this.marks)) if (! m.code) m.code = this.weeklyOff[uuid] ? 'WO' : 'P' } }">
                        @csrf
                        <input type="hidden" name="company_id" value="{{ $company->id }}">
                        <input type="hidden" name="date" value="{{ $date->toDateString() }}">

                        <div class="mb-3 flex items-center justify-between gap-3">
                            <p class="text-sm text-ink-2">
                                <span x-text="count('P')"></span> {{ __('present') }} ·
                                <span x-text="count('A')"></span> {{ __('absent') }} ·
                                <span x-bind:class="left ? 'font-semibold text-danger' : ''"><span x-text="left"></span> {{ __('not marked') }}</span>
                            </p>
                            @unless ($locked)
                                <button type="button" x-on:click="fillPresent()" x-show="left"
                                        class="shrink-0 rounded-lg border border-line bg-surface px-3 py-2 text-sm font-medium active:bg-sunken">{{ __('Rest present') }}</button>
                            @endunless
                        </div>

                        <ul class="space-y-3">
                            @foreach ($employees as $employee)
                                @php $mark = $marks->get($employee->id); $key = $employee->uuid; @endphp
                                <li class="rounded-xl border border-line bg-surface p-3 shadow-sm" x-bind:class="! marks['{{ $key }}'].code && 'ring-1 ring-danger/40'">
                                    <div class="mb-2 flex items-baseline justify-between gap-2">
                                        <p class="min-w-0 truncate font-semibold">{{ $employee->full_name }}</p>
                                        <p class="shrink-0 font-mono text-xs text-ink-3">{{ $employee->employee_code }}</p>
                                    </div>

                                    {{-- The mark as it stands (a sheet's SL or 2PH too) unless a button below is picked; empty: cleared. --}}
                                    <input type="hidden" name="marks[{{ $key }}][code]" x-bind:value="marks['{{ $key }}'].code" @disabled($locked)>
                                    <fieldset class="grid grid-cols-6 gap-1.5" @disabled($locked)>
                                        <legend class="sr-only">{{ __('Attendance of :name', ['name' => $employee->full_name]) }}</legend>
                                        @foreach ($codes as $code => $label)
                                            <label class="block">
                                                <input type="radio" name="marks[{{ $key }}][code]" value="{{ $code }}" x-model="marks['{{ $key }}'].code" class="peer sr-only">
                                                <span class="flex h-11 flex-col items-center justify-center rounded-lg border border-line text-sm font-bold text-ink-2 {{ $tone[$code] }} peer-focus-visible:ring-2 peer-focus-visible:ring-primary"
                                                      title="{{ __($label) }}">{{ $code === 'H' ? 'HD' : $code }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>

                                    {{-- Overtime and a holiday worked, on a day worked. --}}
                                    <div class="mt-2 flex items-center gap-3" x-show="['P', 'H'].includes(marks['{{ $key }}'].code)" x-cloak>
                                        <label class="flex items-center gap-2 text-sm">
                                            {{ __('OT hrs') }}
                                            <input type="number" name="marks[{{ $key }}][ot]" x-model="marks['{{ $key }}'].ot" min="0" max="24" step="0.5" inputmode="decimal" @disabled($locked)
                                                   class="w-20 rounded-lg border-line bg-surface py-1.5 text-base">
                                        </label>
                                        <label class="flex items-center gap-2 text-sm">
                                            <input type="hidden" name="marks[{{ $key }}][holiday_worked]" value="0" @disabled($locked)>
                                            <input type="checkbox" name="marks[{{ $key }}][holiday_worked]" value="1" x-model="marks['{{ $key }}'].holiday_worked" @disabled($locked)
                                                   class="h-5 w-5 rounded border-line text-primary">
                                            {{ __('Worked the holiday') }}
                                        </label>
                                    </div>

                                    <div class="mt-2 flex items-center justify-between text-xs text-ink-3">
                                        <span>
                                            @if ($mark?->marker)
                                                {{ __('Marked by :name, :time', ['name' => $mark->marker->name, 'time' => $mark->updated_at->format('d M H:i')]) }}
                                            @elseif ($mark)
                                                {{ __('From the attendance sheet') }}
                                            @endif
                                        </span>
                                        @unless ($locked)
                                            <button type="button" x-show="marks['{{ $key }}'].code" x-on:click="marks['{{ $key }}'].code = ''" class="px-1 py-1 underline">{{ __('Clear') }}</button>
                                        @endunless
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        @unless ($locked)
                            <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 px-4 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-3 backdrop-blur">
                                <div class="mx-auto max-w-xl">
                                    <button class="w-full rounded-xl bg-primary py-3.5 text-base font-semibold text-white active:opacity-90">
                                        {{ __('Save attendance for :date', ['date' => $date->format('d M')]) }}
                                    </button>
                                    <p class="mt-1 text-center text-xs text-ink-3" x-show="left">{{ __('Employees not marked are left as they are.') }}</p>
                                </div>
                            </div>
                        @endunless
                    </form>
                @endif
            @endif
        </main>
    </body>
</html>
