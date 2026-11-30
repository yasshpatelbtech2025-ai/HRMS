{{--
    Print Forms: a company and the period on the left, every form (grouped by act) as a checklist on the right.
    The browser fetches each ticked form's PDF (the form's own Download PDF), then prints them as one PDF,
    downloads one file per form (zip) or downloads them merged into one PDF.
--}}
<x-app-layout>
    <x-slot name="header">{{ __('Compliance') }}</x-slot>

    <x-section-tabs section="compliance" />

    @php
        $select = 'w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $btn = 'w-full rounded-md px-3 py-2 text-sm font-semibold disabled:cursor-not-allowed disabled:opacity-50';
        // The company's default forms (Company › Edit › Default forms): ticked, listed and printed first.
        $defaults = \App\Services\Compliance\ComplianceForms::defaultsFor($company);
        $items = $acts->flatMap(fn ($act, $actKey) => collect($act['forms'])->map(fn ($f, $key) => [
            'key' => $key, 'act' => $act['label'], 'title' => $f['title'], 'default' => in_array($key, $defaults, true),
            'url' => $company ? route('compliance.forms.show', [$company, $key]) : null,
            'document' => isset($f['document']),
            // A wage slip or a form made out for one employee: can be emailed to the employees (Email below).
            'email' => isset(\App\Services\Compliance\ComplianceForms::EMAILABLE[$f['view'] ?? '']),
        ]))->sortBy(fn ($i) => $i['default'] ? 0 : 1)->values();
        $titles = $acts->flatMap(fn ($act) => collect($act['forms'])->map(fn ($f) => [$act['label'], $f['title']]));
    @endphp

    <script src="{{ asset('js/pdf-lib-1.17.1.min.js') }}"></script>
    <script>
        window.formBundle = function (items) {
            const crcTable = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
            const crc32 = (bytes) => { let c = 0xffffffff; for (const b of bytes) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
            // A zip with the files stored as they are (PDFs are already compressed).
            const zip = (files) => {
                const enc = new TextEncoder(), parts = [], central = [];
                let offset = 0;
                for (const { name, bytes } of files) {
                    const n = enc.encode(name), crc = crc32(bytes), head = new DataView(new ArrayBuffer(30));
                    [[0, 0x04034b50, 4], [4, 20, 2], [6, 0x0800, 2], [14, crc, 4], [18, bytes.length, 4], [22, bytes.length, 4], [26, n.length, 2]]
                        .forEach(([at, v, size]) => size === 4 ? head.setUint32(at, v, true) : head.setUint16(at, v, true));
                    const dir = new DataView(new ArrayBuffer(46));
                    [[0, 0x02014b50, 4], [4, 20, 2], [6, 20, 2], [8, 0x0800, 2], [16, crc, 4], [20, bytes.length, 4], [24, bytes.length, 4], [28, n.length, 2], [42, offset, 4]]
                        .forEach(([at, v, size]) => size === 4 ? dir.setUint32(at, v, true) : dir.setUint16(at, v, true));
                    parts.push(head, n, bytes); central.push(dir, n);
                    offset += 30 + n.length + bytes.length;
                }
                const size = central.reduce((s, p) => s + p.byteLength, 0), end = new DataView(new ArrayBuffer(22));
                [[0, 0x06054b50, 4], [8, files.length, 2], [10, files.length, 2], [12, size, 4], [16, offset, 4]]
                    .forEach(([at, v, s]) => s === 4 ? end.setUint32(at, v, true) : end.setUint16(at, v, true));
                return new Blob([...parts, ...central, end], { type: 'application/zip' });
            };
            const save = (blob, name) => { const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: name }); document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 60000); };
            const fileName = (i, item) => `${String(i + 1).padStart(2, '0')}. ${item.act} - ${item.title}`.replace(/[\\/:*?"<>|]+/g, '-').slice(0, 150) + '.pdf';

            return {
                items, picked: items.filter((i) => i.default).map((i) => i.key), busy: false, done: 0, total: 0, failed: [],
                emailTo: '', sending: false, mailNote: '', mailError: '', noEmail: [],
                get emailable() { return this.items.filter((i) => i.email && this.picked.includes(i.key)); },
                get notEmailable() { return this.items.filter((i) => ! i.email && this.picked.includes(i.key)); },
                // Each employee gets their own wage slip / forms (never anyone else's), sent in the background.
                async email() {
                    if (! this.emailable.length || ! this.emailTo || this.sending) return;
                    this.sending = true; this.mailNote = ''; this.mailError = ''; this.noEmail = [];
                    const f = this.$refs.filters;
                    try {
                        const r = await fetch(@js(route('compliance.print.email')), {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                            body: JSON.stringify({ company: @js($company?->uuid), forms: this.emailable.map((i) => i.key), to: this.emailTo, month: f.month.value, year: f.year.value }),
                        });
                        const data = await r.json().catch(() => ({}));
                        if (! r.ok) { this.mailError = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || @js(__('Could not send. Try again.'))); return; }
                        this.mailNote = data.message; this.noEmail = data.noEmail || [];
                    } catch (e) { this.mailError = @js(__('Could not send. Check the connection and try again.')); }
                    finally { this.sending = false; }
                },
                get count() { return this.picked.length; },
                actItems(act) { return this.items.filter((i) => i.act === act && ! i.default).map((i) => i.key); },
                actAll(act) { const keys = this.actItems(act); return keys.every((k) => this.picked.includes(k)); },
                toggleAct(act) { const keys = this.actItems(act); this.picked = this.actAll(act) ? this.picked.filter((k) => ! keys.includes(k)) : [...new Set([...this.picked, ...keys])]; },
                toggleAll() { this.picked = this.picked.length === this.items.length ? [] : this.items.map((i) => i.key); },
                // Each ticked form's PDF for the chosen month, year and employee, a few at a time.
                async fetchAll() {
                    const query = new URLSearchParams(new FormData(this.$refs.filters));
                    const chosen = this.items.filter((i) => this.picked.includes(i.key));
                    this.busy = true; this.done = 0; this.total = chosen.length; this.failed = [];
                    const results = new Array(chosen.length);
                    let next = 0;
                    const worker = async () => {
                        while (next < chosen.length) {
                            const at = next++, item = chosen[at], q = new URLSearchParams(query);
                            if (! item.document) q.set('output', 'pdf');
                            try {
                                const r = await fetch(item.url + '?' + q, { credentials: 'same-origin' });
                                if (! r.ok || ! (r.headers.get('Content-Type') || '').includes('pdf')) throw new Error(r.status);
                                results[at] = { item, bytes: new Uint8Array(await r.arrayBuffer()) };
                            } catch (e) { this.failed.push(item.title); }
                            this.done++;
                        }
                    };
                    await Promise.all([worker(), worker(), worker()]);
                    return results.filter(Boolean);
                },
                async merged(files) {
                    const out = await PDFLib.PDFDocument.create();
                    for (const { item, bytes } of files) {
                        try {
                            const doc = await PDFLib.PDFDocument.load(bytes, { ignoreEncryption: true });
                            (await out.copyPages(doc, doc.getPageIndices())).forEach((p) => out.addPage(p));
                        } catch (e) { this.failed.push(item.title); }
                    }
                    return new Blob([await out.save()], { type: 'application/pdf' });
                },
                async run(mode) {
                    if (! this.count || this.busy) return;
                    // Opened now, while the click still counts, so the browser does not block it.
                    const tab = mode === 'print' ? window.open('', '_blank') : null;
                    try {
                        const files = await this.fetchAll();
                        const stamp = this.$refs.filters.month.value || 'forms';
                        if (! files.length) { tab?.close(); return; }
                        if (mode === 'zip') {
                            save(zip(files.map((f, i) => ({ name: fileName(i, f.item), bytes: f.bytes }))), `{{ Str::slug($company?->establishment_name ?? 'forms') }}-${stamp}.zip`);
                        } else {
                            const blob = await this.merged(files);
                            if (mode === 'print' && tab) tab.location.href = URL.createObjectURL(blob);
                            else save(blob, `{{ Str::slug($company?->establishment_name ?? 'forms') }}-${stamp}.pdf`);
                        }
                    } finally { this.busy = false; }
                },
            };
        };
    </script>

    <div x-data="formBundle(@js($items))">
        <div class="mb-4">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Print forms') }}</h2>
            <p class="text-sm text-gray-500">{{ __('Pick a company, tick the forms you need, then print them or download them.') }}</p>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[18rem_1fr]">
            <aside class="space-y-4 self-start rounded-lg bg-white p-4 shadow-sm ring-1 ring-gray-200 lg:sticky lg:top-4">
                <form method="GET" action="{{ route('compliance.print') }}">
                    <label class="mb-1 block text-sm font-medium text-gray-700" for="bundle-company">{{ __('Company') }}</label>
                    <select id="bundle-company" name="company" onchange="this.form.submit()" class="{{ $select }}">
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->label }}</option>
                        @endforeach
                    </select>
                </form>

                <form x-ref="filters" class="space-y-3" @submit.prevent>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700" for="bundle-month">{{ __('Month') }}</label>
                        <input id="bundle-month" type="month" name="month" value="{{ $month->format('Y-m') }}" class="{{ $select }}">
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700" for="bundle-year">{{ __('Year') }} <span class="font-normal text-gray-500">({{ __('yearly forms') }})</span></label>
                        <select id="bundle-year" name="year" class="{{ $select }}">
                            @foreach (range((int) date('Y'), 2020) as $option)<option value="{{ $option }}" @selected($year === $option)>{{ $option }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700" for="bundle-employee">{{ __('Employee') }} <span class="font-normal text-gray-500">({{ __('per-employee forms') }})</span></label>
                        <select id="bundle-employee" name="employee" class="{{ $select }}">
                            <option value="">{{ __('-- First employee --') }}</option>
                            @foreach ($employees as $option)
                                <option value="{{ $option->uuid }}">{{ $option->employee_code }} - {{ $option->full_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>

                <div class="space-y-2 border-t border-gray-200 pt-4">
                    <p class="text-sm text-gray-700"><strong x-text="count"></strong> {{ __('forms selected') }}</p>
                    <button type="button" @click="run('print')" :disabled="! count || busy" class="{{ $btn }} bg-brand-600 text-white hover:bg-brand-700">{{ __('Print') }}</button>
                    <button type="button" @click="run('zip')" :disabled="! count || busy" class="{{ $btn }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">{{ __('Download — one file per form') }}</button>
                    <button type="button" @click="run('pdf')" :disabled="! count || busy" class="{{ $btn }} border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">{{ __('Download — all forms in one PDF') }}</button>
                    <p x-show="busy" x-cloak class="text-sm text-gray-600" role="status">{{ __('Preparing') }} <span x-text="done"></span> / <span x-text="total"></span>…</p>
                    <div x-show="failed.length && ! busy" x-cloak class="rounded-md bg-amber-50 p-2 text-sm text-amber-800" role="alert">
                        {{ __('These could not be made and were left out:') }}
                        <ul class="list-disc ps-5"><template x-for="title in failed" :key="title"><li x-text="title"></li></template></ul>
                    </div>
                </div>
                @if ($company && ! auth()->user()?->is_demo && \App\Support\CompanyAccess::canWrite('compliance.print.email'))
                    {{-- Email: the ticked wage slips / per-employee forms, each employee getting only their own. --}}
                    <div class="space-y-2 border-t border-gray-200 pt-4" x-show="emailable.length" x-cloak>
                        <label class="block text-sm font-medium text-gray-700" for="bundle-email-to">{{ __('Email to') }}</label>
                        <select id="bundle-email-to" x-model="emailTo" class="{{ $select }}">
                            <option value="">{{ __('-- Choose --') }}</option>
                            <option value="all">{{ __('All employees (each gets their own)') }}</option>
                            @foreach ($employees as $option)
                                <option value="{{ $option->uuid }}">{{ $option->employee_code }} - {{ $option->full_name }}{{ filled(trim((string) $option->email)) ? '' : ' ('.__('no email').')' }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500">{{ __('Sends') }} <span x-text="emailable.map((i) => i.title).join(', ')"></span>{{ __(', for the month above, as PDFs.') }}
                            <template x-if="notEmailable.length"><span>{{ __('Registers are not emailed.') }}</span></template></p>
                        <button type="button" @click="email()" :disabled="! emailTo || sending" class="{{ $btn }} border border-brand-600 bg-white text-brand-700 hover:bg-brand-50" x-text="sending ? @js(__('Sending…')) : @js(__('Email'))"></button>
                        <p x-show="mailNote" x-cloak class="rounded-md bg-green-50 p-2 text-sm text-green-800" role="status" x-text="mailNote"></p>
                        <p x-show="mailError" x-cloak class="rounded-md bg-red-50 p-2 text-sm text-red-700" role="alert" x-text="mailError"></p>
                        <div x-show="noEmail.length" x-cloak class="rounded-md bg-amber-50 p-2 text-sm text-amber-800">
                            {{ __('No email address, not sent:') }}
                            <ul class="list-disc ps-5"><template x-for="name in noEmail" :key="name"><li x-text="name"></li></template></ul>
                        </div>
                    </div>
                @endif
            </aside>

            <section class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                    <h3 class="font-semibold text-gray-900">{{ $company?->establishment_name ?? __('Add a company first.') }}</h3>
                    <button type="button" @click="toggleAll()" class="text-sm font-medium text-brand-700 hover:underline"
                            x-text="picked.length === items.length ? @js(__('Clear all')) : @js(__('Select all'))"></button>
                </div>
                @if ($company && $defaults)
                    <fieldset class="border-b border-gray-200 bg-brand-50/40 px-4 py-3">
                        <legend class="sr-only">{{ __('Default forms') }}</legend>
                        <p class="mb-2 flex flex-wrap items-baseline justify-between gap-2 text-sm font-bold uppercase text-gray-800">
                            {{ __('Default forms') }}
                            <a href="{{ route('company.index') }}" class="text-xs font-medium normal-case text-brand-700 hover:underline">{{ __('Change in Company › Edit') }}</a>
                        </p>
                        <div class="grid grid-cols-1 gap-x-4 gap-y-1 ps-6 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($defaults as $key)
                                <label class="flex items-start gap-2 text-sm text-gray-700">
                                    <input type="checkbox" value="{{ $key }}" x-model="picked" class="mt-0.5 rounded border-gray-300 text-brand-600">
                                    <span>{{ $titles[$key][1] }} <span class="text-xs text-gray-500">· {{ $titles[$key][0] }}</span></span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <p class="px-4 pt-3 text-xs font-medium uppercase tracking-wide text-gray-500">{{ __('Other forms') }}</p>
                @endif
                @if ($company)
                    @foreach ($acts->map(fn ($act) => ['forms' => array_diff_key($act['forms'], array_flip($defaults))] + $act)->filter(fn ($act) => $act['forms']) as $actKey => $act)
                        <fieldset class="border-b border-gray-100 px-4 py-3 last:border-b-0">
                            <legend class="sr-only">{{ $act['title'] }}</legend>
                            <label class="mb-2 flex items-center gap-2 text-sm font-bold uppercase text-gray-800">
                                <input type="checkbox" class="rounded border-gray-300 text-brand-600" :checked="actAll(@js($act['label']))" @change="toggleAct(@js($act['label']))">
                                {{ $act['title'] }}
                            </label>
                            <div class="grid grid-cols-1 gap-x-4 gap-y-1 ps-6 sm:grid-cols-2 xl:grid-cols-3">
                                @foreach ($act['forms'] as $key => $form)
                                    <label class="flex items-start gap-2 text-sm text-gray-700">
                                        <input type="checkbox" value="{{ $key }}" x-model="picked" class="mt-0.5 rounded border-gray-300 text-brand-600">
                                        <span>{{ $form['title'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
