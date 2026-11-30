{{-- Correcting what was read from a resume, and the HR notes. --}}
@php
    use App\Support\Resumes\ResumeParser;
@endphp
<x-app-layout>
    <x-slot name="header">{{ __('Resume') }}</x-slot>

    <x-section-tabs section="recruitment" />

    @php
        $input = 'block w-full rounded-md border-line-strong bg-surface text-sm shadow-hairline focus:border-primary focus:ring-2 focus:ring-primary/20';
        $label = 'mb-1 block text-13 font-medium text-ink-2';
        $value = fn (string $field) => old($field, $resume->{$field});
        $education = old('education', $resume->education ?? []);
        $experience = old('experience', $resume->experience ?? []);
        $details = old('details', collect($resume->details ?? [])->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values()->all());
        $field = function (string $name, string $text, string $type = 'text', array $extra = []) use ($input, $label, $value) {
            $attributes = collect($extra)->map(fn ($v, $k) => e($k).'="'.e($v).'"')->implode(' ');
            $current = $value($name);
            $current = $current instanceof \Carbon\CarbonInterface ? $current->toDateString() : $current;

            return '<label class="block"><span class="'.$label.'">'.e($text).'</span><input type="'.$type.'" name="'.$name.'" value="'.e((string) $current).'" class="'.$input.'" '.$attributes.'></label>';
        };
    @endphp

    <div class="mb-5">
        <a href="{{ route('recruitment.show', $resume) }}" class="text-13 text-ink-3 hover:text-ink hover:underline">← {{ __('Back to the resume') }}</a>
        <h2 class="mt-1 text-2xl font-bold text-ink">{{ __('Edit: :name', ['name' => $resume->name ?: $resume->original_name]) }}</h2>
        <p class="mt-0.5 text-sm text-ink-3">{{ $resume->hasFile() ? __('Correct anything read wrongly from :file. Empty rows are left out.', ['file' => $resume->original_name]) : __('Change any detail. Empty rows are left out.') }}</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger" role="alert">
            <ul class="list-disc space-y-0.5 ps-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('recruitment.update', $resume) }}" class="space-y-4"
          x-data="{ education: @js(array_values($education)), experience: @js(array_values($experience)), details: @js(array_values($details)) }">
        @csrf
        @method('PUT')
        {{-- The rows below are all sent: rows taken away are removed. --}}
        <input type="hidden" name="rows" value="1">

        <x-ui.card :title="__('Contact')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {!! $field('name', __('Name'), 'text', ['maxlength' => 150]) !!}
                {!! $field('phone', __('Phone'), 'text', ['maxlength' => 20, 'inputmode' => 'tel']) !!}
                {!! $field('alternate_phone', __('Other phone'), 'text', ['maxlength' => 20, 'inputmode' => 'tel']) !!}
                {!! $field('email', __('Email'), 'email', ['maxlength' => 150]) !!}
                {!! $field('city', __('City / district'), 'text', ['maxlength' => 100]) !!}
                {!! $field('state', __('State'), 'text', ['maxlength' => 100]) !!}
                {!! $field('pincode', __('PIN code'), 'text', ['maxlength' => 6, 'inputmode' => 'numeric', 'pattern' => '[1-9][0-9]{5}']) !!}
                <label class="block sm:col-span-2"><span class="{{ $label }}">{{ __('Address') }}</span>
                    <textarea name="address" rows="2" maxlength="1000" class="{{ $input }}">{{ $value('address') }}</textarea></label>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Personal details')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {!! $field('date_of_birth', __('Date of birth'), 'date') !!}
                <label class="block"><span class="{{ $label }}">{{ __('Gender') }}</span>
                    <select name="gender" class="{{ $input }}">
                        <option value="">{{ __('Not known') }}</option>
                        @foreach (['male' => __('Male'), 'female' => __('Female'), 'transgender' => __('Transgender')] as $key => $text)
                            <option value="{{ $key }}" @selected($value('gender') === $key)>{{ $text }}</option>
                        @endforeach
                    </select></label>
                <label class="block"><span class="{{ $label }}">{{ __('Marital status') }}</span>
                    <select name="marital_status" class="{{ $input }}">
                        <option value="">{{ __('Not known') }}</option>
                        @foreach (config('employee.marital_statuses') as $key => $text)
                            <option value="{{ $key }}" @selected($value('marital_status') === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select></label>
                {!! $field('languages', __('Languages'), 'text', ['maxlength' => 250, 'placeholder' => __('e.g. Gujarati, Hindi, English')]) !!}
                <label class="block sm:col-span-2"><span class="{{ $label }}">{{ __('Hobbies') }}</span>
                    <input type="text" name="hobbies" value="{{ $value('hobbies') }}" maxlength="300" class="{{ $input }}"></label>
            </div>
            <div class="mt-5">
                <p class="{{ $label }}">{{ __('Other details') }} <span class="font-normal text-ink-3">{{ __('(father\'s name, nationality, passport…)') }}</span></p>
                <div class="space-y-2">
                    <template x-for="(row, i) in details" :key="i">
                        <div class="grid grid-cols-[1fr_2fr_auto] gap-2">
                            <input type="text" :name="`details[${i}][label]`" x-model="row.label" maxlength="60" class="{{ $input }}" placeholder="{{ __('Detail') }}" aria-label="{{ __('Detail') }}">
                            <input type="text" :name="`details[${i}][value]`" x-model="row.value" maxlength="300" class="{{ $input }}" placeholder="{{ __('Value') }}" aria-label="{{ __('Value') }}">
                            <button type="button" x-on:click="details.splice(i, 1)" class="rounded-md px-2 text-ink-3 hover:bg-sunken hover:text-danger" title="{{ __('Remove') }}"><x-icon name="x" class="size-4" /><span class="sr-only">{{ __('Remove') }}</span></button>
                        </div>
                    </template>
                    <button type="button" x-on:click="details.push({ label: '', value: '' })" class="text-13 font-medium text-primary hover:underline">+ {{ __('Add a detail') }}</button>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Job')">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {!! $field('applied_for', __('Applied for'), 'text', ['maxlength' => 200]) !!}
                {!! $field('designation', __('Designation'), 'text', ['maxlength' => 100]) !!}
                {!! $field('current_company', __('Current / last company'), 'text', ['maxlength' => 150]) !!}
                {!! $field('experience_years', __('Experience (years)'), 'number', ['min' => 0, 'max' => 60, 'step' => '0.1']) !!}
                {!! $field('current_ctc', __('Current CTC (in lakhs)'), 'number', ['min' => 0, 'max' => 999, 'step' => '0.01']) !!}
                {!! $field('expected_ctc', __('Expected CTC (in lakhs)'), 'number', ['min' => 0, 'max' => 999, 'step' => '0.01']) !!}
                {!! $field('notice_period', __('Notice period'), 'text', ['maxlength' => 60]) !!}
                {!! $field('resume_link', __('Resume link'), 'url', ['maxlength' => 500]) !!}
            </div>
            <div class="mt-5 space-y-3">
                <p class="{{ $label }}">{{ __('Jobs') }}</p>
                <template x-for="(job, i) in experience" :key="i">
                    <div class="rounded-lg border border-line p-3">
                        <div class="grid gap-2 sm:grid-cols-[1fr_2fr_1.5fr_auto]">
                            <input type="text" :name="`experience[${i}][period]`" x-model="job.period" maxlength="100" class="{{ $input }}" placeholder="{{ __('Period, e.g. Jun 2019 - Present') }}" aria-label="{{ __('Period') }}">
                            <input type="text" :name="`experience[${i}][company]`" x-model="job.company" maxlength="200" class="{{ $input }}" placeholder="{{ __('Company') }}" aria-label="{{ __('Company') }}">
                            <input type="text" :name="`experience[${i}][designation]`" x-model="job.designation" maxlength="150" class="{{ $input }}" placeholder="{{ __('Designation') }}" aria-label="{{ __('Designation') }}">
                            <button type="button" x-on:click="experience.splice(i, 1)" class="rounded-md px-2 text-ink-3 hover:bg-sunken hover:text-danger" title="{{ __('Remove') }}"><x-icon name="x" class="size-4" /><span class="sr-only">{{ __('Remove') }}</span></button>
                        </div>
                        <textarea :name="`experience[${i}][details]`" x-model="job.details" rows="2" maxlength="2000" class="mt-2 {{ $input }}" placeholder="{{ __('Work done') }}" aria-label="{{ __('Work done') }}"></textarea>
                    </div>
                </template>
                <button type="button" x-on:click="experience.push({ period: '', company: '', designation: '', details: '' })" class="text-13 font-medium text-primary hover:underline">+ {{ __('Add a job') }}</button>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Education')">
            <div class="grid gap-4 sm:grid-cols-2">
                {!! $field('qualification', __('Highest qualification'), 'text', ['maxlength' => 150]) !!}
                <label class="block"><span class="{{ $label }}">{{ __('Its level') }}</span>
                    <select name="qualification_level" class="{{ $input }}">
                        <option value="">{{ __('From the qualification') }}</option>
                        @foreach (ResumeParser::LEVELS as $key => [$text])
                            <option value="{{ $key }}" @selected($value('qualification_level') === $key)>{{ __($text) }}</option>
                        @endforeach
                    </select></label>
            </div>
            <div class="mt-5 space-y-2">
                <p class="{{ $label }}">{{ __('Courses') }}</p>
                <template x-for="(row, i) in education" :key="i">
                    <div class="grid gap-2 sm:grid-cols-[1.4fr_1.6fr_1.4fr_1fr_0.8fr_auto]">
                        <input type="text" :name="`education[${i}][course]`" x-model="row.course" maxlength="150" class="{{ $input }}" placeholder="{{ __('Course') }}" aria-label="{{ __('Course') }}">
                        <input type="text" :name="`education[${i}][institute]`" x-model="row.institute" maxlength="200" class="{{ $input }}" placeholder="{{ __('School / institute') }}" aria-label="{{ __('School / institute') }}">
                        <input type="text" :name="`education[${i}][board]`" x-model="row.board" maxlength="200" class="{{ $input }}" placeholder="{{ __('Board / university') }}" aria-label="{{ __('Board / university') }}">
                        <input type="text" :name="`education[${i}][score]`" x-model="row.score" maxlength="60" class="{{ $input }}" placeholder="{{ __('Result') }}" aria-label="{{ __('Result') }}">
                        <input type="text" :name="`education[${i}][year]`" x-model="row.year" maxlength="20" class="{{ $input }}" placeholder="{{ __('Year') }}" aria-label="{{ __('Year') }}">
                        <button type="button" x-on:click="education.splice(i, 1)" class="rounded-md px-2 text-ink-3 hover:bg-sunken hover:text-danger" title="{{ __('Remove') }}"><x-icon name="x" class="size-4" /><span class="sr-only">{{ __('Remove') }}</span></button>
                    </div>
                </template>
                <button type="button" x-on:click="education.push({ course: '', institute: '', board: '', score: '', year: '' })" class="text-13 font-medium text-primary hover:underline">+ {{ __('Add a course') }}</button>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Skills, objective and notes')">
            <div class="grid gap-4 lg:grid-cols-2">
                <label class="block"><span class="{{ $label }}">{{ __('Skills (one per line)') }}</span>
                    <textarea name="skills" rows="6" maxlength="5000" class="{{ $input }}">{{ $value('skills') }}</textarea></label>
                <label class="block"><span class="{{ $label }}">{{ __('Objective') }}</span>
                    <textarea name="objective" rows="6" maxlength="2000" class="{{ $input }}">{{ $value('objective') }}</textarea></label>
                <label class="block lg:col-span-2" id="notes"><span class="{{ $label }}">{{ __('Notes (yours: interview, salary asked, when they can join…)') }}</span>
                    <textarea name="notes" rows="4" maxlength="3000" class="{{ $input }}">{{ $value('notes') }}</textarea></label>
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <a href="{{ route('recruitment.show', $resume) }}" class="rounded-md px-4 py-2 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Cancel') }}</a>
            <button class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">{{ __('Save') }}</button>
        </div>
    </form>
</x-app-layout>
