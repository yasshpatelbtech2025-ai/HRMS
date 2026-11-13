{{-- Gujarat Factories Rules: Form No. 13 (Rule 85), overtime register for exempted workers (the set's "Form 13 A"). --}}
@php $ot = $rows->filter(fn ($r) => $r['ot_hours'] > 0)->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r); @endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['The Gujarat Factories Rules — Form No. 13', 'h1'], ['(Rule 85)', 'sub'], ['Overtime register for exempted workers', 'sub']],
    'pairs' => [['Name of the factory', $establishment], ['For the month of', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 4], ['Normal hours of work prescribed', 2], ['Overtime worked', 3], ['', 1]],
    'columns' => [
        ['Sl. No.', 'n'], ['Sl. No. in the register of adult workers', 'sr'], ['Name of exempted worker', 'name'], ['Department', 'department'],
        ['Daily', 'daily_hours', 'num'], ['Weekly', 'weekly_hours', 'num'], ['Date', 'ot_dates'], ['Additional production for piece rate worker', null], ['Hours', 'ot_hours', 'num'],
        ['Total overtime hours', 'ot_hours', 'num', true],
    ],
    'rows' => $ot, 'empty' => __('No overtime in :month.', ['month' => $month->format('F Y')]),
])
<p class="small">Note: 1. The register is to be maintained in respect of all workers, exempted under section 64 or 65 from the provisions of section 51 and 54.
    2. This register shall be preserved for a period of years after the last entry. 3. In column 9, equivalent hours of additional production of pieces reported in column as converted according to section 59(3).</p>
