{{-- MP: Form XIII (Rule 73), register of workmen employed by contractor (everyone, including those who left). --}}
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form XIII', 'rule' => '[See Rule 73]', 'heading' => 'Register of Workman Employed by Contractor', 'showMonth' => false])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['S.No', 'sr'], ['Name and Surname of Workmen', 'name'], ['Age and sex', fn ($r) => trim(($r['age'] ?? '').' / '.($r['sex'] ?? ''), ' /')],
        ['Father / Husband Name', 'father'], ['Nature of Employment / Designation', 'designation'], ['Permanent Address of Workman', 'permanent_address'],
        ['Present Address', 'present_address'], ['Date of Commencement of employment', 'doj'], ['Date of termination of employment', 'dol'],
        ['Signature or Thumb impression of workmen', null], ['Remark', null],
    ],
    'rows' => $rows,
    'empty' => __('No employees yet.'),
])
