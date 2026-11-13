{{-- Labour code: Form 27, experience certificate of a contract employee (items 1–18) for the employee picked. --}}
@php
    $e = $employee;
    $owner1 = collect($firm?->owners ?? [])->firstWhere('is_primary', true) ?? collect($firm?->owners ?? [])->first();
@endphp
<div class="cert">
    <h1>Form 27</h1>
    <p class="sub">Experience Certificate of Contract Employee</p>
    <table class="reg" style="margin-top: 16px;">
        @foreach ([
            'Contractor / Employer Name' => trim($firmName.($firmAddress ? ', '.$firmAddress : '')), 'LIN / PAN' => trim(($firm?->registration_no ?? '').($firm?->pan ? ' / '.$firm->pan : ''), ' /'),
            'Email' => $owner1['email'] ?? '', 'Mobile' => $owner1['mobile'] ?? '', 'Nature & Location of work' => $location,
            'Principal Employer Name' => $establishment, 'Principal Employer LIN / PAN' => '', 'Principal Employer Email' => '', 'Principal Employer Mobile' => '',
            'Worker Name' => $e->full_name, 'UAN / Aadhaar' => trim(($e->uan_code ?? '').($e->aadhar_card_no ? ' / '.$e->aadhar_card_no : ''), ' /'),
            'Worker Mobile' => $e->phone, 'Employee Register Serial No.' => $e->employee_code, 'BoCW beneficiary – Reg. No. & Board name' => '',
            'Period of employment – From' => $e->date_of_joining?->format('d-m-Y'), 'Period of employment – To' => $e->separation_date?->format('d-m-Y') ?? ($e->exists ? 'Till date' : ''),
            'Designation' => $e->position?->name, 'Seal & Signature of Contractor' => '',
        ] as $label => $value)
            <tr><td class="num" style="width: 6%;">{{ $loop->iteration }}</td><td style="text-align: left; width: 40%;">{{ $label }}</td><td style="text-align: left;"><strong>{{ $value }}</strong></td></tr>
        @endforeach
    </table>
</div>
