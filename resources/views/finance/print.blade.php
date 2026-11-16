{{-- Finance › Invoice › print: the invoice on A4, on the Srympex letterhead (switch it off on the page) or without it. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Invoice :no', ['no' => $invoice->invoice_no]) }} — {{ $invoice->customer }}</title>
    @include('finance._invoice-styles')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; max-width: 210mm; margin: 16px auto; padding: 0 4px; font-family: system-ui, sans-serif; }
        .bar button, .bar label { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .bar button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .page { width: 210mm; min-height: 297mm; margin: 0 auto 24px; background: #fff; padding: 12mm 14mm; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
        .lh-flow { border-collapse: collapse; margin: 0 auto; }
        .lh-flow > * > tr > td { padding: 0; }
        .lh-top, .lh-bottom, .lh-img { display: none; }
        body.lh .page { background: url('{{ asset('images/srympex-letterhead.png') }}') top center / 210mm 297mm repeat-y; padding-top: 36mm; padding-bottom: 41mm; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { box-shadow: none; margin: 0; }
            body.lh .lh-img { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
            body.lh .lh-flow { position: relative; z-index: 1; }
            body.lh .lh-top { display: block; height: 36mm; }
            body.lh .lh-bottom { display: block; height: 41mm; }
            body.lh .page { background: none; padding-top: 0; padding-bottom: 0; min-height: 0; }
        }
    </style>
</head>
<body @class(['lh' => $letterhead])>
    <div class="bar">
        <label><input type="checkbox" @checked($letterhead) onchange="document.body.classList.toggle('lh', this.checked)"> {{ __('Letterhead') }}</label>
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>
    <img class="lh-img" src="{{ asset('images/srympex-letterhead.png') }}" alt="">
    <table class="lh-flow">
        <thead><tr><td><div class="lh-top"></div></td></tr></thead>
        <tbody><tr><td><div class="page">@include('finance._invoice')</div></td></tr></tbody>
        <tfoot><tr><td><div class="lh-bottom"></div></td></tr></tfoot>
    </table>
</body>
</html>
