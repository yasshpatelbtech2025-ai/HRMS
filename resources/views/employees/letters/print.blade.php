{{-- One letter on A4, ready to print: the firm's letterhead (optional), the letter, the stamp and signature (optional). --}}
@php
    use App\Support\Letters;
    $address = collect([$firm?->premise_no, $firm?->address_line_1, $firm?->address_line_2, $firm?->village, $firm?->taluka, $firm?->district, $firm?->state, $firm?->pin_code])->filter()->implode(', ');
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
        .page { width: 210mm; min-height: 297mm; margin: 0 auto 24px; background: #fff; padding: 14mm 20mm 18mm; font-size: 11pt; line-height: 1.45; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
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
        .bar label.toggle { display: flex; align-items: center; gap: 6px; font-size: 14px; background: #fff; border: 1px solid #c7c7c7; border-radius: 6px; padding: 6px 10px; cursor: pointer; }
        /* The Srympex letterhead: logo at the top, addresses at the foot, on every page. Off: the logo and address heading instead. */
        .lh-flow { border-collapse: collapse; margin: 0 auto; }
        .lh-flow > * > tr > td { padding: 0; }
        .lh-top, .lh-bottom, .lh-img { display: none; }
        body.lh .plain-only { display: none; }
        body.lh .page { font-size: 10.5pt; line-height: 1.36; background: url('{{ asset('images/srympex-letterhead.png') }}') top center / 210mm 297mm repeat-y; padding-top: 40mm; padding-bottom: 43mm; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            body.lh .lh-img { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
            body.lh .lh-flow { position: relative; z-index: 1; }
            body.lh .lh-top { display: block; height: 40mm; }
            body.lh .lh-bottom { display: block; height: 43mm; }
            body.lh .page { background: none; padding-top: 0; padding-bottom: 0; min-height: 0; }
            .bar { display: none; }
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
    <div class="bar">
        <span class="tip">{{ __('Click any highlighted text to change it, then print. The highlight does not print.') }}</span>
        <label class="toggle"><input type="checkbox" @checked($letterhead) onchange="document.body.classList.toggle('lh', this.checked)"> {{ __('Letterhead') }}</label>
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>

    @php
        $sign = function (string $for, string $role, ?string $closing = null) use ($stamp, $images) {
            return view('employees.letters._sign', ['for' => $for, 'role' => $role, 'closing' => $closing, 'image' => $stamp ? $images['stamp'] : null]);
        };
        // A filled-in value the user can change on the page before printing; the same key changes together.
        $fill = fn ($text, ?string $key = null) => new \Illuminate\Support\HtmlString('<span class="fill" contenteditable="true" spellcheck="false"'.($key ? ' data-key="'.e($key).'"' : '').'>'.e((string) $text).'</span>');
        // The heading without the letterhead (hidden while the letterhead is on; switched on the page).
        $head = '<div class="plain-only">'.view('employees.letters._head', ['letterhead' => true, 'logo' => $images['logo'], 'firmName' => $firmName, 'address' => $address]).'</div>';
    @endphp

    <img class="lh-img" src="{{ asset('images/srympex-letterhead.png') }}" alt="">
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
</body>
</html>
