{{-- Company › Office computer (admins and users): set this computer once; changes need the director. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Company') }}</x-slot>

    <x-section-tabs section="company" />

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Office computer') }}</h2>
        <p class="text-sm text-gray-500">{{ __('You can use the HRMS only from your own office computer. Your first sign-in of the day and your sign-out are your office attendance.') }}</p>
    </div>

    <section class="max-w-2xl space-y-4 rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200">
        @if (! $device)
            <div class="rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <p class="font-semibold">{{ __('Set your office computer to start.') }}</p>
                <p class="mt-1">{{ __('Do this on the computer you use at the office. Once set, it is locked: you will only be able to sign in from it, and changing it needs the director\'s approval.') }}</p>
            </div>
            <p class="text-sm text-gray-700">{{ __('This computer: :label', ['label' => $label]) }}</p>
            <form method="POST" action="{{ route('company.office-computer.store') }}">
                @csrf
                <x-primary-button>{{ __('Make this my office computer') }}</x-primary-button>
            </form>
        @else
            <div class="flex items-start gap-3 rounded-md bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                <x-icon name="check-circle" class="mt-0.5 size-5 shrink-0" />
                <div>
                    <p class="font-semibold">{{ $thisOne ? __('This is your office computer.') : __('Your office computer is set.') }}</p>
                    <p class="mt-1">{{ __(':name, set on :date. It is locked.', ['name' => $device->name, 'date' => $device->created_at->format('d M Y')]) }}</p>
                </div>
            </div>
            <div class="text-sm text-gray-600">
                <p class="font-medium text-gray-900">{{ __('Need to change it?') }}</p>
                <p class="mt-1">{{ __('Sign in on the new computer with your email and password. The sign-in is refused and the director is asked to approve that computer; once they approve, sign in there again. Your old computer then stops working.') }}</p>
            </div>
            @if ($pending)
                <p class="rounded-md bg-sunken px-3 py-2 text-sm text-gray-700">{{ __('Waiting for the director: change to :name (asked :when).', ['name' => $pending->name, 'when' => $pending->updated_at->format('d M Y, H:i')]) }}</p>
            @elseif ($last)
                <p class="text-xs text-gray-500">{{ $last->status === 'approved'
                    ? __('Last change approved on :date.', ['date' => $last->decided_at->format('d M Y')])
                    : __('Your request of :date to use :name was refused.', ['date' => $last->created_at->format('d M Y'), 'name' => $last->name]) }}</p>
            @endif
        @endif
    </section>
</x-app-layout>
