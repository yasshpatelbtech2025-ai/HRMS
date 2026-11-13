{{-- Gujarat: Form B PH, wage register for public holidays: each employee's PH days and the PH wages paid for them. --}}
@php
    $ph = $rows->filter(fn ($r) => $r['payslip'] && ($r['ph_days'] > 0 || $r['ph_wages'] > 0))->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r);
@endphp
@include('compliance.forms.sheets._gj-head', ['lines' => [['Form B PH', 'h1'], ['PH Wage Register', 'sub']], 'periodLabel' => 'Wage Period'])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['Sr. No.', 'n'], ['Sr. No. in Employee Register', 'sr'], ['Name of workman', 'name'], ['Designation', 'designation'],
        ['Rate Of Wage', 'rate_total', 'money'], ['No. of PH Days', 'ph_days', 'num', true], ['PH Wages', 'ph_wages', 'money', true],
        ['Total', 'ph_wages', 'money', true], ['Net Payment', 'ph_wages', 'money', true],
        ['Receipt by Employee / Bank Transaction ID / Cheque No.', fn ($r) => $r['account'] ? 'A/c '.$r['account'] : ''], ['Date Of Payment', 'paid_on'], ['Remarks', null],
    ],
    'rows' => $ph,
    'empty' => 'Public holiday wages — NIL — for the month of '.$month->format('F Y'),
])
