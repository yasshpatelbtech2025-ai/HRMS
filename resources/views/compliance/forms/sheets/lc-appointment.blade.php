{{-- Labour code: appointment letter (items 1–15) for the employee picked, from their profile and salary structure. --}}
@php
    $e = $employee;
    $daily = $e->pay_frequency === 'daily';
    $per = $daily ? ' per day' : ' per month';
    $amount = fn (string ...$keys) => (float) $e->salaryElements->whereIn('element', $keys)->sum(fn ($x) => (float) $x->{$daily ? 'daily' : 'monthly'});
    $basic = $amount('basic') ?: ($daily ? (float) $e->daily_rate : 0);
    $da = $amount('da');
    $other = $e->salaryElements->whereIn('element', config('employee.gross_salary_elements'))->whereNotIn('element', ['basic', 'da'])
        ->map(fn ($x) => \Illuminate\Support\Str::headline($x->element).' '.number_format((float) $x->{$daily ? 'daily' : 'monthly'}, 2))->implode(', ');
    $money = fn ($v) => number_format($v, 2).$per;
@endphp
<div class="cert">
    <h1>Appointment Letter</h1>
    <p class="sub">{{ $firmName }}</p>
    <p class="sub" style="font-weight: 400;">{{ $firmAddress }}</p>
    <table class="reg" style="margin-top: 16px;">
        @foreach ([
            'Name of Employee' => $e->full_name, "Father's / Husband's Name" => $e->exists ? \App\Services\Compliance\ComplianceForms::guardian($e) : '',
            'Aadhaar Number' => $e->aadhar_card_no, 'Labour Identification Number (LIN) of the Establishment' => $firm?->registration_no,
            'Universal Account Number (UAN) / Insurance Number (ESIC)' => trim(($e->uan_code ?? '').($e->ip_number ? ' / '.$e->ip_number : ''), ' /'),
            'Designation' => $e->position?->name, 'Category of Skill' => '', 'Date of Joining' => $e->date_of_joining?->format('d-m-Y'),
            'Wages, Basic Pay and Dearness Allowance' => $e->exists ? 'Basic '.$money($basic).($da ? ', DA '.$money($da) : '') : '',
            'Other Allowance including accommodation whichever is/are applicable' => $other ?: ($e->exists ? 'Nil' : ''),
            'Avenue for achieving higher wages / higher position' => '', 'Applicability of Social Security EPFO and ESIC benefits' => $e->exists ? collect([$e->uan_code ? 'EPFO' : null, $e->ip_number ? 'ESIC' : null])->filter()->implode(' and ') ?: 'As per eligibility' : '',
            'Health Check-Up' => '', 'Broad Nature of Duties to be Performed' => $e->position?->name, 'Any Other Information' => '',
        ] as $label => $value)
            <tr><td class="num" style="width: 6%;">{{ $loop->iteration }}</td><td style="text-align: left; width: 44%;">{{ $label }}</td><td style="text-align: left;"><strong>{{ $value }}</strong></td></tr>
        @endforeach
    </table>
    <p>Date: {{ $e->date_of_joining?->format('d-m-Y') }}</p>
    <p>Place: {{ $firm?->district }}</p>
    <p style="margin-top: 48px; text-align: right;"><strong>Signature of Employer / Owner / Manager / Authorised Person</strong><br>Seal / Stamp of the Establishment</p>
</div>
