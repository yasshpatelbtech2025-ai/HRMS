{{-- Interview › Interview: the interview call letter, every detail typed in, opened as A4 to print. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Interview') }}</x-slot>

    <x-section-tabs section="interview" />

    @php $input = 'mt-1.5 block w-full rounded-md border-line-strong bg-surface text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20'; @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Interview call letter') }}</h2>
        <p class="text-sm text-gray-500">{{ __('For a candidate called for an interview. Type in the details, then open the letter to print it, on the letterhead or plain.') }}</p>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('interview.letter') }}" target="_blank" class="rounded-lg bg-white p-5 shadow-sm ring-1 ring-gray-200">
        @csrf
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            @foreach ($fields as $key => [$label, $type, $default])
                <div @class(['sm:col-span-2' => $type === 'textarea'])>
                    <label for="iv-{{ $key }}" class="block text-13 font-medium text-ink-2">{{ __($label) }}@if ($key !== 'contact') <span class="text-danger">*</span>@endif</label>
                    @if ($type === 'select')
                        <select id="iv-{{ $key }}" name="{{ $key }}" class="{{ $input }}">
                            @foreach ($titles as $title)<option @selected(old($key, $default) === $title)>{{ $title }}</option>@endforeach
                        </select>
                    @elseif ($type === 'textarea')
                        <textarea id="iv-{{ $key }}" name="{{ $key }}" rows="2" maxlength="500" @required($key !== 'contact') class="{{ $input }}">{{ old($key, $default) }}</textarea>
                    @else
                        <input id="iv-{{ $key }}" type="{{ $type }}" name="{{ $key }}" value="{{ old($key, $default) }}" @required($key !== 'contact') class="{{ $input }}"
                               @if ($key === 'applied_with') placeholder="UPL -12, Dahej" @endif>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="mt-5 flex flex-wrap items-center justify-end gap-3 border-t border-line pt-4">
            <label class="inline-flex items-center gap-2 text-sm text-ink-2"><input type="radio" name="paper" value="letterhead" checked class="text-primary"> {{ __('On the letterhead') }}</label>
            <label class="inline-flex items-center gap-2 text-sm text-ink-2"><input type="radio" name="paper" value="plain" class="text-primary"> {{ __('Plain paper') }}</label>
            <button class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"><x-icon name="document" class="size-4" />{{ __('Open letter') }}</button>
        </div>
    </form>
</x-app-layout>
