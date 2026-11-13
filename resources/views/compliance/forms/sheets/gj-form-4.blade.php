{{-- Gujarat: Form IV, employee register (one row per employee of the month). --}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form IV', 'h1'], ['Employee Register', 'sub']],
    'pairs' => [['Name of the Employer', $firmName], ['Name of the Establishment', $company->establishment_name.($address ? ', '.$address : '')],
        ['PAN / TAN of the Employer', $firm?->pan], ['Name of the Owner', $owner], ['Labour Identification Number (LIN)', $firm?->registration_no], ['Month', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['Sl. No.', 'sr'], ['Employee Code', 'code'], ['Name', 'first'], ['Surname', 'surname'], ['Gender', 'gender'], ["Father's / Spouse Name", 'father'],
        ['Date of Birth', 'dob'], ['Nationality', 'nationality'], ['Education Level', 'education'], ['Date of Joining', 'doj'], ['Designation', 'designation'],
        ['Type of Employment', 'employment_type'], ['Category* (HS/S/SS/US)', null], ['Mobile No.', 'mobile'], ['UAN', 'uan'], ['PAN', 'pan'], ['ESIC IP No.', 'esic'],
        ['AADHAAR No.', 'aadhar'], ['Bank A/c Number', 'account'], ['Bank', 'bank'], ['Bank Branch (IFSC)', 'ifsc'], ['Present Address', 'present_address'],
        ['Permanent Address', 'permanent_address'], ['Service Book No.', null], ['Date of Exit', 'dol'], ['Reason for Exit', null], ['Mark of Identification', null],
        ['Photo', null], ['Specimen Signature / Thumb Impression', null], ['Remarks', null],
    ],
    'rows' => $rows,
    'empty' => __('No employees for this month.'),
])
<p class="small">* Highly Skilled / Skilled / Semi-skilled / Unskilled. Specimen signature not required when the employee register is maintained electronically.</p>
