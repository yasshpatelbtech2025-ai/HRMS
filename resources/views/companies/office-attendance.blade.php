{{-- Company › Firm › Office attendance: office computers, staff ↔ user accounts, the month's in and out times. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Company') }}</x-slot>

    <x-section-tabs section="company" />
    <x-section-tabs section="company.firm" nested />

    @php
        $input = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $btn = 'rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50';
        $days = collect(range(1, $month->daysInMonth))->map(fn ($d) => $month->day($d));
        $time = fn ($p) => $p?->punched_at->format('H:i');
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Office attendance') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Our office staff sign in to the HRMS only from an office computer. Their first sign-in of the day is the punch in; signing out is the punch out. Admins can sign in from anywhere.') }}</p>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- Office computers --}}
        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="font-semibold text-gray-900">{{ __('Office computers') }}</h3>
            <p class="mb-3 text-sm text-gray-500">{{ __('Open this page on the office computer and register it. If that browser\'s data is cleared, register it again.') }}</p>

            @if ($thisComputer)
                <p class="mb-3 rounded-md bg-success-soft px-3 py-2 text-sm text-success">{{ __('This browser is the office computer ":name".', ['name' => $thisComputer->name]) }}</p>
            @else
                <form method="POST" action="{{ route('company.firm.office-attendance.register') }}" class="mb-3 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="text-xs font-medium text-gray-600">{{ __('Name for this computer') }}
                        <input name="name" required maxlength="60" placeholder="{{ __('Reception PC') }}" class="mt-1 block {{ $input }}">
                    </label>
                    <button class="rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Make this browser an office computer') }}</button>
                    <x-input-error class="w-full" :messages="$errors->get('name')" />
                </form>
            @endif

            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($computers as $computer)
                    <li class="flex items-center justify-between gap-3 py-2">
                        <div>
                            <span class="font-medium">{{ $computer->name }}</span>
                            @if ($thisComputer?->id === $computer->id)<span class="ms-1 rounded bg-success-soft px-1.5 py-0.5 text-xs text-success">{{ __('this browser') }}</span>@endif
                            <div class="text-xs text-gray-500">{{ __('Registered by :user on :date', ['user' => $computer->registered_by_name ?? '—', 'date' => \Carbon\Carbon::parse($computer->created_at)->format('d M Y')]) }} · {{ $computer->last_used_at ? __('last sign-in :when', ['when' => \Carbon\Carbon::parse($computer->last_used_at)->format('d M Y, H:i')]) : __('not used yet') }}</div>
                        </div>
                        <form method="POST" action="{{ route('company.firm.office-attendance.forget', $computer->id) }}">
                            @csrf @method('DELETE')
                            <button class="{{ $btn }} text-danger">{{ __('Remove') }}</button>
                        </form>
                    </li>
                @empty
                    <li class="py-2 text-gray-500">{{ __('No office computer yet: until one is registered, office staff cannot sign in.') }}</li>
                @endforelse
            </ul>
        </section>

        {{-- Office staff and their user accounts --}}
        <section class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
            <h3 class="font-semibold text-gray-900">{{ __('Office staff') }}</h3>
            <form method="POST" action="{{ route('company.firm.office-attendance.company') }}" class="mb-3 flex flex-wrap items-end gap-2 text-sm">
                @csrf @method('PUT')
                <label class="text-xs font-medium text-gray-600">{{ __('Our office staff are the employees of') }}
                    <select name="company_id" onchange="this.form.submit()" class="mt-1 block {{ $input }}">
                        @unless ($company)<option value="">{{ __('-- Choose --') }}</option>@endunless
                        @foreach ($companies as $option)<option value="{{ $option->id }}" @selected($company?->id === $option->id)>{{ $option->establishment_name }}</option>@endforeach
                    </select>
                </label>
            </form>

            <p class="mb-2 text-xs text-gray-500">{{ __('Link each staff member to the HRMS user account they sign in with. Only linked staff are punched and limited to the office computer.') }}</p>
            <ul class="divide-y divide-gray-100 text-sm">
                @forelse ($staff as $employee)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>{{ $employee->employee_code }} · <span class="font-medium">{{ $employee->full_name }}</span></span>
                        <form method="POST" action="{{ route('company.firm.office-attendance.link', $employee) }}">
                            @csrf @method('PUT')
                            <select name="user_id" onchange="this.form.submit()" class="{{ $input }}" aria-label="{{ __('User account of :name', ['name' => $employee->full_name]) }}">
                                <option value="">{{ __('-- No user account --') }}</option>
                                @foreach ($users->filter(fn ($u) => ! $u->employee_id || $u->employee_id === $employee->id) as $user)
                                    <option value="{{ $user->id }}" @selected($linked->get($employee->id)?->id === $user->id)>{{ $user->name }} ({{ $user->email }}){{ $user->role === 'admin' ? ' · '.__('admin') : '' }}</option>
                                @endforeach
                            </select>
                        </form>
                    </li>
                @empty
                    <li class="py-2 text-gray-500">{{ $company ? __('No employees in :company yet. Add them under Employees.', ['company' => $company->establishment_name]) : __('Choose the company first.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>

    {{-- The month's register --}}
    <div class="mb-2 flex flex-wrap items-end justify-between gap-3">
        <h3 class="text-lg font-semibold text-gray-900">{{ __('In and out times') }}</h3>
        <form method="GET" class="flex items-end gap-2">
            <input type="month" name="month" value="{{ $month->format('Y-m') }}" onchange="this.form.submit()" class="{{ $input }}" aria-label="{{ __('Month') }}">
        </form>
    </div>
    <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-xs">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="sticky left-0 bg-gray-50 px-3 py-2">{{ __('Staff') }}</th>
                        @foreach ($days as $day)
                            <th @class(['px-2 py-2 text-center', 'text-gray-400' => $day->isSunday()])>{{ $day->format('d') }}<div class="font-normal">{{ $day->format('D') }}</div></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($staff as $employee)
                        <tr>
                            <td class="sticky left-0 whitespace-nowrap bg-white px-3 py-2 text-sm">
                                <a href="{{ route('attendance.raw-data', ['employee' => $employee->uuid, 'month' => $month->format('Y-m')]) }}" class="font-medium text-brand-700 underline" title="{{ __('Correct punches in Attendance raw data') }}">{{ $employee->full_name }}</a>
                                @unless ($linked->has($employee->id))<div class="text-xs text-warn">{{ __('no user account') }}</div>@endunless
                            </td>
                            @foreach ($days as $day)
                                @php
                                    $dayPunches = $punches->get($employee->id.'|'.$day->toDateString(), collect());
                                    $in = $dayPunches->firstWhere('type', 'in'); $out = $dayPunches->where('type', 'out')->last();
                                @endphp
                                <td class="whitespace-nowrap px-2 py-2 text-center tabular-nums">
                                    @if ($in || $out)
                                        <div class="text-success">{{ $time($in) ?? '—' }}</div>
                                        <div @class(['text-gray-700' => $out, 'text-danger' => ! $out && ! $day->isToday()])>{{ $time($out) ?? ($day->isToday() ? '…' : __('no out')) }}</div>
                                    @else
                                        <span class="text-gray-300">·</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <x-empty-state colspan="{{ $days->count() + 1 }}">{{ __('No office staff.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <p class="mt-2 text-xs text-gray-500">{{ __('Green: first sign-in (in). Below it: sign-out (out). "no out" means they did not sign out that day; correct it in Attendance raw data (click the name).') }}</p>
</x-app-layout>
