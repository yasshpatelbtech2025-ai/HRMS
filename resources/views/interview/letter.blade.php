{{-- Interview call letter on A4, as the firm's "Interview Call Letter": on the Srympex letterhead (switch it off on the page), or plain with the letterhead's space left blank. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Interview call letter') }} — {{ $name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; color: #111; font-family: Calibri, Carlito, Arial, sans-serif; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; max-width: 210mm; margin: 16px auto; padding: 0 4px; font-family: system-ui, sans-serif; }
        .bar button, .bar label { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; display: flex; align-items: center; gap: 6px; }
        .bar button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .page { width: 210mm; min-height: 297mm; margin: 0 auto 24px; background: #fff; padding: 40mm 20mm 20mm; font-size: 11.5pt; line-height: 1.5; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
        body.lh .page { background: url('{{ asset('images/srympex-letterhead.png') }}') top center / 210mm 297mm repeat-y; padding-top: 40mm; padding-bottom: 43mm; }
        h1 { text-align: center; font-size: 14pt; letter-spacing: .04em; text-decoration: underline; margin: 6px 0 18px; }
        p { margin: 0 0 10px; }
        table.details { border-collapse: collapse; margin: 6px 0 14px; width: 100%; }
        table.details td { padding: 4px 6px; vertical-align: top; }
        table.details td:first-child { width: 38mm; font-weight: bold; white-space: nowrap; }
        table.details td:nth-child(2) { width: 6mm; }
        .sign { margin-top: 22px; }
        @page { size: A4 portrait; margin: 0; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { box-shadow: none; margin: 0; }
        }
    </style>
</head>
<body @class(['lh' => $letterhead])>
    <div class="bar">
        <label><input type="checkbox" @checked($letterhead) onchange="document.body.classList.toggle('lh', this.checked); window.paginateLetter && window.paginateLetter()"> {{ __('Letterhead') }}</label>
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>
    <img class="lh-img" src="{{ asset('images/srympex-letterhead.png') }}" alt="">
    <div class="lh-flow"><div class="page">
        <h1>INTERVIEW CALL LETTER</h1>
        <p>Dear {{ $title }} {{ $name }},</p>
        <p>With reference to your application with {{ $applied_with }} kindly attend for interview as per details given below</p>
        <table class="details" data-keep>
            <tr><td>Date of Interview</td><td>:</td><td>{{ $dateText }}</td></tr>
            <tr><td>Time of Interview</td><td>:</td><td>{{ $timeText }}</td></tr>
            <tr><td>Venue</td><td>:</td><td>{{ $venue }}</td></tr>
            @if (filled($contact))<tr><td>Contact Person</td><td>:</td><td>{{ $contact }}</td></tr>@endif
            <tr><td>Consultancy Name</td><td>:</td><td>{{ $consultancy }}</td></tr>
        </table>
        <p>Please carry along with you a print out of this interview call letter along with copies of your updated resume, a valid Identity Proof, two passport size photographs, copies of documents supporting your educational qualification and work experience, latest CTC document etc.</p>
        <p>We wish you all the very best for your interview and revert back to us after successful completion of the same.</p>
        <div class="sign" data-keep>
            <p style="margin:0">With warm regards,</p>
            <p style="margin:0"><b>{{ $signed }}</b></p>
        </div>
    </div></div>
    {{-- A4 as the letters print: clear of the letterhead, the same blank top without it. --}}
    @include('partials.a4-pages', ['margins' => ['lh' => [40, 43], 'plain' => [40, 20]]])
</body>
</html>
