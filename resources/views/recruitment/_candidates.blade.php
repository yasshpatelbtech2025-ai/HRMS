{{-- Upload candidates: the Candidates Data Upload Excel (one candidate a row), with the resume files it names (App\Support\Resumes\CandidateSheet). --}}
<x-modal name="upload-candidates" :show="$errors->has('sheet') || $errors->has('files.*')" max-width="2xl">
    <form method="POST" action="{{ route('recruitment.candidates') }}" enctype="multipart/form-data">
        @csrf
        <div class="border-b border-line px-6 py-4">
            <h2 class="text-lg font-semibold text-ink">{{ __('Upload candidates (Excel)') }}</h2>
            <p class="mt-0.5 text-13 text-ink-3">{{ __('Fill in the Candidates Data Upload template, one candidate a row, and upload it here. Only this template is taken.') }}</p>
        </div>

        <div class="space-y-5 px-6 py-5">
            <a href="{{ route('recruitment.candidates.template') }}" class="inline-flex items-center gap-2 text-sm font-medium text-primary hover:underline">
                <x-icon name="download" class="size-4" />{{ __('Download the template') }}
            </a>
            <p class="text-13 text-ink-3">{{ implode(' · ', \App\Support\Resumes\CandidateSheet::COLUMNS) }}</p>

            <div>
                <label for="candidates-sheet" class="block text-sm font-medium text-ink">{{ __('The filled-in template') }} <span class="text-danger">*</span></label>
                <input id="candidates-sheet" type="file" name="sheet" required accept=".xlsx"
                       class="mt-1.5 block w-full text-sm text-ink file:me-3 file:rounded-md file:border-0 file:bg-sunken file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink hover:file:bg-line">
                <x-input-error class="mt-1" :messages="$errors->get('sheet')" />
            </div>

            <div>
                <label for="candidates-files" class="block text-sm font-medium text-ink">{{ __('Their resumes (optional)') }}</label>
                <input id="candidates-files" type="file" name="files[]" multiple accept="{{ \App\Support\Resumes\ResumeImport::ACCEPT }}"
                       class="mt-1.5 block w-full text-sm text-ink file:me-3 file:rounded-md file:border-0 file:bg-sunken file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink hover:file:bg-line">
                <p class="mt-1 text-13 text-ink-3">{{ __('Each goes with the row whose Resume column has its file name (e.g. ramesh-patel.pdf). A web address in that column is kept as the resume\'s link.') }}</p>
                <x-input-error class="mt-1" :messages="$errors->get('files.*')" />
            </div>
        </div>

        <div class="flex justify-end gap-3 border-t border-line bg-sunken/60 px-6 py-4">
            <button type="button" x-on:click="$dispatch('close')" class="rounded-md px-3 py-2 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Close') }}</button>
            <button class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="upload" class="size-4" />{{ __('Upload') }}</button>
        </div>
    </form>
</x-modal>
