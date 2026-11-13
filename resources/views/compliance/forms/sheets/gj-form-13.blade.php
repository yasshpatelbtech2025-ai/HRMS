{{-- Gujarat: Form XIII, register of workmen employed by contractor (Rule 75). --}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form XIII', 'sub'], ['[Rule 75]', 'sub'], ['Register of Workmen Employed by Contractor', 'h1']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of establishment in/under which contract is carried on', $establishment],
        ['Nature and location of work', $location], ['Name and address of principal employer', $establishment]],
])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['Sl. No.', 'sr'], ['Name and surname of workman', 'name'], ['DOB', 'dob'], ['Sex', 'gender'], ['Nature of employment / Designation', 'designation'],
    ['Date of commencement of employment', 'doj'], ['Signature or thumb impression of workman', null], ['Date / Reasons for termination', 'dol'], ['Remarks', null],
], 'rows' => $rows, 'empty' => __('No employees yet.')])
