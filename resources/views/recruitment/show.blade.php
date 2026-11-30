{{-- One resume: everything read from it, the file, and the HR notes. --}}
@php
    use App\Models\Resume;
    use App\Support\PageAccess;
@endphp
<x-app-layout>
    <x-slot name="header">{{ __('Resume') }}</x-slot>

    <x-section-tabs section="recruitment" />

    @php
        $canEdit = PageAccess::level(auth()->user(), 'recruitment.update') === PageAccess::WRITE;
        $genders = ['male' => __('Male'), 'female' => __('Female'), 'transgender' => __('Transgender')];
        $marital = config('employee.marital_statuses');
        $years = $resume->experience_years;
        $yearsText = $years !== null ? trans_choice(':years year|:years years', $years == 1 ? 1 : 2, ['years' => rtrim(rtrim(number_format($years, 1), '0'), '.')]) : null;
        $button = 'inline-flex items-center gap-2 rounded-md border border-line-strong bg-surface px-3 py-2 text-sm font-medium text-ink shadow-hairline hover:bg-sunken';
        $row = fn (string $label, $value) => filled($value) ? '<div class="grid grid-cols-3 gap-3 py-1.5"><dt class="text-13 text-ink-3">'.e($label).'</dt><dd class="col-span-2 whitespace-pre-line text-sm text-ink">'.e($value).'</dd></div>' : '';
        $size = $resume->size ? ($resume->size >= 1048576 ? number_format($resume->size / 1048576, 1).' MB' : max(1, round($resume->size / 1024)).' KB') : null;
    @endphp

    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <a href="{{ route('recruitment.index') }}" class="text-13 text-ink-3 hover:text-ink hover:underline">← {{ __('All resumes') }}</a>
            <h2 class="mt-1 text-2xl font-bold text-ink">{{ $resume->name ?: __('(no name read)') }}</h2>
            <p class="mt-0.5 text-sm text-ink-2">
                {{ collect([$resume->designation, $resume->current_company])->filter()->implode(' · ') ?: __('No job read from the resume') }}
                @if ($yearsText)<span class="text-ink-3">· {{ __(':years of experience', ['years' => $yearsText]) }}</span>@endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            @if ($resume->hasFile())
            <a href="{{ route('recruitment.file', $resume) }}" @if ($resume->opensInBrowser()) target="_blank" rel="noopener" @endif class="{{ $button }}">
                <x-icon name="document" class="size-4" />{{ $resume->opensInBrowser() ? __('View the file') : __('Download the file') }}
            </a>
            @elseif ($resume->resume_link)
            <a href="{{ $resume->resume_link }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}"><x-icon name="document" class="size-4" />{{ __('Open the resume link') }}</a>
            @endif
            @if ($resume->opensInBrowser())
                <a href="{{ route('recruitment.file', [$resume, 'download' => 1]) }}" class="{{ $button }}"><x-icon name="download" class="size-4" />{{ __('Download') }}</a>
            @endif
            @if ($canEdit)
                <a href="{{ route('recruitment.edit', $resume) }}" class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="pencil" class="size-4" />{{ __('Edit details') }}</a>
                @if ($resume->hasFile())
                <form method="POST" action="{{ route('recruitment.reread', $resume) }}" data-confirm="{{ __('Read the file again? The details read from it are replaced (your corrections too); the notes stay.') }}">
                    @csrf
                    <button class="{{ $button }}"><x-icon name="undo" class="size-4" />{{ __('Read again') }}</button>
                </form>
                @endif
            @endif
            @can('delete-records')
                <form method="POST" action="{{ route('recruitment.destroy', $resume) }}" data-confirm="{{ __('Delete the resume of :name? It can be restored for 30 days from Settings › Recently deleted.', ['name' => $resume->name ?: $resume->original_name]) }}">
                    @csrf
                    @method('DELETE')
                    <button class="inline-flex items-center gap-2 rounded-md border border-danger/30 bg-surface px-3 py-2 text-sm font-medium text-danger shadow-hairline hover:bg-danger-soft"><x-icon name="trash" class="size-4" />{{ __('Delete') }}</button>
                </form>
            @endcan
        </div>
    </div>

    @if ($resume->read_note)
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ $resume->read_note }}</div>
    @endif
    @if ($same->isNotEmpty())
        <div class="mb-4 rounded-lg border border-line bg-sunken px-4 py-3 text-sm text-ink-2" role="note">
            {{ __('Same phone or email as:') }}
            @foreach ($same as $other)
                <a href="{{ route('recruitment.show', $other) }}" class="font-medium text-primary hover:underline">{{ $other->name ?: __('(no name)') }}</a><span class="text-ink-3"> ({{ __('added :date', ['date' => $other->created_at->format('d M Y')]) }})</span>@if (! $loop->last), @endif
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-ui.card :title="__('Contact')">
                <dl class="divide-y divide-line">
                    {!! $row(__('Phone'), $resume->phone) !!}
                    {!! $row(__('Other phone'), $resume->alternate_phone) !!}
                    {!! $row(__('Email'), $resume->email) !!}
                    {!! $row(__('Address'), $resume->address) !!}
                    {!! $row(__('City / district'), $resume->city) !!}
                    {!! $row(__('State'), $resume->state) !!}
                    {!! $row(__('PIN code'), $resume->pincode) !!}
                </dl>
                @if (! $resume->phone && ! $resume->email && ! $resume->address)<p class="text-sm text-ink-3">{{ __('No contact details were read.') }}</p>@endif
            </x-ui.card>

            <x-ui.card :title="__('Experience')" :description="$yearsText ? __('In all: :years', ['years' => $yearsText]) : null" :padded="false">
                @if ($resume->experience)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-line text-sm">
                            <thead class="bg-sunken text-left text-13 font-semibold text-ink-2">
                                <tr><th class="px-5 py-2.5">{{ __('Period') }}</th><th class="px-5 py-2.5">{{ __('Company') }}</th><th class="px-5 py-2.5">{{ __('Designation') }}</th></tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($resume->experience as $job)
                                    <tr class="align-top">
                                        <td class="whitespace-nowrap px-5 py-2.5 text-ink-2">{{ $job['period'] ?? '' }}@if (($job['to'] ?? null) === 'present')<span class="ms-1 rounded bg-success-soft px-1.5 py-0.5 text-xs font-medium text-success">{{ __('now') }}</span>@endif</td>
                                        <td class="px-5 py-2.5 text-ink">{{ $job['company'] ?? '' }}
                                            @if (filled($job['details'] ?? null))
                                                <details class="mt-1 text-13 text-ink-2"><summary class="cursor-pointer text-ink-3 hover:text-ink">{{ __('Work done') }}</summary><p class="mt-1 whitespace-pre-line">{{ $job['details'] }}</p></details>
                                            @endif
                                        </td>
                                        <td class="px-5 py-2.5 text-ink">{{ $job['designation'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="px-5 py-4 text-sm text-ink-3">{{ __('No experience was read (a fresher, or written in a way that was not understood).') }}</p>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('Education')" :description="$resume->qualification ? __('Highest: :qualification', ['qualification' => $resume->qualification.($resume->levelLabel() ? ' ('.__($resume->levelLabel()).')' : '')]) : null" :padded="false">
                @if ($resume->education)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-line text-sm">
                            <thead class="bg-sunken text-left text-13 font-semibold text-ink-2">
                                <tr><th class="px-5 py-2.5">{{ __('Course') }}</th><th class="px-5 py-2.5">{{ __('School / institute') }}</th><th class="px-5 py-2.5">{{ __('Board / university') }}</th><th class="px-5 py-2.5">{{ __('Result') }}</th><th class="px-5 py-2.5">{{ __('Year') }}</th></tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($resume->education as $course)
                                    <tr class="align-top">
                                        <td class="px-5 py-2.5 font-medium text-ink">{{ $course['course'] ?? '' }}</td>
                                        <td class="px-5 py-2.5 text-ink-2">{{ $course['institute'] ?? '' }}</td>
                                        <td class="px-5 py-2.5 text-ink-2">{{ $course['board'] ?? '' }}</td>
                                        <td class="whitespace-nowrap px-5 py-2.5 text-ink-2">{{ $course['score'] ?? '' }}</td>
                                        <td class="whitespace-nowrap px-5 py-2.5 text-ink-2">{{ $course['year'] ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="px-5 py-4 text-sm text-ink-3">{{ $resume->qualification ? __('Qualification: :q', ['q' => $resume->qualification]) : __('No education was read.') }}</p>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('Skills')">
                @if ($skills = $resume->skillList())
                    <ul class="flex flex-wrap gap-1.5">
                        @foreach ($skills as $skill)<li class="rounded-md bg-sunken px-2 py-1 text-13 text-ink ring-1 ring-line">{{ $skill }}</li>@endforeach
                    </ul>
                @else
                    <p class="text-sm text-ink-3">{{ __('No skills were listed.') }}</p>
                @endif
            </x-ui.card>

            @if ($resume->objective || $resume->applied_for)
                <x-ui.card :title="__('Objective')">
                    @if ($resume->applied_for)<p class="mb-2 text-sm text-ink"><span class="text-ink-3">{{ __('Applied for:') }}</span> {{ $resume->applied_for }}</p>@endif
                    @if ($resume->objective)<p class="whitespace-pre-line text-sm text-ink-2">{{ $resume->objective }}</p>@endif
                </x-ui.card>
            @endif

            @foreach ($resume->sections ?? [] as $heading => $content)
                <x-ui.card :title="__($heading)"><p class="whitespace-pre-line text-sm text-ink-2">{{ $content }}</p></x-ui.card>
            @endforeach
        </div>

        <div class="space-y-4">
            <x-ui.card :title="__('Personal details')">
                <dl class="divide-y divide-line">
                    {!! $row(__('Date of birth'), $resume->date_of_birth ? $resume->date_of_birth->format('d M Y').' ('.__(':age years', ['age' => $resume->age()]).')' : null) !!}
                    {!! $row(__('Gender'), $genders[$resume->gender] ?? $resume->gender) !!}
                    {!! $row(__('Marital status'), $marital[$resume->marital_status] ?? $resume->marital_status) !!}
                    {!! $row(__('Languages'), $resume->languages) !!}
                    {!! $row(__('Hobbies'), $resume->hobbies) !!}
                    @foreach ($resume->details ?? [] as $label => $value)
                        {!! $row(__($label), $value) !!}
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card :title="__('Notes')">
                @if ($resume->notes)
                    <p class="whitespace-pre-line text-sm text-ink">{{ $resume->notes }}</p>
                @else
                    <p class="text-sm text-ink-3">{{ __('No notes yet.') }} @if ($canEdit)<a href="{{ route('recruitment.edit', $resume) }}#notes" class="text-primary hover:underline">{{ __('Add a note') }}</a>@endif</p>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('Job and pay')">
                <dl class="divide-y divide-line">
                    {!! $row(__('Current CTC'), $resume->current_ctc !== null ? __(':amount lakhs', ['amount' => rtrim(rtrim(number_format($resume->current_ctc, 2), '0'), '.')]) : null) !!}
                    {!! $row(__('Expected CTC'), $resume->expected_ctc !== null ? __(':amount lakhs', ['amount' => rtrim(rtrim(number_format($resume->expected_ctc, 2), '0'), '.')]) : null) !!}
                    {!! $row(__('Notice period'), $resume->notice_period) !!}
                    {!! $row(__('Current location'), $resume->city) !!}
                </dl>
            </x-ui.card>

            <x-ui.card :title="__('The file')">
                <dl class="divide-y divide-line">
                    {!! $row(__('File'), $resume->hasFile() ? $resume->original_name : ($resume->resume_link ?: __('No resume file (added from the candidates sheet)'))) !!}
                    {!! $row(__('Type'), $resume->hasFile() ? strtoupper($resume->file_type).($size ? ' · '.$size : '') : null) !!}
                    {!! $row(__('Reading'), __(Resume::STATUSES[$resume->read_status] ?? $resume->read_status)) !!}
                    {!! $row(__('Added'), $resume->created_at->format('d M Y, h:i A').($resume->uploader ? ' · '.$resume->uploader->name : '')) !!}
                    @if ($resume->updated_at->gt($resume->created_at->addMinute()))
                        {!! $row(__('Last changed'), $resume->updated_at->format('d M Y, h:i A')) !!}
                    @endif
                </dl>
            </x-ui.card>
        </div>
    </div>

    @if ($resume->opensInBrowser())
        <details class="card mt-4 print:hidden" x-data="{ open: false }" x-on:toggle="open = $el.open">
            <summary class="cursor-pointer px-5 py-3.5 text-sm font-semibold text-ink">{{ __('Show the file here') }}</summary>
            <template x-if="open">
                <div class="border-t border-line p-3">
                    @if ($resume->file_type === 'pdf')
                        <iframe src="{{ route('recruitment.file', $resume) }}" title="{{ __('Resume file') }}" class="h-[80vh] w-full rounded border border-line"></iframe>
                    @else
                        <img src="{{ route('recruitment.file', $resume) }}" alt="{{ __('Resume of :name', ['name' => $resume->name ?: $resume->original_name]) }}" class="mx-auto max-h-[80vh] rounded border border-line">
                    @endif
                </div>
            </template>
        </details>
    @endif

    @if (filled($resume->text))
        <details class="card mt-4">
            <summary class="cursor-pointer px-5 py-3.5 text-sm font-semibold text-ink">{{ __('Text read from the file') }}</summary>
            <pre class="max-h-[60vh] overflow-auto whitespace-pre-wrap border-t border-line px-5 py-4 font-sans text-13 text-ink-2">{{ str_replace("\t", '   ', $resume->text) }}</pre>
        </details>
    @endif
</x-app-layout>
