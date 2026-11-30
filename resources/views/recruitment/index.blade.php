{{-- Recruitment › Resume: every candidate's resume, searchable by each detail read from it. --}}
@php
    use App\Http\Controllers\ResumeController;
    use App\Support\PageAccess;
    use App\Support\Resumes\ResumeParser;
@endphp
<x-app-layout>
    <x-slot name="header">{{ __('Resume') }}</x-slot>

    <x-section-tabs section="recruitment" />

    @php
        $input = 'block w-full rounded-md border-line-strong bg-surface text-sm shadow-hairline focus:border-primary focus:ring-2 focus:ring-primary/20';
        $label = 'mb-1 block text-xs font-medium text-ink-2';
        $active = collect(request()->only(ResumeController::FILTERS))->filter(fn ($v) => filled($v));
        $canAdd = PageAccess::level(auth()->user(), 'recruitment.store') === PageAccess::WRITE;
        $statusUrl = fn (?string $status) => route('recruitment.index', array_filter(['status' => $status, 'per_page' => request('per_page')]));
        $genders = ['male' => __('Male'), 'female' => __('Female'), 'transgender' => __('Transgender')];
        $button = 'inline-flex items-center gap-2 rounded-md border border-line-strong bg-surface px-3 py-2 text-sm font-medium text-ink shadow-hairline hover:bg-sunken';
    @endphp

    <div x-data="{ filtersOpen: $persist(true).as('recruitment:filters') }">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-ink">{{ __('Resumes') }}</h2>
                <p class="mt-0.5 text-sm text-ink-3">{{ __('Each resume is read into its details when it is added. Search any word at the top, or filter by each detail.') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <button type="button" x-on:click="filtersOpen = ! filtersOpen" :aria-expanded="filtersOpen" class="{{ $button }}">
                    <x-icon name="funnel" class="size-4" />
                    <span x-text="filtersOpen ? @js(__('Hide filters')) : @js(__('Filters'))">{{ __('Filters') }}</span>
                    @if ($active->isNotEmpty())<span class="rounded-full bg-primary px-1.5 text-xs font-semibold text-white">{{ $active->count() }}</span>@endif
                </button>
                @if ($canAdd)
                    <button type="button" x-on:click="$dispatch('open-modal', 'upload-resumes')"
                            class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">
                        <x-icon name="upload" class="size-4" />{{ __('Upload resumes') }}
                    </button>
                    <button type="button" x-on:click="$dispatch('open-modal', 'upload-candidates')"
                            class="inline-flex items-center gap-2 rounded-md border border-line-strong bg-surface px-3 py-2 text-sm font-medium text-ink shadow-hairline hover:bg-sunken">
                        <x-icon name="upload" class="size-4" />{{ __('Upload candidates (Excel)') }}
                    </button>
                @endif
            </div>
        </div>

        <x-stat-strip :items="[
            ['label' => __('All resumes'), 'value' => $stats['total'], 'href' => $statusUrl(null), 'active' => ! request('status')],
            ['label' => __('Added this month'), 'value' => $stats['month'], 'hint' => now()->format('F Y')],
            ['label' => __('Details to check'), 'value' => $stats['check'], 'tone' => $stats['check'] ? 'warn' : null, 'href' => $statusUrl('check'), 'active' => request('status') === 'check',
                'hint' => __('Not all details were read')],
        ]" />

        <div class="rounded-lg bg-surface shadow-sm ring-1 ring-line">
            {{-- Filters: every detail read from the resumes. --}}
            <form method="GET" action="{{ route('recruitment.index') }}" x-show="filtersOpen" x-transition role="search" aria-label="{{ __('Filter resumes') }}"
                  class="border-b border-line bg-sunken/60 px-5 py-4 print:hidden">
                @foreach (['search', 'sort', 'direction', 'per_page'] as $keep)
                    @if (filled(request($keep)) && is_scalar(request($keep)))<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
                @endforeach
                <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
                    <label><span class="{{ $label }}">{{ __('Name') }}</span>
                        <input type="text" name="name" value="{{ request('name') }}" class="{{ $input }}" placeholder="{{ __('Any part of the name') }}"></label>
                    <label><span class="{{ $label }}">{{ __('Phone') }}</span>
                        <input type="text" name="phone" value="{{ request('phone') }}" inputmode="numeric" class="{{ $input }}" placeholder="{{ __('Any digits of it') }}"></label>
                    <label><span class="{{ $label }}">{{ __('Email') }}</span>
                        <input type="text" name="email" value="{{ request('email') }}" class="{{ $input }}"></label>
                    <label><span class="{{ $label }}">{{ __('Gender') }}</span>
                        <select name="gender" class="{{ $input }}">
                            <option value="">{{ __('Any') }}</option>
                            @foreach ($genders as $value => $text)<option value="{{ $value }}" @selected(request('gender') === $value)>{{ $text }}</option>@endforeach
                        </select></label>
                    <div><span class="{{ $label }}">{{ __('Age (years)') }}</span>
                        <div class="flex items-center gap-2">
                            <input type="number" name="age_from" value="{{ request('age_from') }}" min="14" max="100" class="{{ $input }}" placeholder="{{ __('From') }}" aria-label="{{ __('Age from') }}">
                            <span class="text-ink-3">–</span>
                            <input type="number" name="age_to" value="{{ request('age_to') }}" min="14" max="100" class="{{ $input }}" placeholder="{{ __('To') }}" aria-label="{{ __('Age to') }}">
                        </div></div>
                    <label><span class="{{ $label }}">{{ __('Highest qualification') }}</span>
                        <select name="level" class="{{ $input }}">
                            <option value="">{{ __('Any') }}</option>
                            @foreach (ResumeParser::LEVELS as $value => [$text])<option value="{{ $value }}" @selected(request('level') === $value)>{{ __($text) }}</option>@endforeach
                        </select></label>
                    <label><span class="{{ $label }}">{{ __('Qualification or course') }}</span>
                        <input type="text" name="qualification" value="{{ request('qualification') }}" class="{{ $input }}" placeholder="{{ __('e.g. ITI, Mechanical, B.Com') }}"></label>
                    <div><span class="{{ $label }}">{{ __('Experience (years)') }}</span>
                        <div class="flex items-center gap-2">
                            <input type="number" name="experience_from" value="{{ request('experience_from') }}" min="0" max="60" step="0.5" class="{{ $input }}" placeholder="{{ __('From') }}" aria-label="{{ __('Experience from') }}">
                            <span class="text-ink-3">–</span>
                            <input type="number" name="experience_to" value="{{ request('experience_to') }}" min="0" max="60" step="0.5" class="{{ $input }}" placeholder="{{ __('To') }}" aria-label="{{ __('Experience to') }}">
                        </div></div>
                    <label><span class="{{ $label }}">{{ __('Skills') }}</span>
                        <input type="text" name="skills" value="{{ request('skills') }}" class="{{ $input }}" placeholder="{{ __('e.g. welding, ETP (each must match)') }}"></label>
                    <label><span class="{{ $label }}">{{ __('Company worked at') }}</span>
                        <input type="text" name="company" value="{{ request('company') }}" class="{{ $input }}"></label>
                    <label><span class="{{ $label }}">{{ __('Designation or post') }}</span>
                        <input type="text" name="designation" value="{{ request('designation') }}" class="{{ $input }}" placeholder="{{ __('e.g. Fitter, Operator') }}"></label>
                    <label><span class="{{ $label }}">{{ __('City / district') }}</span>
                        <input type="text" name="city" value="{{ request('city') }}" class="{{ $input }}"></label>
                    <label><span class="{{ $label }}">{{ __('State') }}</span>
                        <select name="state" class="{{ $input }}">
                            <option value="">{{ __('Any') }}</option>
                            @foreach ($states as $state)<option value="{{ $state }}" @selected(request('state') === $state)>{{ $state }}</option>@endforeach
                        </select></label>
                    <label><span class="{{ $label }}">{{ __('Language known') }}</span>
                        <input type="text" name="language" value="{{ request('language') }}" class="{{ $input }}" placeholder="{{ __('e.g. Gujarati') }}"></label>
                    <div><span class="{{ $label }}">{{ __('Added between') }}</span>
                        <div class="flex items-center gap-2">
                            <input type="date" name="added_from" value="{{ request('added_from') }}" class="{{ $input }}" aria-label="{{ __('Added from') }}">
                            <span class="text-ink-3">–</span>
                            <input type="date" name="added_to" value="{{ request('added_to') }}" class="{{ $input }}" aria-label="{{ __('Added to') }}">
                        </div></div>
                    <label><span class="{{ $label }}">{{ __('Reading') }}</span>
                        <select name="status" class="{{ $input }}">
                            <option value="">{{ __('Any') }}</option>
                            <option value="read" @selected(request('status') === 'read')>{{ __('Read') }}</option>
                            <option value="check" @selected(request('status') === 'check')>{{ __('Details to check') }}</option>
                        </select></label>
                </div>
                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <button class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700"><x-icon name="search" class="size-4" />{{ __('Find') }}</button>
                    @if ($active->isNotEmpty() || request('search'))
                        <a href="{{ route('recruitment.index', array_filter(['per_page' => request('per_page')])) }}" class="rounded-md px-3 py-2 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Clear all') }}</a>
                    @endif
                    <p class="ms-auto text-xs text-ink-3">{{ __('Religion and marital status are not filters: they are not a reason to pick a candidate. They are still shown on each resume.') }}</p>
                </div>
            </form>

            <x-list-toolbar :action="route('recruitment.index')" :per-page="$perPage" copy :placeholder="__('Search all resumes: name, skill, company, place, any word…')" />

            <div class="overflow-x-auto" x-data="bulkSelect">
                <x-bulk-bar :action="route('recruitment.bulk')" noun="resume|resumes"
                            :actions="['delete' => [__('Delete'), 'danger', __('Delete :count selected resume(s)? They can be restored for 30 days from Settings › Recently deleted.')]]" />
                <table class="min-w-full divide-y divide-line text-sm">
                    <thead class="bg-sunken text-left text-13 font-semibold text-ink-2">
                        <tr>
                            @can('delete-records')
                                <th class="w-10 px-4 py-3"><input type="checkbox" class="size-4 rounded border-line-strong text-primary focus:ring-primary/30" :checked="allOnPage()" :indeterminate="someOnPage()" x-on:change="toggleAll($event.target.checked)" aria-label="{{ __('Select all on this page') }}"></th>
                            @endcan
                            <x-sort-header column="name" class="px-4 py-3">{{ __('Candidate') }}</x-sort-header>
                            <th class="px-4 py-3">{{ __('Contact') }}</th>
                            <x-sort-header column="age" class="px-4 py-3">{{ __('Age') }}</x-sort-header>
                            <th class="px-4 py-3">{{ __('Qualification') }}</th>
                            <x-sort-header column="experience" class="px-4 py-3">{{ __('Experience') }}</x-sort-header>
                            <th class="px-4 py-3">{{ __('Current / last job') }}</th>
                            <th class="px-4 py-3">{{ __('Place') }}</th>
                            <th class="px-4 py-3">{{ __('Skills') }}</th>
                            <x-sort-header column="added" class="px-4 py-3">{{ __('Added') }}</x-sort-header>
                            <th class="px-4 py-3"><span class="sr-only">{{ __('Action') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($resumes as $resume)
                            <tr class="align-top hover:bg-sunken/60" :class="selected.includes(@js($resume->uuid)) && 'bg-primary-soft/40'">
                                @can('delete-records')
                                    <td class="px-4 py-3"><input type="checkbox" class="size-4 rounded border-line-strong text-primary focus:ring-primary/30" value="{{ $resume->uuid }}" x-model="selected" data-bulk-id aria-label="{{ __('Select :name', ['name' => $resume->name ?: $resume->original_name]) }}"></td>
                                @endcan
                                <td class="px-4 py-3">
                                    <a href="{{ route('recruitment.show', $resume) }}" class="font-medium text-ink hover:text-primary hover:underline">{{ $resume->name ?: __('(no name read)') }}</a>
                                    <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-3">
                                        <span class="rounded bg-sunken px-1.5 py-0.5 font-mono uppercase ring-1 ring-line">{{ $resume->file_type ?: __('Sheet') }}</span>
                                        @if ($resume->read_status !== 'read')<span class="rounded bg-warn-soft px-1.5 py-0.5 font-medium text-warn">{{ __(\App\Models\Resume::STATUSES[$resume->read_status]) }}</span>@endif
                                        @if ($resume->applied_for)<span>{{ __('For :post', ['post' => $resume->applied_for]) }}</span>@endif
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($resume->phone)<span class="block whitespace-nowrap tabular">{{ $resume->phone }}</span>@endif
                                    @if ($resume->email)<span class="block max-w-[14rem] truncate text-xs text-ink-3" title="{{ $resume->email }}">{{ $resume->email }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $resume->age() ?? '–' }}
                                    @if ($resume->gender)<span class="block text-xs text-ink-3">{{ $genders[$resume->gender] ?? $resume->gender }}</span>@endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="block max-w-[12rem]">{{ $resume->qualification ?? '–' }}</span>
                                    @if ($resume->levelLabel() && $resume->levelLabel() !== $resume->qualification)<span class="block text-xs text-ink-3">{{ __($resume->levelLabel()) }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 tabular">{{ $resume->experience_years !== null ? trans_choice(':years year|:years years', $resume->experience_years == 1 ? 1 : 2, ['years' => rtrim(rtrim(number_format($resume->experience_years, 1), '0'), '.')]) : '–' }}</td>
                                <td class="px-4 py-3">
                                    <span class="block max-w-[14rem]">{{ $resume->designation ?? '' }}</span>
                                    @if ($resume->current_company)<span class="block max-w-[14rem] truncate text-xs text-ink-3" title="{{ $resume->current_company }}">{{ $resume->current_company }}</span>@endif
                                    @if (! $resume->designation && ! $resume->current_company)–@endif
                                </td>
                                <td class="px-4 py-3">
                                    {{ $resume->city ?? '' }}@if ($resume->city && $resume->state),@endif
                                    @if ($resume->state)<span class="block text-xs text-ink-3">{{ $resume->state }}</span>@endif
                                    @if (! $resume->city && ! $resume->state)–@endif
                                </td>
                                <td class="px-4 py-3">
                                    @php $skills = $resume->skillList(); @endphp
                                    <span class="flex max-w-[16rem] flex-wrap gap-1">
                                        @foreach (array_slice($skills, 0, 3) as $skill)
                                            <span class="max-w-full truncate rounded bg-sunken px-1.5 py-0.5 text-xs text-ink-2 ring-1 ring-line" title="{{ $skill }}">{{ \Illuminate\Support\Str::limit($skill, 40) }}</span>
                                        @endforeach
                                        @if (count($skills) > 3)<span class="text-xs text-ink-3">+{{ count($skills) - 3 }}</span>@endif
                                        @if (! $skills)–@endif
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-13 text-ink-2">{{ $resume->created_at->format('d M Y') }}</td>
                                <td class="px-4 py-3">
                                    <x-row-menu>
                                        <a href="{{ route('recruitment.show', $resume) }}" role="menuitem" class="flex items-center gap-2 rounded-[5px] px-2.5 py-1.5 text-sm text-ink hover:bg-sunken"><x-icon name="eye" class="size-4 text-ink-3" />{{ __('Open') }}</a>
@if ($resume->hasFile())
                                        <a href="{{ route('recruitment.file', $resume) }}" @if ($resume->opensInBrowser()) target="_blank" rel="noopener" @endif role="menuitem" class="flex items-center gap-2 rounded-[5px] px-2.5 py-1.5 text-sm text-ink hover:bg-sunken"><x-icon name="document" class="size-4 text-ink-3" />{{ $resume->opensInBrowser() ? __('View the file') : __('Download the file') }}</a>
                                        @endif
                                        @if ($canAdd)
                                            <a href="{{ route('recruitment.edit', $resume) }}" role="menuitem" class="flex items-center gap-2 rounded-[5px] px-2.5 py-1.5 text-sm text-ink hover:bg-sunken"><x-icon name="pencil" class="size-4 text-ink-3" />{{ __('Edit details') }}</a>
                                        @endif
                                        @can('delete-records')
                                            <form method="POST" action="{{ route('recruitment.destroy', $resume) }}" data-confirm="{{ __('Delete the resume of :name? It can be restored for 30 days from Settings › Recently deleted.', ['name' => $resume->name ?: $resume->original_name]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button role="menuitem" class="row-menu-danger flex w-full items-center gap-2 rounded-[5px] px-2.5 py-1.5 text-start text-sm text-danger hover:bg-danger-soft"><x-icon name="trash" class="size-4" />{{ __('Delete') }}</button>
                                            </form>
                                        @endcan
                                    </x-row-menu>
                                </td>
                            </tr>
                        @empty
                            @if ($active->isNotEmpty() || request('search'))
                                <x-empty-state colspan="11" icon="search" :title="__('No resumes match these filters.')">{{ __('Try fewer filters or other words.') }}</x-empty-state>
                            @else
                                <x-empty-state colspan="11" icon="users" :title="__('No resumes yet')">
                                    {{ __('Upload resumes (PDF, Word or photos), one or many at once: each is read into its details for searching.') }}
                                    @if ($canAdd)
                                        <x-slot name="action"><button type="button" x-on:click="$dispatch('open-modal', 'upload-resumes')" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="upload" class="size-4" />{{ __('Upload resumes') }}</button></x-slot>
                                    @endif
                                </x-empty-state>
                            @endif
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-list-footer :paginator="$resumes" />
        </div>
    </div>

    @if ($canAdd)
        @include('recruitment._upload')
        @include('recruitment._candidates')
    @endif
</x-app-layout>
