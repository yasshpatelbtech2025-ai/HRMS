{{-- Labour code: Form 20, leave card: the year's leave of each worker on one line (the same figures as Form 19). --}}
@php
    $cards = $rows->values()->map(fn ($r) => $r + [
        'due' => $leave[$r['employee']->id]['earned'], 'from' => $leave[$r['employee']->id]['from']?->format('d-m-Y'), 'to' => $leave[$r['employee']->id]['to']?->format('d-m-Y'),
        'availed' => $leave[$r['employee']->id]['enjoyed'], 'balance' => $leave[$r['employee']->id]['balance'], 'worked' => $leave[$r['employee']->id]['worked'],
    ]);
@endphp
<h1>Form 20 – Leave Card</h1>
<p class="sub" style="font-weight: 400;">[Shall be the same as "Register of Leave with Wages" (Form No. 19) but made out separately for each worker on a thick card sheet.]</p>
<p class="sub">{{ $firmName }} — {{ $company->establishment_name }} — Calendar year {{ $year }}</p>
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['Reference ID', 'code'], ['Worker Name', 'name'], ['Department', 'department'], ['Designation', 'designation'], ['Calendar year', fn ($r) => $year],
    ['Days worked', 'worked', 'num', true], ['Leave due (earned)', 'due', 'num', true], ['Period From', 'from'], ['Period To', 'to'],
    ['No. of days of leave availed', 'availed', 'num', true], ['Balance', 'balance', 'num', true], ['Remarks', null],
], 'rows' => $cards, 'empty' => __('No employees for this year.')])
