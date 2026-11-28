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
        /* The Srympex letterhead: logo at the top, addresses at the foot, on every page. Off: the logo and address heading instead. */
        .lh-flow { border-collapse: collapse; margin: 0 auto; }
        .lh-flow > * > tr > td { padding: 0; }
        .lh-top, .lh-bottom, .lh-img { display: none; }
        body.lh .plain-only { display: none; }
        body.lh .page { font-size: 10.5pt; line-height: 1.36; background: url('{{ asset('images/srympex-letterhead.png') }}') top center / 210mm 297mm repeat-y; padding-top: 40mm; padding-bottom: 43mm; }
        /* On screen the letter shows as A4 sheets, as it prints: a line where one sheet ends, and (paginateLetter) a block that would run over a page's edge starts on the next one. */
        @media screen {
            body:not(.lh) .page { background: repeating-linear-gradient(to bottom, #fff 0, #fff calc(297mm - 3px), #d1d5db calc(297mm - 3px), #d1d5db 297mm); }
            [data-push] { margin-top: var(--push) !important; }
            tr[data-push] > td, tr[data-push] > th { padding-top: var(--push) !important; }
        }
        /* A table row moved to the next sheet: a borderless gap row before it, so the table's lines stop at the page's end
           and start again under the next page's header instead of running through the letterhead's footer. */
        tr.page-gap > td { border: none !important; padding: 0 !important; background: none !important; }
        table.annexure tr { page-break-inside: avoid; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            body.lh .lh-img { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
            body.lh .lh-flow { position: relative; z-index: 1; }
            .lh-top { display: block; height: 20mm; }
            .lh-bottom { display: block; height: 20mm; }
            body.lh .lh-top { height: 40mm; }
            body.lh .lh-bottom { height: 43mm; }
            /* Stronger than the screen rule body.lh .page (40mm padding), or page 1 gets both that and the 40mm spacer. */
            .page, body.lh .page { padding-top: 0; padding-bottom: 0; min-height: 0 !important; }
            body.lh .page { background: none; }
            .bar { display: none; }
            tr.page-gap { display: none; }
            .fill { background: none !important; border: 0 !important; box-shadow: none !important; padding: 0; }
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
    <table class="lh-flow">
        <thead><tr><td><div class="lh-top"></div></td></tr></thead>
        <tbody><tr><td>@include("employees.letters.{$letter}-{$language}")</td></tr></tbody>
        <tfoot><tr><td><div class="lh-bottom"></div></td></tr></tfoot>
    </table>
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
    @unless ($pdf)
    <script>
        // On screen, A4 sheets as they print: a paragraph, list item or table row that would run over a page's
        // bottom margin (the letterhead's footer) starts on the next page, below its top margin.
        window.paginateLetter = () => {
            const mm = 96 / 25.4;
            const lh = document.body.classList.contains('lh');
            const top = (lh ? 40 : 20) * mm, bottom = (lh ? 43 : 20) * mm, sheet = 297 * mm;
            document.querySelectorAll('[data-push]').forEach((el) => { el.removeAttribute('data-push'); el.style.removeProperty('--push'); });
            document.querySelectorAll('tr.page-gap').forEach((gap) => gap.remove());
            document.querySelectorAll('.lh-flow .page').forEach((page) => {
                page.style.minHeight = '';
                for (const el of page.querySelectorAll('p, li, h1, h2, h3, tr, .sign, .subject, .head, [data-keep]')) {
                    const r = el.getBoundingClientRect();
                    if (! r.height) continue; // hidden
                    // A block kept together (data-keep: the signatures, the worker's acceptance) moves whole, not its parts.
                    const keep = el.parentElement && el.parentElement.closest('[data-keep]');
                    if (keep && page.contains(keep)) continue;
                    // A block holding others (a numbered point with its own list) is not moved whole: its parts are.
                    if (! el.hasAttribute('data-keep') && el.querySelector('p, li, tr, ul, ol, table') && el.tagName !== 'TR') continue;
                    const y = r.top - page.getBoundingClientRect().top;
                    const k = Math.floor(y / sheet), start = k * sheet + top, end = (k + 1) * sheet - bottom;
                    let push = 0;
                    if (y < start - 1) push = start - y; // in a page's top margin
                    else if (y + r.height > end + 1 && r.height <= end - start) push = (k + 1) * sheet + top - y; // over the bottom margin: next page
                    if (push > 0 && el.tagName === 'TR' && el.closest('table').rows[0] !== el) {
                        // Inside a ruled table: an empty, borderless row fills the gap (padding the row would stretch its borders across it).
                        const gap = document.createElement('tr');
                        gap.className = 'page-gap';
                        gap.setAttribute('aria-hidden', 'true');
                        const cell = gap.insertCell();
                        cell.colSpan = [...el.cells].reduce((n, c) => n + c.colSpan, 0);
                        cell.style.height = push + 'px';
                        el.parentNode.insertBefore(gap, el);
                    } else if (push > 0) {
                        const own = parseFloat(getComputedStyle(el.tagName === 'TR' ? el.cells[0] : el)[el.tagName === 'TR' ? 'paddingTop' : 'marginTop']) || 0;
                        el.style.setProperty('--push', (own + push) + 'px');
                        el.dataset.push = '';
                    }
                }
                page.style.minHeight = Math.max(1, Math.ceil((page.scrollHeight - 2) / sheet)) * 297 + 'mm';
            });
        };
        let paginateTimer;
        document.addEventListener('input', () => { clearTimeout(paginateTimer); paginateTimer = setTimeout(window.paginateLetter, 300); });
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => window.paginateLetter());
        window.addEventListener('load', () => window.paginateLetter());
    </script>
    @endunless
</body>
</html>
