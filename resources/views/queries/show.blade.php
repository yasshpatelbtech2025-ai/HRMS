{{-- One query: the conversation with Claude, its questions to answer, its understanding, and the director's decision. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Query') }}</x-slot>

    @php
        $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $when = fn ($t) => $t->timezone('Asia/Kolkata')->format('d M Y, H:i');
        $mine = $query->user_id === auth()->id() || $isDirector;
    @endphp

    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('queries.index') }}" class="text-sm text-gray-600 hover:text-gray-900">← {{ __('All queries') }}</a>
            <h2 class="mt-1 text-xl font-bold text-gray-900">{{ $query->location() }}</h2>
            <p class="text-sm text-gray-500">{{ __('Asked by :name on :when', ['name' => $query->user?->name, 'when' => $when($query->created_at)]) }}</p>
        </div>
        <span id="query-status" data-status="{{ $query->status }}" data-messages="{{ $query->messages->count() }}"
              class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-800">{{ __(\App\Models\Query::STATUSES[$query->status] ?? $query->status) }}</span>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>
    @endif

    {{-- The conversation. --}}
    <section class="mb-6 space-y-3">
        @foreach ($query->messages as $m)
            @if ($m->role === 'user')
                <div class="ml-auto max-w-3xl rounded-lg bg-brand-50 px-4 py-3 text-sm ring-1 ring-brand-100">
                    <p class="mb-1 text-xs font-semibold text-gray-600">{{ $m->user?->name ?? __('User') }} · {{ $when($m->created_at) }}</p>
                    @if (isset($m->body['answers']))
                        <dl class="space-y-1">
                            @foreach ($m->body['answers'] as $a)
                                <div><dt class="text-gray-600">{{ $a['question'] }}</dt><dd class="font-medium text-gray-900">→ {{ $a['answer'] }}</dd></div>
                            @endforeach
                        </dl>
                    @else
                        <p class="whitespace-pre-line text-gray-900">{{ $m->body['text'] ?? '' }}</p>
                    @endif
                </div>
            @elseif ($m->role === 'assistant')
                <div class="max-w-3xl rounded-lg bg-white px-4 py-3 text-sm shadow-sm ring-1 ring-gray-200">
                    <p class="mb-1 text-xs font-semibold text-gray-600">Claude · {{ $when($m->created_at) }}</p>
                    @if (($m->body['decision'] ?? '') === 'ask')
                        <p class="text-gray-900">{{ __('I need to check a few things:') }}</p>
                        <ol class="mt-1 list-decimal space-y-1 pl-5 text-gray-800">
                            @foreach ($m->body['questions'] ?? [] as $q)<li>{{ $q['question'] }}</li>@endforeach
                        </ol>
                    @else
                        <p class="font-medium text-gray-900">{{ __('Understood:') }}</p>
                        <p class="mt-1 whitespace-pre-line text-gray-800">{{ $m->body['summary'] ?? '' }}</p>
                        @if (filled($m->body['proposed_change'] ?? ''))
                            <p class="mt-2 font-medium text-gray-900">{{ __('Proposed change:') }}</p>
                            <p class="mt-1 whitespace-pre-line text-gray-800">{{ $m->body['proposed_change'] }}</p>
                        @endif
                        <p class="mt-2 text-xs text-gray-500">{{ __('Type:') }} {{ __(\App\Models\Query::CATEGORIES[$m->body['category'] ?? 'other'] ?? 'Other') }}</p>
                    @endif
                </div>
            @else
                <p class="text-center text-xs text-gray-500">{{ $m->body['text'] ?? '' }} · {{ $m->user?->name }} {{ $when($m->created_at) }}</p>
            @endif
        @endforeach

        @if ($query->status === 'thinking')
            <div class="flex max-w-3xl items-center gap-2 rounded-lg bg-white px-4 py-3 text-sm text-gray-600 shadow-sm ring-1 ring-gray-200">
                <svg class="h-4 w-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path d="M22 12a10 10 0 0 1-10 10" stroke="currentColor" stroke-width="3"/></svg>
                {{ __('Claude is reading your query… this page updates by itself.') }}
            </div>
        @endif
    </section>

    {{-- Claude's questions, to answer. --}}
    @if ($questions && $mine)
        <section class="mb-6 rounded-lg bg-white px-5 py-4 shadow-sm ring-1 ring-amber-200">
            <h3 class="mb-3 text-base font-semibold text-gray-900">{{ __('Answer these to help Claude understand') }}</h3>
            <form method="POST" action="{{ route('queries.answer', $query) }}" class="space-y-5">
                @csrf
                @foreach ($questions as $i => $q)
                    <fieldset x-data="{ choice: @js(old("answers.{$i}.choice", '')) }">
                        <legend class="text-sm font-medium text-gray-900">{{ $i + 1 }}. {{ $q['question'] }}</legend>
                        <div class="mt-2 space-y-1.5">
                            @foreach ($q['options'] as $option)
                                <label class="flex items-start gap-2 text-sm text-gray-800">
                                    <input type="radio" name="answers[{{ $i }}][choice]" value="{{ $option }}" x-model="choice" class="mt-0.5 text-brand-600 focus:ring-brand-500">{{ $option }}
                                </label>
                            @endforeach
                            <label class="flex items-start gap-2 text-sm text-gray-800">
                                <input type="radio" name="answers[{{ $i }}][choice]" value="__other" x-model="choice" class="mt-0.5 text-brand-600 focus:ring-brand-500">{{ __('Other (type your answer)') }}
                            </label>
                            <input type="text" name="answers[{{ $i }}][other]" value="{{ old("answers.{$i}.other") }}" x-show="choice === '__other'" maxlength="2000" class="{{ $input }}" placeholder="{{ __('Your answer') }}">
                        </div>
                        <x-input-error class="mt-1" :messages="$errors->get('answers.'.$i)" />
                    </fieldset>
                @endforeach
                <div class="flex justify-end">
                    <button class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Send answers') }}</button>
                </div>
            </form>
        </section>
    @endif

    @if ($query->status === 'error' && $mine)
        <form method="POST" action="{{ route('queries.retry', $query) }}" class="mb-6">
            @csrf
            <button class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Try again') }}</button>
        </form>
    @endif

    {{-- More detail, while it is open. --}}
    @if ($mine && in_array($query->status, ['needs_answer', 'awaiting_approval', 'error'], true))
        <details class="mb-6 rounded-lg bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200" @if ($errors->has('text')) open @endif>
            <summary class="cursor-pointer text-sm font-medium text-gray-800">{{ __('Add more detail or correct something') }}</summary>
            <form method="POST" action="{{ route('queries.detail', $query) }}" class="mt-3 space-y-3">
                @csrf
                <textarea name="text" rows="3" required maxlength="5000" class="{{ $input }}">{{ old('text') }}</textarea>
                <x-input-error :messages="$errors->get('text')" />
                <button class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Send') }}</button>
            </form>
        </details>
    @endif

    {{-- The director's decision. --}}
    @if ($isDirector && in_array($query->status, ['awaiting_approval', 'needs_answer', 'error', 'approved'], true))
        <section class="rounded-lg bg-white px-5 py-4 shadow-sm ring-1 ring-violet-200">
            <h3 class="mb-3 text-base font-semibold text-gray-900">{{ $query->status === 'approved' ? __('Mark as done') : __('Director: approve this query?') }}</h3>
            <form method="POST" action="{{ route('queries.decide', $query) }}" class="space-y-3">
                @csrf
                <textarea name="note" rows="2" maxlength="2000" class="{{ $input }}" placeholder="{{ __('Note for the user (optional)') }}"></textarea>
                <div class="flex flex-wrap gap-2">
                    @if ($query->status === 'approved')
                        <button name="decision" value="done" class="rounded-md bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700">{{ __('Done') }}</button>
                    @else
                        <button name="decision" value="approved" class="rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Approve') }}</button>
                        <button name="decision" value="rejected" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Not taking this up') }}</button>
                    @endif
                </div>
            </form>
        </section>
    @endif

    @if ($query->status === 'thinking')
        <script>
            // Check back every 3 seconds; reload when Claude has answered.
            (function () {
                const el = document.getElementById('query-status');
                const tick = () => fetch(@js(route('queries.state', $query)), { headers: { Accept: 'application/json' } })
                    .then(r => r.ok ? r.json() : null)
                    .then(s => { if (s && (s.status !== el.dataset.status || String(s.messages) !== el.dataset.messages)) { location.reload(); } else { setTimeout(tick, 3000); } })
                    .catch(() => setTimeout(tick, 6000));
                setTimeout(tick, 3000);
            })();
        </script>
    @endif
</x-app-layout>
