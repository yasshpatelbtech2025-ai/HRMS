{{-- Gujarat: Form 23, register of overtime (Rule 78 (2) (e)): employees who worked overtime in the month. --}}
@php $ot = $rows->filter(fn ($r) => $r['ot_hours'] > 0)->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r); @endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Register of Overtime', 'h1'], ['Form No. 23 [See rule 78 (2) (e)]', 'sub']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of establishment in/under which contract is carried on', $establishment],
        ['Nature and location of work', $location], ['Name and address of principal employer', $establishment]],
])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['SR. No.', 'n'], ['Name of workman', 'name'], ["Father's / husband's name", 'father'], ['Sex', 'sex'], ['Designation / nature of employment', 'designation'],
    ['Dates on which overtime worked (hours)', 'ot_dates'], ['Total overtime worked or production in case of piece-rated', 'ot_hours', 'num', true],
    ['Normal rate of wages (per hour)', 'ot_normal_rate', 'money'], ['Overtime rate of wages (per hour)', 'ot_rate', 'money'], ['Overtime earnings', 'overtime', 'money', true],
    ['Date on which overtime wages paid', 'paid_on'], ['Remarks', null],
], 'rows' => $ot, 'empty' => 'Overtime — NIL — for the month of '.$month->format('F Y')])
<p>Overtime — {{ number_format((float) $ot->sum('overtime'), 2) }} — for the month of {{ $month->format('F Y') }}</p>
