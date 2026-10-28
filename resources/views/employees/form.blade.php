<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ $employee->exists ? __('Edit employee') : __('Add employee') }}</h2>
            @if ($employee->exists)
                <p class="mt-1 text-sm text-ink-3">{{ __('Employee id') }} <span class="font-mono">{{ $employee->employee_code }}</span> · {{ $employee->full_name }}</p>
            @elseif ($joining ?? null)
                <p class="mt-1 text-sm text-ink-3">{{ __('From the joining form :name sent on :date. Check their details, then choose the company, joining date and salary.', ['name' => $joining->full_name, 'date' => $joining->created_at->format('d M Y')]) }}</p>
            @endif
        </div>
    </div>

    @include('employees._form')
</x-app-layout>
