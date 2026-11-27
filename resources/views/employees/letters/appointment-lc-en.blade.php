{{-- Letter (New Labour Code): contract worker appointment, OSH Code 2020 s. 6(1)(f) and Gujarat Rules 2025 r. 10 ("Contract Worker Appointment Letter Format"). --}}
@php
    use App\Support\Letters;
    $period = filled($v['period_from'] ?? null) || filled($v['period_to'] ?? null);
    $codes = collect(['LIN' => 'lin', 'Licence No.' => 'licence_no', 'PF Code' => 'pf_code', 'ESI Code' => 'esi_code']);
@endphp
<div class="page">
    {!! $head !!}
    <p class="center" style="margin:0"><b>M/s {{ $firmName }}</b></p>
    <p class="center" style="font-size:9.5pt">
        @foreach ($codes as $label => $key){{ $label }}: {{ $fill($v[$key] ?? '', $key) }}@unless ($loop->last) &nbsp;|&nbsp; @endunless @endforeach
    </p>

    <h1 style="margin-bottom:2px">LETTER OF APPOINTMENT</h1>
    <p class="center" style="font-size:9.5pt">Under section 6(1)(f) of the Occupational Safety, Health and Working Conditions Code, 2020 and rule 10 of the Gujarat Rules, 2025</p>
    <p class="right">Date: {{ $fill(Letters::date($v['date'] ?? null, 'numeric'), 'date') }}</p>

    <p style="margin:0">To,</p>
    <p style="margin:0">{{ $fill($v['honorific'] ?? '', 'honorific') }} {{ $fill($v['name'] ?? '', 'name') }}</p>
    <p style="white-space:pre-line">{{ $fill($v['address'] ?? '', 'address') }}</p>

    <p>You are appointed in our establishment on the terms set out below. You will be deployed for our contract work at {{ $fill($v['work_location'] ?? '', 'work_location') }} (the "Principal Employer"), under Work Order No. {{ $fill($v['work_order'] ?? '', 'work_order') }}.</p>

    <p class="subject" style="margin-bottom:4px">Part A – Particulars prescribed under rule 10</p>
    <table class="annexure">
        <tr class="band"><th style="width:8%">Sr.</th><th style="width:46%; text-align:left">Particulars</th><th style="text-align:left">Details</th></tr>
        @foreach ([
            'Name of Employee' => 'name', "Father's / Husband's Name" => 'guardian', 'Aadhar Number' => 'aadhaar',
            'Labour Identification Number (LIN) of the Establishment' => 'lin', 'Universal Account Number (UAN) / Insurance Number (ESIC)' => 'uan_esic',
            'Designation' => 'designation', 'Category of Skill (Unskilled / Semi-skilled / Skilled / Highly skilled)' => 'skill', 'Date of Joining' => 'joining_date',
            'Wages, Basic Pay and Dearness Allowance (per day / per month)' => 'wages', 'Other Allowance including accommodation, whichever is/are applicable' => 'other_allowance_text',
            'Avenue for achieving higher wages / higher position' => 'avenue', 'Applicability of Social Security: EPFO and ESIC benefits applicable' => 'social_security',
            'Health Check-Up' => 'health_checkup', 'Broad Nature of Duties to be Performed' => 'duties', 'Any Other Information' => 'other_info',
        ] as $label => $key)
            <tr>
                <td class="center">{{ $loop->iteration }}</td>
                <td>{{ $label }}</td>
                <td>{{ $fill($key === 'joining_date' ? Letters::date($v[$key] ?? null, 'numeric') : ($v[$key] ?? ''), $key) }}</td>
            </tr>
        @endforeach
    </table>

    <p class="subject" style="margin:12px 0 4px">Part B – Other terms of employment</p>
    <ol class="terms">
        <li><b>Employer:</b> You are an employee of M/s {{ $firmName }}. Your deployment at the premises of the Principal Employer does not make you an employee of the Principal Employer.</li>
        <li><b>Place of work and transfer:</b> Your present place of work is the Principal Employer's plant at {{ $fill($v['work_place'] ?? '', 'work_place') }}. You may be deployed at any other work site of the Contractor as per work requirement.</li>
        <li><b>Period:</b> Your employment is
            @if ($period || $blank)
                for the period from {{ $fill(Letters::date($v['period_from'] ?? null, 'numeric'), 'period_from') }} to {{ $fill(Letters::date($v['period_to'] ?? null, 'numeric'), 'period_to') }},
            @else
                for the duration of the above work order,
            @endif
            unless ended earlier as per clause 10.</li>
        <li><b>Working hours:</b> Normal working hours are 8 hours a day and 48 hours a week, in the shift assigned to you, with one weekly holiday.</li>
        <li><b>Payment of wages:</b> Wages will be paid on or before the 7th day of the following month by transfer to your bank account, and a wage slip will be given to you every month. Wages will not be less than the minimum rate notified by the Government.</li>
        <li><b>Leave and holidays:</b> You are entitled to leave or leave with wages and holidays as per the Code and the Rules.</li>
        <li><b>Social security:</b> Provident Fund and ESI contributions will be deducted and deposited as per law from your date of joining. Bonus, gratuity will be paid where applicable.</li>
        <li><b>Safety:</b> You must attend the safety induction, use the personal protective equipment given to you free of cost, follow all safety and plant rules of the Principal Employer, and report every accident or unsafe condition immediately.</li>
        <li><b>Identity card:</b> You will be given an identity card / gate pass, which must be worn inside the plant and returned on leaving employment.</li>
        <li><b>Termination:</b> Either party may end the employment by giving 7 days' notice or wages in lieu, subject to the applicable law.</li>
    </ol>

    <table data-keep style="width:100%; margin-top:10px; page-break-inside:avoid">
        <tr>
            <td style="vertical-align:bottom; width:60%">{!! $sign('For M/s '.$firmName, 'Signature of Employer / Owner / Manager / Authorised Person') !!}
                <p style="margin:0">Name and designation: ____________________ (Seal / Stamp)</p></td>
            <td style="vertical-align:bottom">
                <p style="margin:0">Place: ____________</p>
                <p style="margin:0">Date: ____________</p>
            </td>
        </tr>
    </table>

    <div data-keep style="margin-top:14px; border-top:1px solid #333; padding-top:8px; page-break-inside:avoid">
        <p class="center" style="margin:0 0 6px"><b>ACCEPTANCE BY WORKER</b></p>
        <p>The contents of this letter have been read over and explained to me in a language I understand. I have received a copy of this letter and I accept the appointment on the above terms.</p>
        <table style="width:100%; margin-top:28px">
            <tr><td>Signature or thumb impression of worker</td><td class="right">Date: ____________</td></tr>
            <tr><td>Name: {{ $fill($v['name'] ?? '', 'name') }}</td><td></td></tr>
        </table>
    </div>
</div>
