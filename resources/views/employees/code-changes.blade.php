{{-- Employees › Employee code changes: asked by an admin, approved by the director. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    @php $director = auth()->user()->isDirector(); @endphp

    <a href="{{ route('employees.index') }}" class="mb-3 inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink"><x-icon name="chevron-left" class="size-4" /> {{ __('Back to employee list') }}</a>

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Employee code changes') }}</h2>
        <p class="text-sm text-gray-500">{{ __('An admin asks for a new code on the employee\'s page (Change code); it is used everywhere only once the director approves it here.') }}</p>
    </div>

    @if ($errors->has('change'))
        <div role="alert" class="mb-4 rounded-md border border-danger bg-danger-soft px-4 py-3 text-sm text-danger">{{ $errors->first('change') }}</div>
    @endif

    <section class="overflow-x-auto rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                <tr>
                    <th class="px-4 py-3">{{ __('Employee') }}</th>
                    <th class="px-4 py-3">{{ __('Company') }}</th>
                    <th class="px-4 py-3">{{ __('Old code') }}</th>
                    <th class="px-4 py-3">{{ __('New code') }}</th>
                    <th class="px-4 py-3">{{ __('Reason') }}</th>
                    <th class="px-4 py-3">{{ __('Asked by') }}</th>
                    <th class="px-4 py-3">{{ __('Status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($changes as $c)
                    <tr>
                        <td class="px-4 py-3">
                            @if ($c->employee && ! $c->employee->trashed())
                                <a href="{{ route('employees.show', $c->employee) }}" class="text-primary hover:underline">{{ $c->employee->full_name }}</a>
                            @else
                                {{ $c->employee?->full_name }}
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->employee?->company?->establishment_name }}</td>
                        <td class="px-4 py-3 font-mono">{{ $c->old_code }}</td>
                        <td class="px-4 py-3 font-mono font-semibold">{{ $c->new_code }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->reason }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->requester?->name }}<div class="text-xs text-gray-400">{{ $c->created_at->format('d-m-Y H:i') }}</div></td>
                        <td class="px-4 py-3">
                            @if ($c->status === 'pending')
                                @if ($director)
                                    <div class="flex gap-2">
                                        <form method="POST" action="{{ route('employees.code-changes.approve', $c) }}">@csrf @method('PUT')
                                            <button class="h-8 rounded-md bg-primary px-3 text-xs font-medium text-white hover:bg-primary-hover">{{ __('Approve') }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('employees.code-changes.reject', $c) }}">@csrf @method('PUT')
                                            <button class="h-8 rounded-md border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50">{{ __('Reject') }}</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-700 ring-1 ring-amber-200">{{ __('Waiting for the director') }}</span>
                                @endif
                            @else
                                <span class="rounded-full px-2 py-0.5 text-xs ring-1 {{ $c->status === 'approved' ? 'bg-green-50 text-green-700 ring-green-200' : 'bg-gray-100 text-gray-600 ring-gray-200' }}">{{ $c->status === 'approved' ? __('Approved') : __('Rejected') }}</span>
                                <div class="text-xs text-gray-400">{{ $c->decider?->name }} · {{ $c->decided_at?->format('d-m-Y H:i') }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-empty-state colspan="7" icon="inbox">{{ __('No code changes asked yet.') }}</x-empty-state>
                @endforelse
            </tbody>
        </table>
    </section>
</x-app-layout>
