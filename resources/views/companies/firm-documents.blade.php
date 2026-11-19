{{-- Firm › Firm documents: the firm's certificates and registrations, each opened, downloaded, replaced or deleted. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Firm') }}</x-slot>

    <x-section-tabs section="firm" />

    @php
        $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $btn = 'inline-flex items-center rounded-md border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50';
        $size = fn (?int $bytes) => $bytes === null ? '' : ($bytes >= 1048576 ? number_format($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB');
        $canWrite = \App\Support\CompanyAccess::canWrite('firm.documents.store');
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Firm documents') }}</h2>
        <p class="text-sm text-gray-500">{{ __('The firm\'s certificates and registrations: incorporation, PAN, GST, PF, ESIC, PT, shop & establishment, Udyam and the like. Click a document to open it; files are kept private.') }}</p>
    </div>

    <datalist id="firm-document-titles">
        @foreach ($titles as $title)
            <option value="{{ $title }}"></option>
        @endforeach
    </datalist>

    @if ($canWrite)
        <section class="mb-6 rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200" x-data="{ open: {{ $errors->any() && ! old('_document') ? 'true' : 'false' }} }">
            <div class="flex items-center justify-between gap-3">
                <h3 class="font-semibold text-gray-900">{{ __('Add a document') }}</h3>
                <button type="button" x-show="! open" x-on:click="open = true" class="inline-flex items-center rounded-md bg-brand-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-brand-700">{{ __('+ Add document') }}</button>
            </div>
            <form x-show="open" style="display: none;" method="POST" action="{{ route('firm.documents.store') }}" enctype="multipart/form-data" class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <label class="block text-sm font-medium text-gray-700">{{ __('Document') }} <span class="text-danger">*</span>
                    <input type="text" name="title" list="firm-document-titles" value="{{ old('_document') ? '' : old('title') }}" required maxlength="150" placeholder="{{ __('e.g. GST Certificate') }}" class="{{ $input }}">
                    @if (! old('_document'))<x-input-error class="mt-1" :messages="$errors->get('title')" />@endif
                </label>
                <label class="block text-sm font-medium text-gray-700">{{ __('Number') }}
                    <input type="text" name="document_no" value="{{ old('_document') ? '' : old('document_no') }}" maxlength="100" placeholder="{{ __('Registration / certificate no.') }}" class="{{ $input }}">
                </label>
                <label class="block text-sm font-medium text-gray-700">{{ __('Valid until') }}
                    <input type="date" name="valid_until" value="{{ old('_document') ? '' : old('valid_until') }}" class="{{ $input }}">
                    <span class="mt-1 block text-xs font-normal text-gray-500">{{ __('Leave empty if it does not expire.') }}</span>
                </label>
                <label class="block text-sm font-medium text-gray-700">{{ __('File') }} <span class="text-danger">*</span>
                    <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required class="mt-1 block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
                    <span class="mt-1 block text-xs font-normal text-gray-500">{{ __('PDF or image, up to 10 MB.') }}</span>
                    @if (! old('_document'))<x-input-error class="mt-1" :messages="$errors->get('file')" />@endif
                </label>
                <div class="flex justify-end gap-2 sm:col-span-2 lg:col-span-4">
                    <button type="button" x-on:click="open = false" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Cancel') }}</button>
                    <x-primary-button>{{ __('Upload') }}</x-primary-button>
                </div>
            </form>
        </section>
    @endif

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-4 py-2.5 font-semibold">{{ __('Document') }}</th>
                        <th class="px-4 py-2.5 font-semibold">{{ __('Number') }}</th>
                        <th class="px-4 py-2.5 font-semibold">{{ __('Valid until') }}</th>
                        <th class="px-4 py-2.5 font-semibold">{{ __('Uploaded') }}</th>
                        <th class="px-4 py-2.5 text-right font-semibold">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($documents as $document)
                        <tr x-data="{ edit: {{ old('_document') === $document->uuid ? 'true' : 'false' }} }" class="align-top">
                            <td class="px-4 py-3">
                                <a href="{{ route('firm.documents.file', $document) }}" target="_blank" rel="noopener" class="font-medium text-brand-700 hover:underline">{{ $document->title }}</a>
                                <p class="text-xs text-gray-500">{{ $document->original_name }} · {{ $size($document->size) }}</p>
                            </td>
                            <td class="px-4 py-3 text-gray-700">{{ $document->document_no ?: '—' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($document->valid_until)
                                    <span class="text-gray-700">{{ $document->valid_until->format('d M Y') }}</span>
                                    @if ($document->expired())
                                        <span class="ms-1 rounded-full bg-danger-soft px-2 py-0.5 text-xs font-medium text-danger">{{ __('Expired') }}</span>
                                    @elseif ($document->expiringSoon())
                                        <span class="ms-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ __('Expires soon') }}</span>
                                    @endif
                                @else
                                    <span class="text-gray-400">{{ __('No expiry') }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $document->updated_at->format('d M Y') }}@if ($document->uploader)<span class="block text-xs text-gray-500">{{ $document->uploader->name }}</span>@endif</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <a href="{{ route('firm.documents.file', $document) }}" target="_blank" rel="noopener" class="{{ $btn }}">{{ __('View') }}</a>
                                    <a href="{{ route('firm.documents.file', [$document, 'download' => 1]) }}" class="{{ $btn }}">{{ __('Download') }}</a>
                                    @if ($canWrite)
                                        <button type="button" x-on:click="edit = ! edit" class="{{ $btn }}">{{ __('Edit') }}</button>
                                        <form method="POST" action="{{ route('firm.documents.destroy', $document) }}" data-confirm="{{ __('Delete :title?', ['title' => $document->title]) }}" data-confirm-danger>
                                            @csrf @method('DELETE')
                                            <button class="{{ $btn }} text-danger">{{ __('Delete') }}</button>
                                        </form>
                                    @endif
                                </div>
                                @if ($canWrite)
                                    <form x-show="edit" style="display: none;" method="POST" action="{{ route('firm.documents.update', $document) }}" enctype="multipart/form-data" class="mt-3 grid min-w-[18rem] gap-2 text-left">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="_document" value="{{ $document->uuid }}">
                                        @php $mine = old('_document') === $document->uuid; @endphp
                                        <label class="text-xs font-medium text-gray-700">{{ __('Document') }}
                                            <input type="text" name="title" list="firm-document-titles" value="{{ $mine ? old('title') : $document->title }}" required maxlength="150" class="{{ $input }}">
                                            @if ($mine)<x-input-error class="mt-1" :messages="$errors->get('title')" />@endif
                                        </label>
                                        <label class="text-xs font-medium text-gray-700">{{ __('Number') }}
                                            <input type="text" name="document_no" value="{{ $mine ? old('document_no') : $document->document_no }}" maxlength="100" class="{{ $input }}">
                                        </label>
                                        <label class="text-xs font-medium text-gray-700">{{ __('Valid until') }}
                                            <input type="date" name="valid_until" value="{{ $mine ? old('valid_until') : $document->valid_until?->format('Y-m-d') }}" class="{{ $input }}">
                                        </label>
                                        <label class="text-xs font-medium text-gray-700">{{ __('Replace the file (optional)') }}
                                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="mt-1 block w-full text-xs text-gray-700 file:me-2 file:rounded-md file:border-0 file:bg-gray-100 file:px-2 file:py-1.5 file:text-xs">
                                            @if ($mine)<x-input-error class="mt-1" :messages="$errors->get('file')" />@endif
                                        </label>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" x-on:click="edit = false" class="{{ $btn }}">{{ __('Cancel') }}</button>
                                            <x-primary-button>{{ __('Save') }}</x-primary-button>
                                        </div>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="5" icon="building">{{ __('No firm documents yet. Add the firm\'s certificates here.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-app-layout>
