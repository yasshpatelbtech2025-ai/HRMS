{{-- Settings › Menu: tick what appears on the main menu; each section with its pages under it. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Settings') }}</x-slot>

    <x-section-tabs section="configs" />

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Menu') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Untick a section or a page to take it off the main menu for everyone. Nothing is deleted: the page still opens from a link, and you can tick it again any time. Settings always stays on the menu.') }}</p>
    </div>

    <form method="POST" action="{{ route('configs.menu.update') }}" class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($items as $section => $item)
                @php $always = $section === \App\Support\Menu::ALWAYS; @endphp
                <fieldset class="rounded-md border border-line p-4" x-data="{ on: {{ $always || ! in_array($section.'.section', $hidden, true) ? 'true' : 'false' }} }">
                    <legend class="px-1">
                        <label class="flex items-center gap-2 text-sm font-semibold text-ink">
                            <input type="checkbox" name="show[]" value="{{ $section }}.section" x-model="on" @disabled($always) @checked($always || ! in_array($section.'.section', $hidden, true))
                                   class="rounded border-line-strong text-primary focus:ring-primary/20 disabled:opacity-50">
                            {{ __($item['label']) }}
                            @if ($always)<span class="text-xs font-normal text-ink-3">({{ __('always shown') }})</span>@endif
                        </label>
                    </legend>
                    <ul class="mt-1 space-y-1.5 ps-6" :class="on || 'opacity-50'">
                        @foreach ($item['tabs'] as $route => $label)
                            <li>
                                <label class="flex items-center gap-2 text-sm text-ink-2">
                                    <input type="checkbox" name="show[]" value="{{ $route }}" @disabled($always) @checked($always || ! in_array($route, $hidden, true))
                                           class="rounded border-line-strong text-primary focus:ring-primary/20 disabled:opacity-50">
                                    {{ __($label) }}
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
            @endforeach
        </div>
        <div class="mt-5 flex justify-end">
            <x-primary-button>{{ __('Save menu') }}</x-primary-button>
        </div>
    </form>
</x-app-layout>
