{{-- Gujarat: Form 6, ESIC register of employees (Regulation 32 (1)): employees covered by ESI in the month, with the contribution period's totals so far. --}}
@php
    $insured = $rows->filter(fn ($r) => ($r['esi'] ?? 0) > 0 || filled($r['esic']))->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r + [
        'period' => $periodTotals[$r['employee']->id] ?? ['days' => null, 'wages' => null, 'share' => null],
        'daily' => ($r['esi_wages'] ?? 0) > 0 && $r['paid_days'] > 0 ? round($r['esi_wages'] / $r['paid_days'], 2) : null,
        'appointed' => $r['employee']->date_of_joining && $r['employee']->date_of_joining->gte($periodStart) ? $r['doj'] : '',
    ]);
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form - 6', 'h1'], ['Register of Employees (Regulation 32 (1) of ESIC Regulation 1950)', 'sub']],
    'pairs' => [['Name of the Factory / Establishment', $firmName.' — '.$company->establishment_name], ['ESI Code No.', ''], ['ESI Local Office', ''],
        ['Contribution period', $periodStart->format('F Y').' to '.$periodStart->addMonths(5)->format('F Y').' (month: '.$month->format('F Y').')']],
])
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 8], ['Month - '.$month->format('F Y'), 3], ['Contribution period so far', 3], ['', 1]],
    'columns' => [
        ['Serial Number', 'n'], ['Employee Id', 'code'], ['Insurance Number', 'esic'], ['Name of insured person', 'name'], ['Name of dispensary to which attached', null],
        ['Occupation', 'designation'], ['Dept. and Shift, if any', fn ($r) => trim(($r['department'] ?? '').($r['shift'] ? ' / '.$r['shift'] : ''), ' /')],
        ['If appointed during the contribution period, date of appointment', 'appointed'],
        ['No. of days for which wages paid / payable', 'paid_days', 'num', true], ['Total amount of wages paid / payable', 'esi_wages', 'money', true], ["Employees' share of contribution", 'esi', 'money', true],
        ['Total no. of days for which wages paid / payable', fn ($r) => $r['period']['days'], 'num', true], ['Total amount of wages paid / payable', fn ($r) => $r['period']['wages'], 'money', true],
        ["Total employees' share of contribution (Rs)", fn ($r) => $r['period']['share'], 'money', true],
        ['Daily wages', 'daily', 'money'],
    ],
    'rows' => $insured,
    'empty' => __('No employee is covered by ESI in :month.', ['month' => $month->format('F Y')]),
])
