{{-- Gujarat: Form 20, register of deductions for damage or loss (Rule 78 (2) (d)); rows typed in. --}}
@php
    $columns = ['particular' => ['Particulars of damage or loss', 'text'], 'date' => ['Date of damage or loss', 'date'], 'show_cause' => ['Whether workman showed cause against deduction', 'yesno'],
        'heard_by' => ["Name of person in whose presence employee's explanation was heard", 'text'], 'amount' => ['Amount of deduction imposed', 'amount'],
        'installments' => ['No. of instalments', 'number'], 'first' => ['Date of recovery — first instalment', 'text'], 'last' => ['Last instalment', 'text'], 'remarks' => ['Remarks', 'text']];
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Register of Deductions for Damage or Loss', 'h1'], ['Form No. 20 [See rule 78 (2) (d)]', 'sub']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of principal employer', $establishment], ['Nature and location of work', $location], ['For the month of', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-entries', ['columns' => $columns, 'nil' => 'No deduction for damage or loss'])
