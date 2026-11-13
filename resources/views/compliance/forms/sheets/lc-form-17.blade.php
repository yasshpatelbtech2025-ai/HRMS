{{-- Labour code: Form 17, register of adult workers. --}}
@include('compliance.forms.sheets._lc-head', ['lines' => [['Form 17', 'h1'], ['Register of Adult Workers', 'sub']], 'showMonth' => false])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['Sr. No.', 'sr'], ['Name', 'name'], ['Date of Birth', 'dob'], ['Sex', 'gender'], ['Residential Address', 'permanent_address'], ["Father's / Husband's Name", 'father'],
    ['Date of appointment', 'doj'], ['Group (alphabet)', null], ['Nature of work', 'designation'], ['Number of relay (if shifts)', 'shift'],
    ['Adolescent if certified as adult – certificate no. & date', null], ['Number under section 68', null], ['Remarks', null],
], 'rows' => $rows, 'empty' => __('No employees for this month.')])
