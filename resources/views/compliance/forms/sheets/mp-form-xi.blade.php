{{-- MP: Form XI (Rule 29 (1)), register of wages: the month's payslips. --}}
@php $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r); @endphp
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form XI', 'rule' => '[See Rule 29 (1)]', 'heading' => 'Register of Wages'])
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 9], ['Amount of wages earned', 8], ['Deductions, if any (indicate nature)', 5], ['', 4]],
    'columns' => [
        ['Sl. No.', 'n'], ['Emp. ID', 'code'], ['Name of Workman', 'name'], ['Father Name', 'father'], ['Date of Birth', 'dob'], ['Date of Joining', 'doj'],
        ['No. of days worked', 'paid_days', 'num', true], ['Units of work done / Category', 'designation'], ['Daily rate of wages / piece rate / monthly', fn ($r) => number_format($r['rate_total'], 2).' ('.$r['rate_per'].')'],
        ['Basic wages', 'basic_da', 'money', true], ['Other', fn ($r) => $r['special'] + $r['washing'] + $r['leave_wages'] + $r['ph_wages'] + $r['other_earnings'], 'money', true],
        ['Conveyance', 'conveyance', 'money', true], ['HRA', 'hra', 'money', true], ['Overtime', 'overtime', 'money', true], ['PF Wages', 'pf_wages', 'money', true],
        ['Bonus @ 8.33', 'bonus', 'money', true], ['Total', 'gross', 'money', true],
        ['PF', 'pf', 'money', true], ['ESI', 'esi', 'money', true], ['P Tax', 'pt', 'money', true], ['LWF', 'lwf', 'money', true],
        ['Other Deductions if any (indicate nature)', fn ($r) => $r['tds'] + $r['advance'] + $r['other_deductions'], 'money', true],
        ['Total Deductions', 'total_deductions', 'money', true], ['Net amount paid', 'net', 'money', true],
        ['Signature / Thumb impression of workman', null], ['Initial of contractor or his representative', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
