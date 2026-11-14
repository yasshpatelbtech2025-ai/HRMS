{{--
    EPF Form 2 (Revised), nomination and declaration, filled from what the employee typed in on the
    employee or joining form (App\Support\PfNomination). Expects $employee (saved, or made from a
    joining form) and $establishment (the company's name, blank for a joiner not yet added).
--}}
@php
    $e = $employee;
    $n = \App\Support\PfNomination::form($e);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y') : '';
    $permanent = \App\Support\PfNomination::line($e->address('permanent'));
    $present = \App\Support\PfNomination::line($e->address('present'));
    $married = $e->marital_status ? ucfirst($e->marital_status) : '';
    $label = 'text-align: left; width: 42%;';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Form 2') }} — {{ $e->full_name }}</title>
    @include('compliance.forms._styles')
    <style>
        body { margin: 0; background: #fff; }
        .page { max-width: 900px; margin: 0 auto; padding: 24px 16px; }
        .bar { display: flex; gap: 8px; justify-content: flex-end; margin-bottom: 16px; }
        .bar button { font: inherit; font-size: 14px; padding: 8px 14px; border-radius: 6px; border: 1px solid #c7c7c7; background: #fff; cursor: pointer; }
        .bar button.primary { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
        .sheet table.reg td { text-align: left; }
        .sheet table.reg th { font-size: 13px; }
        .sheet .sign { display: flex; justify-content: space-between; gap: 24px; margin-top: 28px; }
        .break { page-break-before: always; }
        @page { size: A4 portrait; margin: 10mm; }
        @media print { .bar { display: none; } .page { padding: 0; max-width: none; } }
    </style>
</head>
<body>
<div class="page">
    <div class="bar">
        <button type="button" onclick="window.close()">{{ __('Close') }}</button>
        <button type="button" class="primary" onclick="window.print()">{{ __('Print') }}</button>
    </div>
    <div class="sheet compact">
        <p style="text-align: right; margin: 0;"><strong>FORM 2 (REVISED)</strong></p>
        <h1>NOMINATION AND DECLARATION FORM</h1>
        <p class="sub">FOR UNEXEMPTED / EXEMPTED ESTABLISHMENTS</p>
        <p class="sub small">Declaration and Nomination Form under the Employees' Provident Funds &amp; Employees' Pension Schemes<br>(Paragraph 33 &amp; 61(1) of the Employees' Provident Fund Scheme, 1952 &amp; Paragraph 18 of the Employees' Pension Scheme, 1995)</p>

        <table class="reg" style="margin-top: 12px;">
            <tr><td style="width: 5%;">1.</td><td style="{{ $label }}">Name (in block letters)</td><td><strong>{{ strtoupper($e->name_as_per_uan ?: $e->full_name) }}</strong></td></tr>
            <tr><td>2.</td><td style="{{ $label }}">Father's / Husband's Name</td><td>{{ $n['father_or_husband'] }}</td></tr>
            <tr><td>3.</td><td style="{{ $label }}">Date of Birth</td><td>{{ $e->date_of_birth?->format('d/m/Y') }}</td></tr>
            <tr><td>4.</td><td style="{{ $label }}">Sex</td><td>{{ $e->gender?->label() }}</td></tr>
            <tr><td>5.</td><td style="{{ $label }}">Marital Status</td><td>{{ $married }}</td></tr>
            <tr><td>6.</td><td style="{{ $label }}">Account No. (UAN)</td><td>{{ $e->uan_code }}</td></tr>
            <tr><td>7.</td><td style="{{ $label }}">Address: Permanent</td><td>{{ $permanent }}</td></tr>
            <tr><td></td><td style="{{ $label }}">Address: Temporary</td><td>{{ $present !== $permanent ? $present : '' }}</td></tr>
            <tr><td>8.</td><td style="{{ $label }}">Date of joining in EPF / EPS</td><td>{{ $e->date_of_joining?->format('d/m/Y') }}</td></tr>
        </table>

        <h1 style="font-size: 18px;">PART – A (EPF)</h1>
        <p class="small">I hereby nominate the person(s) / cancel the nomination made by me previously and nominate the person(s) mentioned below to receive the amount standing to my credit in the Employees' Provident Fund, in the event of my death.</p>
        <table class="reg">
            <tr><th>Name of the Nominee(s)</th><th>Address</th><th>Nominee's relationship with the member</th><th>Date of Birth</th><th>Total amount or share of accumulations in Provident Fund to be paid to each nominee</th><th>If the nominee is a minor, name &amp; relationship and address of the guardian who may receive the amount during the minority of the nominee</th></tr>
            <tr class="colno"><td>1</td><td>2</td><td>3</td><td>4</td><td>5</td><td>6</td></tr>
            @foreach ($n['epf'] as $row)
                <tr style="height: 34px;"><td>{{ $row['name'] }}</td><td>{{ $row['address'] }}</td><td>{{ $row['relationship'] }}</td><td class="nw">{{ $date($row['date_of_birth']) }}</td><td>{{ $row['share'] }}</td><td>{{ $row['guardian'] }}</td></tr>
            @endforeach
        </table>
        <p class="small">1. *Certified that I have no family as defined in para 2(g) of the Employees' Provident Fund Scheme, 1952 and should I acquire a family hereafter, the above nomination should be deemed as cancelled.</p>
        <p class="small">2. *Certified that my father / mother is / are dependent upon me.</p>
        <p class="small">*Strike out whichever is not applicable.</p>
        <div class="sign"><span></span><span>Signature / or thumb impression of the subscriber</span></div>

        <div class="break"></div>
        <h1 style="font-size: 18px;">PART – B (EPS) (Para 18)</h1>
        <p class="small">I hereby furnish below particulars of the members of my family who would be eligible to receive widow / children pension in the event of my premature death in service.</p>
        <table class="reg">
            <tr><th style="width: 6%;">Sr. No.</th><th>Name &amp; Address of the Family Member</th><th>Age / Date of Birth</th><th>Relationship with the member</th></tr>
            <tr class="colno"><td>1</td><td>2</td><td>3</td><td>4</td></tr>
            @foreach ($n['eps'] as $i => $row)
                <tr style="height: 34px;"><td style="text-align: center;">{{ $i + 1 }}</td><td>{{ collect([$row['name'], $row['address']])->filter()->implode(', ') }}</td><td class="nw">{{ $date($row['date_of_birth']) }}</td><td>{{ $row['relationship'] }}</td></tr>
            @endforeach
        </table>
        <p class="small">**Certified that I have no family as defined in para 2(vii) of the Employees' Pension Scheme, 1995 and should I acquire a family hereafter, I shall furnish particulars thereof in the above form.</p>
        <p class="small">I hereby nominate the following person for receiving the monthly widow pension (admissible under para 16 2(a)(i) &amp; (ii)) in the event of my death without leaving any eligible family member for receiving pension.</p>
        <table class="reg">
            <tr><th>Name &amp; Address of the nominee</th><th>Date of Birth</th><th>Relationship with member</th></tr>
            <tr style="height: 34px;"><td>{{ collect([$n['widow']['name'], $n['widow']['address']])->filter()->implode(', ') }}</td><td class="nw">{{ $date($n['widow']['date_of_birth']) }}</td><td>{{ $n['widow']['relationship'] }}</td></tr>
        </table>
        <div class="sign">
            <span>Date:<br>Place: {{ $n['place'] }}</span>
            <span>Signature or thumb impression of the subscriber</span>
        </div>

        <h1 style="font-size: 18px; margin-top: 28px;">CERTIFICATE BY EMPLOYER</h1>
        <p>Certified that the above declaration and nomination has been signed / thumb impressed before me by Shri / Smt. / Miss <strong>{{ $e->full_name }}</strong> employed in my establishment after he / she has read the entries / the entries have been read over to him / her by me and got confirmed by him / her.</p>
        <div class="sign">
            <span>Place:<br>Date:</span>
            <span style="text-align: right;">Signature of the employer or other authorised officer of the establishment<br>Designation:<br>Name &amp; address of the Factory / Establishment: <strong>{{ $establishment }}</strong><br>Rubber stamp of the Factory / Establishment</span>
        </div>
    </div>
</div>
</body>
</html>
