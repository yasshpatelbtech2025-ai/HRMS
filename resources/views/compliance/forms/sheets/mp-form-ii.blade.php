{{-- MP: Form II (Rule 22 (4)), register of deductions for damage or loss; rows typed in (shared with the Gujarat Form 20). --}}
@php
    $columns = ['particular' => ['Particulars of damage or loss', 'text'], 'date' => ['Date of damage or loss', 'date'], 'show_cause' => ['Whether workman showed cause against deduction', 'yesno'],
        'heard_by' => ['Name of person in whose presence explanation was heard', 'text'], 'amount' => ['Amount of deduction imposed', 'amount'],
        'installments' => ['No. of instalments', 'number'], 'first' => ['First instalment', 'text'], 'last' => ['Second / last instalment', 'text'], 'remarks' => ['Remark', 'text']];
@endphp
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form II', 'rule' => '[See Rule 22 (4)]', 'heading' => 'Register of Deduction for Damage or Loss'])
@include('compliance.forms.sheets._state-entries', ['columns' => $columns, 'nil' => 'No deduction for damage or loss', 'withCode' => true])
