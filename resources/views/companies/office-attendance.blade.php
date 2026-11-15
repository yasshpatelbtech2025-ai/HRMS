{{-- Firm › Office attendance (the director only): requests to change computers, the month's sign-in / sign-out times, each login's office computer. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Firm') }}</x-slot>

    <x-section-tabs section="firm" />

    @php
        $btn = 'rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50';
        $dates = collect(range(1, $month->daysInMonth))->map(fn ($d) => $month->day($d));
        $roles = \App\Models\User::ROLES;
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Office attendance') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Every admin and user signs in only from their own office computer. Their first sign-in of the day is the in time; the out time is their last sign-out, or their last activity when they did not sign out (marked *). Only you can see this page.') }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label class="text-sm text-gray-700">{{ __('Month') }}
                <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="mt-1 block rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500">
            </label>
        </form>
    </div>

    {{-- Computer change requests --}}
    @if ($requests->isNotEmpty())
        <section class="mb-6 rounded-lg bg-amber-50 p-5 ring-1 ring-amber-200">
            <h3 class="font-semibold text-gray-900">{{ __('Requests to change office computer') }}</h3>
            <p class="mb-3 text-sm text-gray-600">{{ __('They signed in with the right password on another computer. Approve to make that computer their office computer instead (the old one stops working); refuse to keep the old one.') }}</p>
            <ul class="divide-y divide-amber-200">
                @foreach ($requests as $ask)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                        <div class="text-sm">
                            <p class="font-medium text-gray-900">{{ $ask->user->name }} <span class="font-normal text-gray-500">({{ __($roles[$ask->user->role] ?? $ask->user->role) }})</span></p>
                            <p class="text-gray-600">{{ __('New: :new · asked :when · IP :ip', ['new' => $ask->name, 'when' => $ask->updated_at->format('d M Y, H:i'), 'ip' => $ask->ip ?? '—']) }}</p>
                            <p class="text-gray-500">{{ __('Now: :old', ['old' => $ask->user->device?->name ?? __('none')]) }}</p>
                        </div>
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('firm.office-attendance.reject', $ask) }}">@csrf @method('PUT')<button class="{{ $btn }}">{{ __('Refuse') }}</button></form>
                            <form method="POST" action="{{ route('firm.office-attendance.approve', $ask) }}">@csrf @method('PUT')<x-primary-button>{{ __('Approve') }}</x-primary-button></form>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- The month --}}
    <section class="mb-6 rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <h3 class="border-b border-gray-200 px-5 py-3 font-semibold text-gray-900">{{ $month->format('F Y') }}</h3>
        @if ($people->isEmpty())
            <p class="px-5 py-6 text-sm text-gray-500">{{ __('No admin or user logins yet.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs text-gray-600">
                        <tr>
                            <th class="sticky left-0 bg-gray-50 px-3 py-2 font-semibold">{{ __('Date') }}</th>
                            @foreach ($people as $person)
                                <th class="whitespace-nowrap px-3 py-2 font-semibold">{{ $person->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($dates as $date)
                            @php $row = $days[$date->format('Y-m-d')] ?? collect(); @endphp
                            <tr @class(['bg-gray-50/60' => $date->isSunday()])>
                                <td class="sticky left-0 whitespace-nowrap bg-white px-3 py-1.5 text-gray-700">{{ $date->format('d D') }}</td>
                                @foreach ($people as $person)
                                    @php $day = $row[$person->id] ?? null; @endphp
                                    <td class="whitespace-nowrap px-3 py-1.5 tabular-nums">
                                        @if ($day)
                                            <span class="text-gray-900">{{ $day->signed_in_at->format('H:i') }}</span>
                                            <span class="text-gray-400">–</span>
                                            <span class="text-gray-900">{{ $day->last_seen_at->format('H:i') }}@if (! $day->signed_out)<span class="text-amber-600" title="{{ __('Did not sign out: last activity') }}">*</span>@endif</span>
                                            <span class="ml-1 text-xs text-gray-500">{{ floor($day->signed_in_at->diffInMinutes($day->last_seen_at) / 60) }}h {{ str_pad((string) ($day->signed_in_at->diffInMinutes($day->last_seen_at) % 60), 2, '0', STR_PAD_LEFT) }}m</span>
                                        @elseif (! $date->isFuture())
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="px-5 py-2 text-xs text-gray-500">{{ __('* did not sign out: the time is their last activity in the HRMS.') }}</p>
        @endif
    </section>

    {{-- Office computers --}}
    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <h3 class="border-b border-gray-200 px-5 py-3 font-semibold text-gray-900">{{ __('Office computers') }}</h3>
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs text-gray-600">
                <tr><th class="px-5 py-2">{{ __('Login') }}</th><th class="px-5 py-2">{{ __('Office computer') }}</th><th class="px-5 py-2">{{ __('Set') }}</th><th class="px-5 py-2">{{ __('Last sign-in') }}</th><th class="px-5 py-2"></th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($people as $person)
                    <tr>
                        <td class="px-5 py-2"><span class="font-medium text-gray-900">{{ $person->name }}</span> <span class="text-gray-500">({{ __($roles[$person->role] ?? $person->role) }})</span></td>
                        <td class="px-5 py-2 text-gray-700">{{ $person->device?->name ?? __('Not set yet') }}</td>
                        <td class="px-5 py-2 text-gray-700">{{ $person->device?->created_at->format('d M Y') ?? '' }}{{ $person->device?->approved_by ? ' · '.__('approved by you') : '' }}</td>
                        <td class="px-5 py-2 text-gray-700">{{ $person->device?->last_used_at?->format('d M Y, H:i') ?? '' }}</td>
                        <td class="px-5 py-2 text-right">
                            @if ($person->device)
                                <form method="POST" action="{{ route('firm.office-attendance.reset', $person) }}" onsubmit="return confirm(@js(__('Clear :name\'s office computer? They will set it again from wherever they next sign in.', ['name' => $person->name])))">
                                    @csrf @method('DELETE')
                                    <button class="text-sm font-medium text-red-700 hover:underline">{{ __('Clear') }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</x-app-layout>
