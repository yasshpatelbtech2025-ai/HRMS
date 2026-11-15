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
    <title>{{ __($title) }} — {{ $employee->full_name }}</title>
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
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { box-shadow: none; margin: 0; }
            .page + .page { page-break-before: always; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>

    @php
        $sign = function (string $for, string $role, ?string $closing = null) use ($stamp, $images) {
            return view('employees.letters._sign', ['for' => $for, 'role' => $role, 'closing' => $closing, 'image' => $stamp ? $images['stamp'] : null]);
        };
        $head = view('employees.letters._head', ['letterhead' => $letterhead, 'logo' => $images['logo'], 'firmName' => $firmName, 'address' => $address]);
    @endphp

    @include("employees.letters.{$letter}-{$language}")
</body>
</html>
