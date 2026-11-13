{{-- Gujarat: Form 21, register of fines (Rule 78 (2) (d)); rows typed in. --}}
@php
    $columns = ['particular' => ['Act / omission for which fine imposed', 'text'], 'date' => ['Date of offence', 'date'], 'show_cause' => ['Whether workman showed cause against fine', 'yesno'],
        'heard_by' => ["Name of person in whose presence employee's explanation was heard", 'text'], 'wages' => ['Wage periods & wages payable', 'text'],
        'amount' => ['Amount of fine imposed', 'amount'], 'recovered' => ['Date on which fine realised', 'date'], 'remarks' => ['Remarks', 'text']];
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Register of Fines', 'h1'], ['Form No. 21 [See rule 78 (2) (d)]', 'sub']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of principal employer', $establishment], ['Nature and location of work', $location], ['For the month of', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-entries', ['columns' => $columns, 'nil' => 'No fines'])
