{{-- Query: ask about the HRMS (section › sub-section › option, then in your own words) and follow your queries. --}}
<x-app-layout>
    <x-slot name="header">{{ __('Query') }}</x-slot>

    @php
        $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $badge = fn (string $s) => match ($s) {
            'thinking' => 'bg-sky-100 text-sky-800', 'needs_answer' => 'bg-amber-100 text-amber-800', 'awaiting_approval' => 'bg-violet-100 text-violet-800',
            'approved' => 'bg-blue-100 text-blue-800', 'done' => 'bg-green-100 text-green-800', 'error' => 'bg-red-100 text-red-800', default => 'bg-gray-100 text-gray-700',
        };
        $isAdmin = auth()->user()->isAdmin();
    @endphp

    <div class="mb-4">
        <h2 class="text-2xl font-bold text-gray-900">{{ __('Query') }}</h2>
        <p class="text-sm text-gray-500">{{ __('Ask about anything in the HRMS here instead of on WhatsApp: something wrong, a change you need or something you can\'t find. Choose where it is, explain it in your own words, and Claude will read it and ask a few quick questions if it needs to. The director then approves it to be worked on, and you can follow it here.') }}</p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 px-4 py-3 text-sm text-green-800 ring-1 ring-green-200">{{ session('status') }}</div>
    @endif

    <section class="mb-6 rounded-lg bg-white px-5 py-4 shadow-sm ring-1 ring-gray-200"
             x-data="{ tree: @js($topics), section: @js(old('section', '')), sub: @js(old('sub_section', '')), option: @js(old('option', '')),
                       subs() { return this.section ? Object.keys(this.tree[this.section] || {}) : [] },
                       options() { const o = (this.tree[this.section] || {})[this.sub]; return o === undefined ? {} : (Array.isArray(o) ? { '': o } : o) } }">
        <h3 class="mb-3 text-base font-semibold text-gray-900">{{ __('New query') }}</h3>
        <form method="POST" action="{{ route('queries.store') }}" class="space-y-4">
            @csrf
            <div class="grid gap-3 md:grid-cols-3">
                <label class="text-xs font-medium text-gray-600">{{ __('1. Section') }}
                    <select name="section" x-model="section" x-on:change="sub = ''; option = ''" required class="{{ $input }}">
                        <option value="">{{ __('Choose the section') }}</option>
                        <template x-for="s in Object.keys(tree)" :key="s"><option :value="s" x-text="s" :selected="s === section"></option></template>
                    </select>
                </label>
                <label class="text-xs font-medium text-gray-600">{{ __('2. Sub-section') }}
                    <select name="sub_section" x-model="sub" x-on:change="option = ''" required :disabled="! section" class="{{ $input }}">
                        <option value="">{{ __('Choose the sub-section') }}</option>
                        <template x-for="s in subs()" :key="s"><option :value="s" x-text="s" :selected="s === sub"></option></template>
                    </select>
                </label>
                <label class="text-xs font-medium text-gray-600">{{ __('3. What it is about') }}
                    <select name="option" x-model="option" required :disabled="! sub" class="{{ $input }}">
                        <option value="">{{ __('Choose the option') }}</option>
                        <template x-for="[group, list] in Object.entries(options())" :key="group">
                            <optgroup :label="group || '{{ __('Options') }}'">
                                <template x-for="o in list" :key="group + o"><option :value="o" x-text="o" :selected="o === option"></option></template>
                            </optgroup>
                        </template>
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('option')" />
                </label>
            </div>
            <label class="block text-xs font-medium text-gray-600">{{ __('4. Explain the query in your own words') }}
                <textarea name="description" rows="5" required minlength="10" maxlength="5000" class="{{ $input }}"
                          placeholder="{{ __('What did you do, what happened, and what should happen instead? Name the company, month and employee code if it is about them. Gujarati, Hindi or English are all fine.') }}">{{ old('description') }}</textarea>
                <x-input-error class="mt-1" :messages="$errors->get('description')" />
            </label>
            <div class="flex justify-end">
                <button class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                    <x-icon name="arrow-right" class="h-4 w-4" />{{ __('Send query') }}
                </button>
            </div>
        </form>
    </section>

    <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 text-sm">
            <span class="font-semibold text-gray-900">{{ $isAdmin ? __('All queries') : __('My queries') }}</span>
            <a href="{{ route('queries.index') }}" class="rounded-full px-2.5 py-0.5 {{ $status ? 'text-gray-600 hover:bg-gray-100' : 'bg-gray-900 text-white' }}">{{ __('All') }} ({{ $counts->sum() }})</a>
            @foreach (\App\Models\Query::STATUSES as $key => $label)
                @if ($counts[$key] ?? 0)
                    <a href="{{ route('queries.index', ['status' => $key]) }}" class="rounded-full px-2.5 py-0.5 {{ $status === $key ? 'bg-gray-900 text-white' : 'text-gray-600 hover:bg-gray-100' }}">{{ __($label) }} ({{ $counts[$key] }})</a>
                @endif
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr><th class="px-4 py-2">{{ __('Asked') }}</th>@if ($isAdmin)<th class="px-4 py-2">{{ __('By') }}</th>@endif<th class="px-4 py-2">{{ __('About') }}</th><th class="px-4 py-2">{{ __('Query') }}</th><th class="px-4 py-2">{{ __('Status') }}</th></tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($queries as $q)
                        <tr class="hover:bg-gray-50">
                            <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ $q->created_at->timezone('Asia/Kolkata')->format('d M, H:i') }}</td>
                            @if ($isAdmin)<td class="whitespace-nowrap px-4 py-2">{{ $q->user?->name }}</td>@endif
                            <td class="px-4 py-2 text-gray-700">{{ $q->location() }}</td>
                            <td class="px-4 py-2"><a href="{{ route('queries.show', $q) }}" class="font-medium text-brand-700 hover:underline">{{ \Illuminate\Support\Str::limit($q->summary ?: $q->description, 110) }}</a></td>
                            <td class="whitespace-nowrap px-4 py-2"><span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badge($q->status) }}">{{ __(\App\Models\Query::STATUSES[$q->status] ?? $q->status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">{{ __('No queries yet.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3">{{ $queries->links() }}</div>
    </section>
</x-app-layout>
