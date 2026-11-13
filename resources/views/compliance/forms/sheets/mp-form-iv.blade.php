{{-- MP: Form IV (Rule 27 (2)), register of overtime: every employee of the month, "Nil" where no overtime was worked. --}}
@php
    $nil = fn ($r, $v) => $r['ot_hours'] > 0 ? $v : 'Nil';
    $list = $rows->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r + [
        'normal_hours' => $r['daily_hours'], 'normal_earning' => $r['gross_without_ot'],
    ]);
@endphp
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form IV', 'rule' => '[See Rule 27 (2)]', 'heading' => 'Register of Overtime'])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['S.No', 'n'], ['Emp. ID', 'code'], ['Name of Workmen', 'name'], ['Father Name', 'father'], ['Sex', 'gender'], ['Designation', 'designation'],
        ['Date overtime worked', fn ($r) => $nil($r, $r['ot_dates'])], ['Wages of overtime', fn ($r) => $nil($r, number_format((float) $r['overtime'], 2))],
        ['Total Overtime Worked (hours)', fn ($r) => $nil($r, $r['ot_hours'] + 0)], ['Normal Hours', fn ($r) => $nil($r, $r['normal_hours'] + 0)],
        ['Normal Rates (per hour)', fn ($r) => $nil($r, number_format($r['ot_normal_rate'], 2))], ['Overtime rates (per hour)', fn ($r) => $nil($r, number_format($r['ot_rate'], 2))],
        ['Normal Earning', fn ($r) => $nil($r, $r['normal_earning'] !== null ? number_format($r['normal_earning'], 2) : '')],
        ['Overtime earning', fn ($r) => $nil($r, number_format((float) $r['overtime'], 2))], ['Date on which overtime payment made', fn ($r) => $nil($r, $r['paid_on'])],
    ],
    'rows' => $list,
    'empty' => __('No employees for this month.'),
])
