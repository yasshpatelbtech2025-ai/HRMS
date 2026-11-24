{{-- Form XV (Rule 77), service certificate for the employee picked; the Gujarat and MP sets share it. --}}
@php
    $e = $employee;
    // Rate of wage: one day's gross as per the salary structure (each gross element per day, monthly ÷ 26),
    // or the daily rate of a daily-rated employee without a breakdown.
    $rate = round((float) $e->salaryElements->whereIn('element', config('employee.gross_salary_elements'))->sum(fn ($x) => (float) $x->daily), 2)
        ?: (float) $e->daily_rate;
@endphp
<h1>Form XV</h1>
<p class="sub">(See rule 77)</p>
<p class="sub">Service Certificate</p>
<table class="info">
    @foreach ([
        'Name and address of contractor' => $contractor, 'Name and address of establishment in/under which contract is carried on' => $establishment,
        'Nature and location of work' => $location, 'Name and address of principal employer' => $establishment,
        'Name and address of the workman' => trim(($e->full_name ?? '').($e->exists ? ', '.\App\Services\Compliance\ComplianceForms::residence($e) : ''), ', '),
        'Age or date of birth' => $e->date_of_birth?->format('d-m-Y'), 'Identification marks' => '', "Father's / Husband's name" => $e->exists ? \App\Services\Compliance\ComplianceForms::guardian($e) : '',
    ] as $label => $value)
        <tr><td class="label">{{ $label }}</td><td class="sep">:</td><td>{{ $value }}</td></tr>
    @endforeach
</table>
<table class="reg">
    <tr><th rowspan="2">Sr. No.</th><th colspan="2">Total period for which employed</th><th rowspan="2">Nature of work done</th><th rowspan="2">Rate of wage (with particulars of unit in case of piece work)</th><th rowspan="2">Remarks</th></tr>
    <tr><th>From</th><th>To</th></tr>
    <tr class="colno"><td>1</td><td>2</td><td>3</td><td>4</td><td>5</td><td>6</td></tr>
    <tr><td>1</td><td>{{ $e->date_of_joining?->format('d-m-Y') }}</td><td>{{ $e->separation_date?->format('d-m-Y') ?? ($e->exists ? 'Till date' : '') }}</td>
        <td>{{ $e->position?->name }}</td><td>{{ $rate ? number_format($rate, 2).' per day' : '' }}</td><td></td></tr>
</table>
<p style="margin-top: 40px; text-align: right;"><strong>Signature of Contractor</strong></p>
