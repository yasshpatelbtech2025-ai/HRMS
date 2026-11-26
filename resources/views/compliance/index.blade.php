<x-app-layout>
    <x-slot name="header">{{ __('Compliance') }}</x-slot>

    <x-section-tabs section="compliance" />

    @php $forms = $acts[$act]['forms']; @endphp

    <div>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Company compliance') }}</h2>
            <form method="GET" action="{{ route('compliance.index') }}">
                <input type="hidden" name="act" value="{{ $act }}">
                <select name="company" onchange="this.form.submit()" class="min-w-64 rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" aria-label="{{ __('Company') }}">
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->label }}</option>
                    @endforeach
                </select>
            </form>
            @if ($company)
                <a href="{{ route('compliance.print', ['company' => $company->uuid]) }}" class="inline-flex items-center rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Print / download forms') }}</a>
            @endif
        </div>
        @php
            $live = collect($acts)->reject(fn ($a) => $a['coming_soon'] ?? false);
            $formCount = $live->sum(fn ($a) => count($a['forms'] ?? []));
        @endphp
        <x-stat-strip :items="[
            ['label' => __('Acts available'), 'value' => $live->count()],
            ['label' => __('Forms and registers'), 'value' => $formCount],
            ['label' => __('Coming soon'), 'value' => count($acts) - $live->count()],
        ]" />

        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">

        @if (! $company)
            <p class="px-5 py-10 text-center text-sm text-gray-500">{{ __('Add a company first.') }} <a href="{{ route('company.index') }}" class="text-brand-600 hover:underline">{{ __('Go to Company') }}</a></p>
        @else
            <div class="px-5 py-5">
                <h3 class="mb-4 text-center text-xl font-semibold text-gray-900">{{ $company->establishment_name }}</h3>

                <nav class="flex flex-wrap justify-center gap-2" aria-label="{{ __('Acts') }}">
                    @foreach ($acts as $key => $definition)
                        <a href="{{ route('compliance.index', ['company' => $company->uuid, 'act' => $key]) }}" @if ($key === $act) aria-current="page" @endif
                           class="relative rounded-md px-3 py-2 text-sm font-semibold {{ $key === $act ? 'bg-brand-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            {{ $definition['label'] }}
                            @if ($definition['coming_soon'] ?? false)
                                <span class="ms-1 rounded-full {{ $key === $act ? 'bg-white/20' : 'bg-white' }} px-1.5 text-xs font-medium">{{ __('coming soon') }}</span>
                            @elseif ($definition['forms'])
                                <span class="ms-1 rounded-full {{ $key === $act ? 'bg-white/20' : 'bg-white' }} px-1.5 text-xs">{{ count($definition['forms']) }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="border-t border-gray-200">
                <h4 class="bg-gray-50 px-5 py-3 text-center text-sm font-bold uppercase text-gray-800">{{ $acts[$act]['title'] }}</h4>
                @if ($acts[$act]['coming_soon'] ?? false)
                    <p class="px-5 py-10 text-center text-sm text-gray-500">{{ __(':act forms are coming soon.', ['act' => $acts[$act]['label']]) }}</p>
                @elseif (empty($forms))
                    <p class="px-5 py-10 text-center text-sm text-gray-500">{{ __('The forms for this act will be added once their pages are shared.') }}</p>
                @else
                    <ul class="grid grid-cols-1 divide-y divide-gray-100 sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-3">
                        @foreach ($forms as $key => $definition)
                            <li class="border-gray-100 p-4 sm:border-b">
                                @if (isset($definition['view']))
                                    <a href="{{ route('compliance.forms.show', [$company, $key]) }}" class="font-medium text-brand-700 hover:underline">{{ $definition['title'] }}</a>
                                @elseif (isset($definition['document']))
                                    <a href="{{ route('compliance.forms.show', [$company, $key]) }}" target="_blank" class="font-medium text-brand-700 hover:underline">{{ $definition['title'] }}</a>
                                    <a href="{{ route('compliance.forms.show', [$company, $key, 'output' => 'download']) }}" class="ms-1 text-xs text-gray-500 hover:underline">{{ __('Download PDF') }}</a>
                                @elseif (isset($definition['link']))
                                    <a href="{{ route($definition['link'], ($definition['params'] ?? []) + (isset($definition['params']) ? ['company' => $company->uuid] : [])) }}" class="font-medium text-brand-700 hover:underline">{{ $definition['title'] }}</a>
                                    @isset ($definition['note'])<span class="block text-xs text-gray-500">{{ __($definition['note']) }}</span>@endisset
                                @else
                                    <span class="font-medium text-gray-500">{{ $definition['title'] }}</span>
                                    <span class="ms-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-500">{{ __('coming soon') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    </div>
    </div>
</x-app-layout>
