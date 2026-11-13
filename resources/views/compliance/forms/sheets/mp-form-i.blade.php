{{-- MP: Form I (Rule 22 (4)), register of fines; rows typed in (shared with the Gujarat Form 21). --}}
@php
    $columns = ['particular' => ['Act / Omission for which fine imposed', 'text'], 'date' => ['Date of offence', 'date'], 'show_cause' => ['Whether workman showed cause against fine', 'yesno'],
        'heard_by' => ["Name of person in whose presence employee's explanation was heard", 'text'], 'wages' => ['Wage period and wages payable', 'text'],
        'amount' => ['Amount of fine imposed', 'amount'], 'recovered' => ['Date on which fine realised', 'date'], 'remarks' => ['Remark', 'text']];
@endphp
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form I', 'rule' => '[See Rule 22 (4)]', 'heading' => 'Register of Fine'])
@include('compliance.forms.sheets._state-entries', ['columns' => $columns, 'nil' => 'No fines', 'withCode' => true])
