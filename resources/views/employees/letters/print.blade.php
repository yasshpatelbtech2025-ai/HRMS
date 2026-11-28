{{-- One letter on A4, ready to print: the firm's letterhead (optional), the letter, the stamp and signature (optional). --}}
@php
    use App\Support\Letters;
    $address = collect([$firm?->premise_no, $firm?->address_line_1, $firm?->address_line_2, $firm?->village, $firm?->taluka, $firm?->district, $firm?->state, $firm?->pin_code])->filter()->implode(', ');
    $pdf ??= false;
    $emailRequest ??= null;
    $fonts = ['en' => "Calibri, Carlito, Arial, sans-serif", 'gu' => "'Noto Sans Gujarati', 'Nirmala UI', Shruti, sans-serif", 'hi' => "'Noto Sans Devanagari', 'Nirmala UI', Mangal, sans-serif"];
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __($title) }} — {{ $employee?->full_name ?? __('Blank') }}</title>
    @if ($language !== 'en')
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;700&family=Noto+Sans+Gujarati:wght@400;700&display=swap" rel="stylesheet">
    @endif
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; color: #111; font-family: {!! $fonts[$language] !!}; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; max-width: 210mm; margin: 16px auto; padding: 0 4px; font-family: system-ui, sans-serif; }
        .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; }
        .bar button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .page { width: 210mm; min-height: 297mm; margin: 0 auto 24px; background: #fff; padding: 20mm 20mm 20mm; font-size: 11pt; line-height: 1.45; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
        .head { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #1f3a68; padding-bottom: 8px; margin-bottom: 18px; }
        .head img { max-height: 60px; max-width: 200px; }
        .head .firm { margin-left: auto; text-align: right; font-size: 9pt; color: #333; }
        .head .firm strong { display: block; font-size: 12pt; color: #1f3a68; }
        .blank-head { height: 32mm; }
        p { margin: 0 0 8px; text-align: justify; }
        h1 { font-size: 13pt; text-align: center; margin: 10px 0 14px; text-decoration: underline; }
        .subject { font-weight: bold; margin: 12px 0; }
        .right { text-align: right; }
        .center { text-align: center; }
        ol.terms { padding-left: 20px; margin: 0 0 8px; }
        ol.terms > li { margin-bottom: 6px; text-align: justify; }
        ol.terms > li > b:first-child { text-transform: uppercase; }
        /* A point's heading over its own paragraphs or list stays with them: never alone at the foot of a page. */
        ol.terms > li:has(> p, > ul, > ol) > b:first-child { display: block; break-after: avoid; page-break-after: avoid; }
        h1, h2, h3, .subject { break-after: avoid; page-break-after: avoid; }
        p, ul.points li { orphans: 3; widows: 3; }
        ul.points { margin: 4px 0 8px; padding-left: 22px; }
        ul.points li { margin-bottom: 4px; text-align: justify; }
        .sign { margin-top: 22px; page-break-inside: avoid; }
        .sign img { display: block; max-height: 32mm; max-width: 70mm; margin: 4px 0; }
        .sign .space { height: 18mm; }
        table.annexure { border-collapse: collapse; width: 100%; margin-top: 8px; font-size: 10.5pt; }
        table.annexure th, table.annexure td { border: 1px solid #333; padding: 4px 8px; }
        table.annexure td.num { text-align: right; }
        table.annexure .band { background: #eef1f6; font-weight: bold; }
        .break { page-break-before: always; }
        .fill { background: #fff7d6; border-bottom: 1px dashed #d4a017; border-radius: 2px; padding: 0 2px; outline: none; }
        .fill:hover { background: #ffef9f; }
        .fill:focus { background: #fff; box-shadow: 0 0 0 2px #1d4ed8; }
        span.fill:empty { display: inline-block; min-width: 60px; }
        .blank span.fill:empty { min-width: 45mm; }
        p.blank-lines { min-height: 4.4em; margin: 0; }
        .bar .tip { margin-right: auto; align-self: center; font-size: 13px; color: #555; }
        dialog.email { border: 0; border-radius: 10px; padding: 0; width: min(460px, calc(100vw - 32px)); box-shadow: 0 10px 40px rgba(0,0,0,.25); font-family: system-ui, sans-serif; font-size: 14px; }
        dialog.email::backdrop { background: rgba(17,24,39,.45); }
        dialog.email form { padding: 20px; display: grid; gap: 12px; }
        dialog.email h2 { margin: 0; font-size: 17px; }
        dialog.email label.field { display: grid; gap: 4px; font-weight: 600; color: #374151; }
        dialog.email input[type=email], dialog.email input[type=text], dialog.email textarea { font: inherit; font-weight: 400; padding: 8px 10px; border: 1px solid #c7c7c7; border-radius: 6px; width: 100%; }
        dialog.email .choice { display: flex; gap: 8px; align-items: center; font-weight: 400; color: #111; }
        dialog.email .actions { display: flex; justify-content: flex-end; gap: 8px; }
        dialog.email .actions button { font: inherit; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; }
        dialog.email .actions button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        dialog.email .actions button:disabled { opacity: .6; cursor: default; }
        dialog.email .status { margin: 0; font-size: 13px; }
        dialog.email .status.ok { color: #047857; }
        dialog.email .status.error { color: #b91c1c; }
        .bar label.toggle { display: flex; align-items: center; gap: 6px; font-size: 14px; background: #fff; border: 1px solid #c7c7c7; border-radius: 6px; padding: 6px 10px; cursor: pointer; }
        /* The Srympex letterhead: logo at the top, addresses at the foot, on every page. Off: plain A4 with 20 mm margins. */
        .lh-img { display: none; }
        body.lh .plain-only { display: none; }
        body.lh .page { font-size: 10.5pt; line-height: 1.36; background: url('{{ asset('images/srympex-letterhead.png') }}') top center / 210mm 297mm repeat-y; padding-top: 40mm; padding-bottom: 43mm; }
        /* A letter set a little smaller so it ends a page sooner (paginateLetter). */
        .page > * { zoom: var(--fit, 1); }
        /* On screen the letter shows as the A4 sheets it prints on: a grey gap where each sheet ends. */
        @media screen {
            .page { position: relative; }
            .page::after { content: ''; position: absolute; inset: 0; pointer-events: none; background: repeating-linear-gradient(to bottom, transparent 0, transparent calc(297mm - 10px), #e5e7eb calc(297mm - 10px), #e5e7eb 297mm); }
        }
        /* The space paginateLetter leaves at a page's foot when the next block starts on the next page. In a table, a
           borderless row, so the table's lines stop at the page's end and start again under the next page's header. */
        div.page-gap { display: block; }
        tr.page-gap > td { border: none !important; padding: 0 !important; background: none !important; }
        table.annexure tr { page-break-inside: avoid; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            body.lh .lh-img { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
            body.lh .lh-flow { position: relative; z-index: 1; }
            /* Laid out exactly as on screen (paginateLetter placed every block clear of the margins), sheet by sheet. */
            .page { min-height: 0 !important; }
            body.lh .page { background: none; }
            .bar { display: none; }
            .fill { background: none !important; border: 0 !important; box-shadow: none !important; }
            /* Places left empty print as lines to write on. */
            span.fill:empty { border-bottom: 1px solid #000 !important; vertical-align: baseline; height: 1em; }
            p.blank-lines:empty { background: repeating-linear-gradient(transparent 0, transparent 1.4em, #000 1.4em, #000 calc(1.4em + 1px)) !important; width: 90mm; }
            .page { box-shadow: none; margin: 0; }
            .page + .page { page-break-before: always; }
        }
    </style>
</head>
<body @class(['blank' => $blank, 'lh' => $letterhead])>
    @unless ($pdf)
    <div class="bar">
        <span class="tip">{{ __('Click any highlighted text to change it, then print. The highlight does not print.') }}</span>
        <label class="toggle"><input type="checkbox" @checked($letterhead) onchange="document.body.classList.toggle('lh', this.checked); window.paginateLetter && window.paginateLetter()"> {{ __('Letterhead') }}</label>
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        @if ($emailRequest)
            <button type="button" onclick="document.getElementById('email-letter').showModal()">{{ __('Email') }}</button>
        @endif
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>

    @if ($emailRequest)
        @php $employeeEmail = trim((string) $employee?->email); @endphp
        {{-- Email the letter as a PDF, as it is on the page (edits and letterhead choice included). --}}
        <dialog class="email" id="email-letter">
            <form id="email-letter-form" onsubmit="return sendLetter(event)">
                <h2>{{ __('Email this letter') }}</h2>
                <div class="field" style="display:grid;gap:6px">
                    <span style="font-weight:600;color:#374151">{{ __('Send to') }}</span>
                    @if ($employeeEmail !== '')
                        <label class="choice"><input type="checkbox" id="email-employee" checked> {{ $employee->full_name }} — {{ $employeeEmail }}</label>
                    @endif
                    <label class="field" style="font-weight:400">{{ __('Other emails (one or more, separated by commas)') }}
                        <input type="text" id="email-other" placeholder="hr@client.com, manager@client.com" autocomplete="off" inputmode="email"></label>
                </div>
                <label class="field">{{ __('Subject') }}
                    <input type="text" id="email-subject" maxlength="200" value="{{ __($title) }}{{ $employee ? ' — '.$employee->full_name : '' }}"></label>
                <label class="field">{{ __('Message') }}
                    <textarea id="email-message" rows="4" maxlength="2000">{{ __('Dear :name,', ['name' => $employee?->full_name ?? __('Sir / Madam')]) }}

{{ __('Please find your :letter attached.', ['letter' => mb_strtolower(__($title))]) }}</textarea></label>
                <p class="status" id="email-status" role="status"></p>
                <div class="actions">
                    <button type="button" onclick="document.getElementById('email-letter').close()">{{ __('Close') }}</button>
                    <button type="submit" class="primary" id="email-send">{{ __('Send') }}</button>
                </div>
            </form>
        </dialog>
        <script>
            const letterRequest = @js($emailRequest);
            const employeeEmail = @js($employeeEmail);
            async function sendLetter(event) {
                event.preventDefault();
                const status = document.getElementById('email-status');
                const button = document.getElementById('email-send');
                // The employee's email (when ticked) and every address typed in, once each.
                const ticked = document.getElementById('email-employee');
                const to = [...new Set([...(ticked && ticked.checked ? [employeeEmail] : []),
                    ...document.getElementById('email-other').value.split(/[\s,;]+/).map((s) => s.trim()).filter(Boolean)])];
                if (! to.length) { status.className = 'status error'; status.textContent = @js(__('Enter the email address to send to.')); return false; }
                // The text of every highlighted value, in page order, as it is now (with any changes typed in).
                const edits = [...document.querySelectorAll('.lh-flow .fill')].map((el) => el.tagName === 'P' ? el.innerText : el.textContent);
                button.disabled = true;
                status.className = 'status'; status.textContent = @js(__('Sending…'));
                try {
                    const response = await fetch(@js(route('employees.letters.email')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                        body: JSON.stringify({ ...letterRequest, paper: document.body.classList.contains('lh') ? 'letterhead' : 'plain', to,
                            subject: document.getElementById('email-subject').value, message: document.getElementById('email-message').value, edits }),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (response.ok) {
                        status.className = 'status ok'; status.textContent = data.message;
                    } else {
                        status.className = 'status error';
                        status.textContent = data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || @js(__('The letter could not be sent.')));
                        button.disabled = false;
                    }
                } catch (e) {
                    status.className = 'status error'; status.textContent = @js(__('The letter could not be sent. Check the connection and try again.'));
                    button.disabled = false;
                }
                return false;
            }
        </script>
    @endif
    @endunless

    @php
        $sign = function (string $for, string $role, ?string $closing = null) use ($stamp, $images) {
            return view('employees.letters._sign', ['for' => $for, 'role' => $role, 'closing' => $closing, 'image' => $stamp ? $images['stamp'] : null]);
        };
        // A filled-in value the user can change on the page before printing; the same key changes together.
        $fill = fn ($text, ?string $key = null) => new \Illuminate\Support\HtmlString('<span class="fill" contenteditable="true" spellcheck="false"'.($key ? ' data-key="'.e($key).'"' : '').'>'.e((string) $text).'</span>');
        // Without the letterhead a letter has no heading at all: just the letter, on A4 with 20 mm margins.
        $head = '';
    @endphp

    <img class="lh-img" src="{{ $letterheadSrc ?? asset('images/srympex-letterhead.png') }}" alt="">
    <div class="lh-flow">@include("employees.letters.{$letter}-{$language}")</div>
    <script>
        // Typing in a value updates the same value elsewhere in the letter (the name in the address and in "Dear …").
        document.addEventListener('input', (e) => {
            const key = e.target.dataset && e.target.dataset.key;
            if (! key) return;
            document.querySelectorAll('.fill[data-key="' + key + '"]').forEach((el) => { if (el !== e.target) el.textContent = e.target.textContent; });
        });
        // Enter ends the edit instead of adding a line break inside a sentence.
        document.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('span.fill')) { e.preventDefault(); e.target.blur(); } });
    </script>
    <script>
        // The letter on A4 sheets, laid out the same on screen, in print and in the emailed PDF: a block (paragraph,
        // point, table row, signature) that would run into a page's bottom margin (the letterhead's footer) starts on
        // the next page, below its top margin (the letterhead's header), and a heading goes with what it heads.
        // A letter whose last page would hold only a few lines is set a little smaller (to 88% at most) so it ends a
        // page sooner; when even that is not enough, the signature takes the paragraph before it to the last page.
        (() => {
            const mm = 96 / 25.4, sheet = 297 * mm;
            const blocks = 'p, li, h1, h2, h3, tr, .sign, .subject, .head, [data-keep], ol.terms > li > b:first-child';
            const headings = 'h1, h2, h3, .subject, ol.terms > li > b:first-child';
            const margins = () => document.body.classList.contains('lh') ? [40 * mm, 43 * mm] : [20 * mm, 20 * mm];

            // The blocks that are placed: not one inside a kept-together block, nor one holding other blocks (its parts are placed).
            const placed = (page) => [...page.querySelectorAll(blocks)].filter((el) => {
                if (el.classList.contains('page-gap')) return false;
                const keep = el.parentElement && el.parentElement.closest('[data-keep]');
                if (keep && page.contains(keep)) return false;
                return el.tagName === 'TR' || el.hasAttribute('data-keep') || ! el.querySelector('p, li, tr, ul, ol, table');
            });

            // Space before el so that it starts at target (px from the page's top): an empty block (before the list
            // item or table it starts, so a list number or a table's top line goes with it), or in a table a
            // borderless row. In two parts, one ending at the sheet's edge and one starting there, so the printer
            // breaks the page exactly there.
            const gap = (page, el, target) => {
                const part = () => {
                    if (el.tagName === 'TR' && el.closest('table').rows[0] !== el) {
                        const row = document.createElement('tr');
                        const cell = row.insertCell();
                        cell.colSpan = [...el.cells].reduce((n, c) => n + c.colSpan, 0);
                        return [row, cell, el];
                    }
                    let at = el.tagName === 'TR' ? el.closest('table') : el;
                    while (at.parentElement && at.parentElement.tagName === 'LI' && at.parentElement.firstElementChild === at) at = at.parentElement;
                    const div = document.createElement('div');
                    return [div, div, at];
                };
                const y = (node) => node.getBoundingClientRect().top - page.getBoundingClientRect().top;
                const size = (node, h) => { node.style.height = (Math.max(0, h) / (node.currentCSSZoom || 1)) + 'px'; };
                const parts = [part(), part()];
                for (const [g, sized, at] of parts) {
                    g.className = 'page-gap';
                    g.setAttribute('aria-hidden', 'true');
                    at.parentNode.insertBefore(g, at);
                    size(sized, 0);
                }
                const edge = Math.floor(target / sheet) * sheet;
                size(parts[0][1], edge - 1 - y(parts[0][0]));
                size(parts[1][1], target - y(el));
            };
            const paginate = (page, breakAt = -1) => {
                page.querySelectorAll('.page-gap').forEach((g) => g.remove());
                const [top, bottom] = margins();
                const list = placed(page);
                let heading = null;
                list.forEach((el, i) => {
                    const r = el.getBoundingClientRect();
                    if (! r.height) return; // hidden
                    const y = r.top - page.getBoundingClientRect().top;
                    const k = Math.floor(y / sheet), start = k * sheet + top, end = (k + 1) * sheet - bottom;
                    let push = 0;
                    if (y < start - 1) push = start - y; // in a page's top margin
                    else if (y + r.height > end + 1 && r.height <= end - start) push = (k + 1) * sheet + top - y; // over the bottom margin
                    else if (i === breakAt) push = (k + 1) * sheet + top - y; // asked to start a page
                    if (push > 0 && heading && y >= start - 1) {
                        // Its heading, at the foot of the page before, goes with it.
                        const h = heading.getBoundingClientRect().top - page.getBoundingClientRect().top;
                        if (Math.floor(h / sheet) === k) { gap(page, heading, (k + 1) * sheet + top); heading = null; return; }
                    }
                    if (push > 0) gap(page, el, y + push);
                    heading = el.matches(headings) ? el : null;
                });
            };

            // How many sheets the page fills, and how much of the last one is used (px from its top margin).
            const measure = (page) => {
                const top = page.getBoundingClientRect().top;
                let end = 0;
                for (const el of placed(page)) {
                    const r = el.getBoundingClientRect();
                    if (r.height) end = Math.max(end, r.bottom - top);
                }
                const sheets = Math.max(1, Math.ceil((end - 1) / sheet));
                return { sheets, used: end - (sheets - 1) * sheet - margins()[0] };
            };

            const fit = (page) => {
                const [top, bottom] = margins(), area = sheet - top - bottom;
                page.style.removeProperty('--fit');
                paginate(page);
                let m = measure(page);
                if (m.sheets > 1 && m.used < 0.4 * area) {
                    let fitted = false;
                    for (const zoom of [0.97, 0.94, 0.91, 0.88]) {
                        page.style.setProperty('--fit', zoom);
                        paginate(page);
                        if (measure(page).sheets < m.sheets) { fitted = true; break; }
                    }
                    if (! fitted) {
                        page.style.removeProperty('--fit');
                        // Not just the signature (or a line or two) on the last page: the block or two before it go too.
                        paginate(page);
                        const list = placed(page), pageTop = page.getBoundingClientRect().top;
                        const first = list.findIndex((el) => el.getBoundingClientRect().height && el.getBoundingClientRect().top - pageTop >= (m.sheets - 1) * sheet);
                        let moved = false;
                        for (let n = 1; n <= 3 && first - n > 0 && ! moved; n++) {
                            paginate(page, first - n);
                            const now = measure(page);
                            moved = now.sheets === m.sheets && now.used >= 0.15 * area;
                        }
                        if (! moved) paginate(page);
                    }
                    m = measure(page);
                }
                // The last (or only) page, when not full, is centred between the header and the footer: as much
                // space above its first word as below its last.
                const pageTop = page.getBoundingClientRect().top, start = (m.sheets - 1) * sheet + top;
                const first = placed(page).find((el) => { const r = el.getBoundingClientRect(); return r.height && r.top - pageTop >= start - 1; });
                if (first) {
                    const y = first.getBoundingClientRect().top - pageTop, height = start + m.used - y;
                    const target = start + (area - height) / 2;
                    if (target - y > 2 * mm) gap(page, first, target);
                }
                page.style.minHeight = m.sheets * 297 + 'mm';
            };

            window.paginateLetter = () => document.querySelectorAll('.lh-flow .page').forEach(fit);
            window.paginateLetter();
            (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => window.paginateLetter());
            window.addEventListener('load', () => window.paginateLetter());
            window.addEventListener('beforeprint', () => window.paginateLetter());
            let timer;
            document.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(window.paginateLetter, 300); });
        })();
    </script>
</body>
</html>
