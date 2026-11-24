{{--
    Gujarat: Form B, wage register, as FORM_B-_WAGE_REGISTER.xlsx: per worker the days (worked, PH, paid leave,
    paid), earnings (Basic + DA, HRA, conveyance with the other allowances, bonus, leave, OT / PH / arrears, total =
    the payslip's gross), deductions (PF, ESIC, society, income tax, LWF, PT, recoveries, total), net, the
    employer's share (PF and welfare fund) and the payment, from the month's payslips.
--}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(function ($r) {
        $other = round((float) $r['overtime'] + (float) $r['ph_wages'] + (float) $r['arrears'], 2);

        return $r + [
            'fb_worked' => $r['present'],
            'fb_conv' => round((float) $r['conveyance'] + (float) $r['special'] + (float) $r['washing'] + (float) $r['other_earnings'] - (float) $r['arrears'], 2),
            'fb_other' => $other,
            'fb_recoveries' => round((float) $r['advance'] + (float) $r['other_deductions'], 2),
            'fb_employer' => round((float) $r['employer_pf'] + (float) $r['employer_pf_admin'] + (float) $r['employer_lwf'], 2),
            'fb_receipt' => $r['account'] ? 'A/c '.$r['account'] : '',
        ];
    });
    $period = $rows->isNotEmpty() && $rows->every(fn ($r) => $r['rate_per'] === 'Daily') ? 'Daily' : 'Monthly';
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['FORM B', 'h1'], ['FORMAT FOR WAGE REGISTER', 'sub']],
    'pairs' => [
        ['Name of the Establishment', $firmName], ['Name of Owner', $owner],
        ['LIN', $firm?->registration_no], ['Principal Employer / Site', $establishment],
        ['Wage period', 'From '.($first ?? $month)->format('d-m-Y').' To '.($last ?? $month->endOfMonth())->format('d-m-Y').' (Monthly / Fortnightly / Weekly / Daily / Piece Rated) : '.$period],
        ['MONTH', strtoupper($month->format('F Y'))],
    ],
])
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 9], ['Earnings', 7], ['Deduction', 8], ['', 5]],
    'columns' => [
        ['Empl Code', 'code'], ['Name', 'name'], ['Gender', 'gender'], ['Category', 'designation'], ['Rate of Wage', 'rate_total', 'money'],
        ['No. of Days worked', 'fb_worked', 'num', true], ['PH', 'ph_days', 'num', true], ['Paid Leave', 'leave', 'num', true], ['Paid Days', 'paid_days', 'num', true],
        ['Basic+DA', 'basic_da', 'money', true], ['HRA', 'hra', 'money', true], ['Conv', 'fb_conv', 'money', true], ['Bonus', 'bonus', 'money', true],
        ['Leave', 'leave_wages', 'money', true], ['OT / PH Wages / Arrears', 'fb_other', 'money', true], ['Total', 'gross', 'money', true],
        ['PF', 'pf', 'money', true], ['ESIC', 'esi', 'money', true], ['Society', null], ['Income Tax', 'tds', 'money', true], ['LWF', 'lwf', 'money', true],
        ['P.Tax', 'pt', 'money', true], ['Recoveries', 'fb_recoveries', 'money', true], ['Total', 'total_deductions', 'money', true],
        ['Net Payment', 'net', 'money', true], ['Employer Share PF / Welfare Fund', 'fb_employer', 'money', true],
        ['Receipt by Employee / Bank Transaction ID', 'fb_receipt'], ['Date of Payment', 'paid_on'], ['Remarks', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
