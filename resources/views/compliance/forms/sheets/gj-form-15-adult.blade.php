{{-- Gujarat Factories Rules: Form No. 15, register of adult workers (Rule 88). --}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form No. 15', 'sub'], ['(Prescribed under rule 88)', 'sub'], ['Register of Adult Workers', 'h1']],
    'pairs' => [['Name of the factory', $establishment], ['For the month of', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['S.No.', 'sr'], ['Name', 'name'], ['Date of Birth', 'dob'], ['Sex', 'gender'], ['Residential address', 'present_address'], ["Father's / Husband's name", 'father'],
    ['Date of appointment', 'doj'], ['Group to which worker belongs (alphabet assigned)', null], ['Nature of work', 'designation'], ['Number of relay if working in shifts', 'shift'],
    ['Adolescent if certified as adults (number & date of certificate of fitness)', null], ['Number under section 68', null], ['Remarks', null],
], 'rows' => $rows, 'empty' => __('No employees for this month.')])
