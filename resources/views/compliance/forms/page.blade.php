<x-app-layout>
    <x-slot name="header">{{ __('Compliance') }}</x-slot>

    @include('compliance.forms._styles')

    @php
        $select = 'rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $btn = 'rounded-md px-3 py-2 text-sm font-semibold';
        // Filters only: the company and form are the link's own (a stray company or company_id in the address must not displace them).
        $query = request()->except(['output', 'company', 'company_id', 'form', '_token']);
        $examView = in_array($view, config('compliance.examination_views'), true);
        // The Gujarat and MP sets say in their definition what they are filtered by (month, year, employee or none).
        $state = str_starts_with($view, 'gj-') || str_starts_with($view, 'mp-') || str_starts_with($view, 'lc-');
        $period = $state ? ($layout['period'] ?? 'month') : null;
        $noFilter = $examView || $view === 'id-card-register' || $period === 'none';
    @endphp

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('compliance.index', ['company' => $company->uuid, 'act' => $act]) }}" class="text-sm text-gray-600 hover:text-gray-900">← {{ __('Compliance') }}</a>
            <h2 class="text-2xl font-bold text-gray-900">{{ $title }}</h2>
            <p class="text-sm text-gray-500">{{ $company->label }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('compliance.forms.show', [$company, $form]) }}" class="flex flex-wrap items-center gap-2">
                @if ($period === 'month' || in_array($view, ['form-17', 'pf-statement'], true))
                    <input type="month" name="month" value="{{ $month->format('Y-m') }}" class="{{ $select }}" aria-label="{{ __('Month') }}">
                @elseif ($period === 'employee' || in_array($view, ['gratuity-form-f', 'pf-form-10c', 'pf-form-19', 'police-verification'], true))
                    <select name="employee" class="{{ $select }} min-w-64" aria-label="{{ __('Employee') }}">
                        <option value="">{{ __('-- Select employee --') }}</option>
                        @foreach ($employees as $option)
                            <option value="{{ $option->uuid }}" @selected($employee?->is($option))>{{ $option->employee_code }} - {{ $option->full_name }}</option>
                        @endforeach
                    </select>
                @elseif ($view === 'form-25')
                    <select name="month" class="{{ $select }}" aria-label="{{ __('Half year ending') }}">
                        <option value="june" @selected($half === 'june')>{{ __('June') }}</option>
                        <option value="december" @selected($half === 'december')>{{ __('December') }}</option>
                    </select>
                    <select name="year" class="{{ $select }}" aria-label="{{ __('Year') }}">
                        @foreach (range((int) date('Y'), 2020) as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach
                    </select>
                @elseif ($view === 'er-1')
                    <select name="quarter" class="{{ $select }}" aria-label="{{ __('Quarter') }}">
                        @foreach ([1 => 'Jan - Mar', 2 => 'Apr - Jun', 3 => 'Jul - Sep', 4 => 'Oct - Dec'] as $value => $label)<option value="{{ $value }}" @selected($quarter === $value)>{{ $label }}</option>@endforeach
                    </select>
                    <select name="year" class="{{ $select }}" aria-label="{{ __('Year') }}">
                        @foreach (range((int) date('Y'), 2020) as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach
                    </select>
                @elseif ($period === 'year' || $view === 'form-29' || str_starts_with($view, 'maternity-'))
                    <select name="year" class="{{ $select }}" aria-label="{{ __('Year') }}">
                        @foreach (range((int) date('Y'), 2020) as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach
                    </select>
                @elseif (in_array($view, ['bonus-form-a', 'bonus-form-b', 'bonus-form-c', 'bonus-form-d'], true))
                    <select name="year" class="{{ $select }}" aria-label="{{ __('Accounting year') }}">
                        @foreach (range((int) date('Y'), 2020) as $option)<option value="{{ $option }}" @selected($startYear === $option)>{{ $option }} - {{ $option + 1 }}</option>@endforeach
                    </select>
                @endif
                @unless ($noFilter)
                    <button class="{{ $btn }} bg-brand-600 text-white hover:bg-brand-700">{{ __('Find') }}</button>
                @endunless
            </form>
            @isset ($export)
                <a href="{{ route('compliance.forms.show', ['company' => $company, 'form' => $form, 'output' => 'xlsx'] + $query) }}" class="{{ $btn }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">{{ __('Excel') }}</a>
                <a href="{{ route('compliance.forms.show', ['company' => $company, 'form' => $form, 'output' => 'csv'] + $query) }}" class="{{ $btn }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">{{ __('CSV') }}</a>
            @endisset
            <a href="{{ route('compliance.forms.show', ['company' => $company, 'form' => $form, 'output' => 'print'] + $query) }}" target="_blank" class="{{ $btn }} bg-brand-600 text-white hover:bg-brand-700">{{ __('Print') }}</a>
            @unless ($noPdf)
                <a href="{{ route('compliance.forms.show', ['company' => $company, 'form' => $form, 'output' => 'pdf'] + $query) }}" class="{{ $btn }} border border-line-strong bg-surface text-ink shadow-hairline hover:bg-sunken">{{ __('Download PDF') }}</a>
            @endunless
        </div>
    </div>

    @unless (old('_modal'))
        <x-input-error class="mb-3" :messages="collect($errors->getMessages())->flatten()->unique()->all()" />
    @endunless

    @php $wide = in_array($view, ['form-17', 'form-29', 'form-32', 'id-card-register', 'bonus-form-a', 'bonus-form-c'], true) || ($layout['landscape'] ?? false); @endphp
    @if ($examView)
        @include('compliance.forms._examinations')
    @else
        <div class="overflow-x-auto rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200">
            @if ($blank ?? false)
                <div class="mb-4 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                    {{ __(':company has no employees yet, so this is the blank form to print and fill by hand.', ['company' => $company->establishment_name]) }}
                    <a href="{{ route('employees.create') }}" class="font-semibold underline">{{ __('Add an employee') }}</a>
                    {{ __('to have it filled in from their profile.') }}
                </div>
            @endif
            <div class="sheet {{ $wide ? '' : 'mx-auto max-w-5xl' }}">
                @include('compliance.forms.sheets.'.$view)
            </div>
        </div>
    @endif
</x-app-layout>
