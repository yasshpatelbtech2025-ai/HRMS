{{--
    Company › User access › Page access (the director): for one user, each tab of the menu
    with No access / Read only / Read & write. A whole section can be set at once.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Company') }}</x-slot>

    <x-section-tabs section="company" />

    @php
        $on = ['none' => 'border-transparent bg-gray-700 text-white', 'read' => 'border-transparent bg-amber-500 text-white', 'write' => 'border-transparent bg-emerald-600 text-white'];
        $allTabs = collect($tabs)->flatMap(fn ($t) => array_keys($t))->values()->all();
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Page access: :name', ['name' => $user->name]) }}</h2>
            <p class="text-sm text-gray-500">
                @if ($user->isAdmin())
                    {{ __('Choose what :name can open; as an admin they have every page until you limit them here. Read only lets them look and print but not save, change or delete anything. On the pages they can open they see every company, and what only the director does (approving salary, bonus and bank account changes) stays yours.', ['name' => $user->name]) }}
                @else
                    {{ __('Choose what :name can open. Read only lets them look and print but not save or change anything. Whatever they can open, they only see the companies ticked for them, and they cannot delete anything you have not allowed under Extra permissions.', ['name' => $user->name]) }}
                @endif
            </p>
        </div>
        <a href="{{ route('company.user-access') }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Back to User access') }}</a>
    </div>

    <form method="POST" action="{{ route('company.user-access.pages.update', $user) }}" x-data="{ levels: @js($levels),
                  setAll(tabs, level) { tabs.forEach((t) => this.levels[t] = level) },
                  allAre(tabs, level) { return tabs.every((t) => this.levels[t] === level) } }" class="space-y-4">
        @csrf
        @method('PUT')

        {{-- Every page at once. --}}
        <div class="flex flex-wrap items-center gap-2 rounded-lg bg-white px-4 py-3 shadow-sm ring-1 ring-gray-200">
            <span class="me-1 text-sm font-semibold text-gray-900">{{ __('All pages') }}</span>
            @foreach (\App\Support\PageAccess::LEVELS as $level => $label)
                <button type="button" x-on:click="setAll(@js($allTabs), @js($level))" :aria-pressed="allAre(@js($allTabs), @js($level))"
                        :class="allAre(@js($allTabs), @js($level)) ? @js($on[$level]) : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
                        class="rounded-md border px-3 py-1.5 text-sm font-semibold shadow-sm">{{ __($label) }}</button>
            @endforeach
            <span class="text-xs text-gray-500">{{ __('Then change single pages below, and save.') }}</span>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($tabs as $section => $sectionTabs)
                <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-2.5">
                        <h3 class="font-semibold text-gray-900">{{ __($sections[$section] ?? \Illuminate\Support\Str::headline($section)) }}</h3>
                        {{-- The whole section at once; lit when every page of it has that level. --}}
                        <div class="flex items-center gap-1" role="group" aria-label="{{ __('Whole section') }}">
                            <span class="me-1 text-xs font-medium text-gray-500">{{ __('Whole section') }}</span>
                            @foreach (\App\Support\PageAccess::LEVELS as $level => $label)
                                <button type="button" x-on:click="setAll(@js(array_keys($sectionTabs)), @js($level))"
                                        :aria-pressed="allAre(@js(array_keys($sectionTabs)), @js($level))"
                                        :class="allAre(@js(array_keys($sectionTabs)), @js($level)) ? @js($on[$level]) : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50'"
                                        class="rounded-md border px-2.5 py-1 text-xs font-semibold shadow-sm">{{ __($label) }}</button>
                            @endforeach
                        </div>
                    </header>
                    <table class="w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($sectionTabs as $tab => $label)
                                <tr>
                                    <td class="px-4 py-2 text-gray-800">{{ __($label) }}</td>
                                    <td class="px-4 py-2">
                                        <div class="flex justify-end gap-1" role="radiogroup" aria-label="{{ __($label) }}">
                                            @foreach (\App\Support\PageAccess::LEVELS as $level => $levelLabel)
                                                <label class="cursor-pointer">
                                                    <input type="radio" name="levels[{{ $tab }}]" value="{{ $level }}" x-model="levels[@js($tab)]" class="peer sr-only">
                                                    <span class="block rounded-md border border-gray-200 px-2.5 py-1 text-xs text-gray-600 peer-checked:border-transparent peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500
                                                        {{ ['none' => 'peer-checked:bg-gray-700 peer-checked:text-white', 'read' => 'peer-checked:bg-amber-500 peer-checked:text-white', 'write' => 'peer-checked:bg-emerald-600 peer-checked:text-white'][$level] }}">{{ __($levelLabel) }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach
        </div>

        {{-- Deletes the director gives this user one by one (PageAccess::GRANTS); admins may delete anyway. --}}
        @if ($user->role === 'user' && auth()->user()->isDirector())
            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <header class="border-b border-gray-100 px-4 py-3">
                    <h3 class="text-sm font-semibold text-gray-900">{{ __('Extra permissions') }}</h3>
                    <p class="text-xs text-gray-500">{{ __('Users cannot delete anything unless you allow it here. They also need Read & write on the page. Anything deleted goes to Recently deleted and can be restored.') }}</p>
                </header>
                <div class="space-y-2 px-4 py-3">
                    @foreach (\App\Support\PageAccess::GRANTS as $grant => $label)
                        <label class="flex items-center gap-2 text-sm text-gray-800">
                            <input type="checkbox" name="grants[]" value="{{ $grant }}" @checked(in_array($grant, (array) ($user->permissions['grants'] ?? []), true))
                                   class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                            {{ __($label) }}
                        </label>
                    @endforeach
                </div>
            </section>
        @endif

        <div class="flex justify-end">
            <x-primary-button>{{ __('Save page access') }}</x-primary-button>
        </div>
    </form>
</x-app-layout>
