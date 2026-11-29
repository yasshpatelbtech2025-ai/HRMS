{{-- Upload resumes: any number, picked or dropped, sent one at a time (resources/js/resume-upload.js). Without
     JavaScript the form still sends up to 20 at once. --}}
<x-modal name="upload-resumes" :show="$errors->has('files') || $errors->has('files.*') || $errors->has('file')" max-width="2xl">
    <div x-data="resumeUpload({ url: @js(route('recruitment.store')), token: @js(csrf_token()) })">
        <form method="POST" action="{{ route('recruitment.store') }}" enctype="multipart/form-data" x-on:submit.prevent="start()">
            @csrf
            <div class="border-b border-line px-6 py-4">
                <h2 class="text-lg font-semibold text-ink">{{ __('Upload resumes') }}</h2>
                <p class="mt-0.5 text-13 text-ink-3">{{ __('One or many at once: PDF, Word (.doc, .docx) or photos (.jpg, .png), up to 10 MB each. Each is read into its details, which you can check and correct on its page.') }}</p>
            </div>

            <div class="max-h-[60vh] space-y-4 overflow-y-auto px-6 py-5">
                <label x-data="{ over: false }" x-on:dragover.prevent="over = true" x-on:dragleave.prevent="over = false"
                       x-on:drop.prevent="over = false; add($event.dataTransfer.files)"
                       :class="over ? 'border-primary bg-primary-soft' : 'border-line-strong hover:bg-sunken'"
                       class="flex cursor-pointer flex-col items-center gap-1.5 rounded-lg border-2 border-dashed px-6 py-8 text-center transition">
                    <x-icon name="upload" class="size-8 text-ink-3" />
                    <span class="text-sm font-medium text-ink">{{ __('Drop resumes here, or click to choose them') }}</span>
                    <span class="text-13 text-ink-3">{{ __('Select many at once: Ctrl + A in the folder picks them all.') }}</span>
                    <input type="file" name="files[]" multiple accept="{{ \App\Support\Resumes\ResumeImport::ACCEPT }}" class="sr-only"
                           x-on:change="add($event.target.files); $event.target.value = ''">
                </label>
                <x-input-error :messages="array_merge($errors->get('files'), $errors->get('files.*'), $errors->get('file'))" />

                <ul x-show="items.length" class="divide-y divide-line rounded-lg border border-line text-sm" style="display: none;" aria-live="polite">
                    <template x-for="(item, index) in items" :key="index">
                        <li class="flex items-center gap-3 px-3 py-2">
                            <span class="flex size-6 shrink-0 items-center justify-center rounded-full text-xs font-bold"
                                  :class="{
                                      'bg-sunken text-ink-3': item.state === 'waiting',
                                      'animate-pulse bg-primary-soft text-primary': item.state === 'sending',
                                      'bg-success-soft text-success': item.state === 'added' && ! item.check,
                                      'bg-warn-soft text-warn': (item.state === 'added' && item.check) || item.state === 'duplicate',
                                      'bg-danger-soft text-danger': item.state === 'refused',
                                  }"
                                  x-text="{ waiting: '…', sending: '↑', added: '✓', duplicate: '=', refused: '✕' }[item.state]" aria-hidden="true"></span>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-ink" x-text="item.name"></p>
                                <p class="truncate text-13" :class="item.state === 'refused' ? 'text-danger' : 'text-ink-3'"
                                   x-text="item.message || { waiting: @js(__('Waiting')), sending: @js(__('Reading…')), added: @js(__('Added')), duplicate: @js(__('Already added')), refused: @js(__('Not added')) }[item.state]"></p>
                            </div>
                            <a x-show="item.url" :href="item.url" target="_blank" class="shrink-0 text-13 font-medium text-primary hover:underline">{{ __('Open') }}</a>
                            <button type="button" x-show="item.state === 'waiting' && ! running" x-on:click="remove(index)" class="shrink-0 rounded p-1 text-ink-3 hover:bg-sunken hover:text-ink">
                                <x-icon name="x" class="size-4" /><span class="sr-only">{{ __('Remove') }}</span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>

            <div class="flex flex-wrap items-center gap-3 border-t border-line bg-sunken/60 px-6 py-4">
                <p class="me-auto text-13 text-ink-2" x-show="items.length" style="display: none;">
                    <span x-show="running">{{ __('Keep this page open until all are sent.') }}</span>
                    <span x-show="! running" x-text="`${counts.added} ` + @js(__('added')) + `, ${counts.duplicate} ` + @js(__('already there')) + `, ${counts.refused} ` + @js(__('not added')) + (waiting ? `, ${waiting} ` + @js(__('to send')) : '')"></span>
                </p>
                <button type="button" x-show="! done" x-on:click="$dispatch('close')" class="rounded-md px-3 py-2 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Close') }}</button>
                <button type="submit" x-show="! done" :disabled="running || ! waiting"
                        class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700 disabled:opacity-50">
                    <x-icon name="upload" class="size-4" />
                    <span x-text="running ? @js(__('Uploading…')) : (waiting > 1 ? @js(__('Upload')) + ` ${waiting} ` + @js(__('resumes')) : @js(__('Upload')))">{{ __('Upload') }}</span>
                </button>
                <button type="button" x-show="done" style="display: none;" x-on:click="window.location.href = @js(route('recruitment.index'))"
                        class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700">{{ __('Done: show the list') }}</button>
            </div>
        </form>
    </div>
</x-modal>
