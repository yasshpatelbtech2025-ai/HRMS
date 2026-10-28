<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    <div>
        <div class="mb-4">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('New joiners') }}</h2>
            <p class="mt-1 max-w-3xl text-sm text-ink-3">{{ __('Send new employees the joining form link. Their details arrive here; Add as employee opens the Add employee form filled in, for you to choose the company, joining date and salary.') }}</p>
        </div>

        {{-- The joining form link --}}
        <div class="mb-4 rounded-lg border border-line bg-surface px-5 py-4 shadow-hairline">
            <h3 class="text-sm font-semibold text-ink">{{ __('Joining form link') }}</h3>
            @if ($link)
                {{-- The clipboard API needs a secure page and permission; selecting the text and copying is the fallback. --}}
                <div class="mt-2 flex flex-wrap items-center gap-2" x-data="{
                    copied: false,
                    copy() {
                        const done = () => { this.copied = true; setTimeout(() => this.copied = false, 2000) };
                        const fallback = () => { this.$refs.link.select(); if (document.execCommand('copy')) done() };
                        navigator.clipboard?.writeText(this.$refs.link.value).then(done, fallback) ?? fallback();
                    },
                }">
                    <input type="text" readonly x-ref="link" value="{{ $link }}" aria-label="{{ __('Joining form link') }}" x-on:focus="$el.select()"
                           class="h-9 min-w-0 flex-1 rounded-md border-line-strong bg-sunken font-mono text-13 text-ink sm:max-w-xl">
                    <x-ui.button type="button" icon="document" x-on:click="copy()">
                        <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))">{{ __('Copy link') }}</span>
                    </x-ui.button>
                    <a href="{{ $link }}" target="_blank" class="inline-flex h-9 items-center rounded-md px-3 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Open') }}</a>
                    <form method="POST" action="{{ route('employees.joiners.link') }}" data-confirm="{{ __('Make a new link? The current link will stop working.') }}">
                        @csrf
                        <x-ui.button variant="ghost">{{ __('New link') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('employees.joiners.link.disable') }}" data-confirm="{{ __('Turn the link off? New employees will not be able to open it until you make a new one.') }}">
                        @csrf
                        <x-ui.button variant="danger-ghost">{{ __('Turn off') }}</x-ui.button>
                    </form>
                </div>
                <p class="mt-2 text-xs text-ink-3">{{ __('Anyone with this link can send a joining form, so share it only with new employees (e.g. on WhatsApp or email).') }}</p>
            @else
                <div class="mt-2 flex flex-wrap items-center gap-3">
                    <p class="text-sm text-ink-3">{{ __('There is no link yet, or it was turned off.') }}</p>
                    <form method="POST" action="{{ route('employees.joiners.link') }}">
                        @csrf
                        <x-ui.button>{{ __('Make link') }}</x-ui.button>
                    </form>
                </div>
            @endif
        </div>

        <x-stat-strip :items="[
            ['label' => __('Waiting to be added'), 'value' => $pendingCount, 'tone' => $pendingCount ? 'warn' : null,
                'href' => route('employees.joiners', ['status' => 'pending']), 'active' => request('status') === 'pending'],
            ['label' => __('Added as employees'), 'value' => $addedCount, 'tone' => 'success',
                'href' => route('employees.joiners', ['status' => 'added']), 'active' => request('status') === 'added'],
        ]" />

        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
            <x-list-toolbar :action="route('employees.joiners')" :per-page="$perPage" :exports="[
                __('Excel') => route('employees.joiners.export', ['xlsx'] + request()->query()),
                __('CSV') => route('employees.joiners.export', ['csv'] + request()->query()),
            ]" />

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="px-5 py-3">{{ __('Sl') }}</th>
                            <th class="px-5 py-3">{{ __('Name') }}</th>
                            <th class="px-5 py-3">{{ __('Phone') }}</th>
                            <th class="px-5 py-3">{{ __('Email') }}</th>
                            <th class="px-5 py-3">{{ __('Sent on') }}</th>
                            <th class="px-5 py-3">{{ __('Status') }}</th>
                            <th class="px-5 py-3">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($forms as $form)
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3 text-gray-500">{{ $forms->firstItem() + $loop->index }}</td>
                                <td class="px-5 py-3 font-medium text-gray-900">{{ $form->full_name }}</td>
                                <td class="px-5 py-3">{{ $form->phone }}</td>
                                <td class="px-5 py-3">{{ $form->email }}</td>
                                <td class="px-5 py-3 whitespace-nowrap">{{ $form->created_at->format('d M Y, H:i') }}</td>
                                <td class="px-5 py-3">
                                    @if ($form->employee)
                                        <x-ui.badge tone="success">{{ __('Added') }} · <a href="{{ route('employees.show', $form->employee) }}" class="font-mono hover:underline">{{ $form->employee->employee_code }}</a></x-ui.badge>
                                    @elseif ($form->employee_id)
                                        <x-ui.badge>{{ __('Added (employee deleted)') }}</x-ui.badge>
                                    @else
                                        <x-ui.badge tone="warn">{{ __('Pending') }}</x-ui.badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-1">
                                        @unless ($form->employee_id)
                                            <x-ui.button size="sm" :href="route('employees.create', ['joining' => $form->uuid])">{{ __('Add as employee') }}</x-ui.button>
                                        @endunless
                                        <x-row-actions :editable="false" :delete-url="route('employees.joiners.destroy', $form)"
                                                       :delete-confirm="__('Delete the joining form from :name? Their details and documents on it will be removed.', ['name' => $form->full_name])" />
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state colspan="7" icon="inbox">{{ request('search') ? __('No joining forms match your search.') : __('No joining forms yet. Send new employees the link above.') }}</x-empty-state>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-list-footer :paginator="$forms" />
        </div>
    </div>
</x-app-layout>
