{{--
    Company › User access › Page access (the director): for one user, each tab of the menu
    with No access / Read only / Read & write. A whole section can be set at once.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Company') }}</x-slot>

    <x-section-tabs section="company" />

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Page access: :name', ['name' => $user->name]) }}</h2>
            <p class="text-sm text-gray-500">
                @if ($user->isAdmin())
                    {{ __('Choose what :name can open; as an admin they have every page until you limit them here. Read only lets them look and print but not save, change or delete anything. On the pages they can open they see every company, and what only the director does (approving salary, bonus and bank account changes) stays yours.', ['name' => $user->name]) }}
                @else
                    {{ __('Choose what :name can open. Read only lets them look and print but not save or change anything. Whatever they can open, they only see the companies ticked for them, and they can never delete.', ['name' => $user->name]) }}
                @endif
            </p>
        </div>
        <a href="{{ route('company.user-access') }}" class="text-sm font-medium text-brand-700 hover:underline">{{ __('Back to User access') }}</a>
    </div>

    <form method="POST" action="{{ route('company.user-access.pages.update', $user) }}" x-data="{ levels: @js($levels) }" class="space-y-4">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($tabs as $section => $sectionTabs)
                <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-2.5">
                        <h3 class="font-semibold text-gray-900">{{ __($sections[$section] ?? \Illuminate\Support\Str::headline($section)) }}</h3>
                        <div class="flex gap-1 text-xs">
                            <span class="py-1 text-gray-500">{{ __('Whole section:') }}</span>
                            @foreach (\App\Support\PageAccess::LEVELS as $level => $label)
                                <button type="button" class="rounded px-2 py-1 font-medium text-brand-700 hover:bg-brand-50"
                                        x-on:click="@js(array_keys($sectionTabs)).forEach((t) => levels[t] = @js($level))">{{ __($label) }}</button>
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

        <div class="flex justify-end">
            <x-primary-button>{{ __('Save page access') }}</x-primary-button>
        </div>
    </form>
</x-app-layout>
