{{-- TOESL: Wages Sheet (TOESL Wage sheet.xlsx): the month's payslips with the fixed rates, earnings, deductions and employer share.
     Employer PF is the full 13% of Basic + DA: EPS + EPF (12%) plus the admin & EDLI charge (1%), as on the Excel sheet. --}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r);
    $from = $month->startOfMonth()->format('d-m-Y');
    $to = $month->endOfMonth()->format('d-m-Y');
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Wages Sheet', 'h1']],
    'pairs' => [
        ['Name of Establishment', $firmName], ['Name of owner', $owner],
        ['LIN', $firm?->registration_no], ['Wage Period', "From {$from} To {$to} (Monthly)"],
        ['Name of Sub Contractor', ''], ['Total Month Days', isset($dates) ? $dates->count() : $month->daysInMonth],
        ['Site Name', $company->establishment_name], ['Overtime', 'Double Rate of wages'],
    ],
])
<table class="reg" style="width: auto; margin-bottom: 8px;">
    <tr><th colspan="5">Rate of minimum Wage and since the Date - From {{ $from }} To {{ $to }}</th></tr>
    <tr><th>Site Name</th><th>Highly Skilled</th><th>Skilled</th><th>Semi - Skilled</th><th>Un - Skilled</th></tr>
    <tr><td>Minimum Basic + DA</td><td></td><td></td><td></td><td></td></tr>
</table>
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 11], ['Fixed', 3], ['Earnings', 8], ['Deduction', 8], ['', 1], ['Employer Share', 3], ['', 3]],
    'columns' => [
        ['Sr. No', 'n'], ['Sr. No. in Employee register', 'sr'], ['Name', 'name'], ['Employe ID No', 'code'], ['Designation', 'designation'],
        ['Catagory (SK/SSK/USK)', null], ['Minimum Wages rate per month', fn ($r) => (float) ($r['employee']->position?->minimum_wage ?? 0) ?: '', 'money'],
        ['No. of Paid Days', 'paid_days', 'num', true], ['OT Hrs worked', 'ot_hours', 'num', true], ['PH Working Hours', null],
        ['Actual Earned Minimum Wages', 'basic_da', 'money', true],
        ['Basic + DA', 'rate_basic_da', 'money'], ['HRA', 'rate_hra', 'money'], ['Conveyance', 'rate_conveyance', 'money'],
        ['Basic + DA', 'basic_da', 'money', true], ['HRA', 'hra', 'money', true], ['Conveyance', 'conveyance', 'money', true], ['Payment Overtime', 'overtime', 'money', true],
        ['PH Wages', 'ph_wages', 'money', true], ['Advance Statutory Bonus', 'bonus', 'money', true], ['Arrears', 'arrears', 'money', true], ['Gross Amount', 'gross', 'money', true],
        ['PF', 'pf', 'money', true], ['ESIC', 'esi', 'money', true], ['Society', null], ['P tax', 'pt', 'money', true], ['LWF', 'lwf', 'money', true],
        ['Other (Ex. Canteen)', 'other_deductions', 'money', true], ['Recov. Adv.', 'advance', 'money', true], ['Total Deduction', 'total_deductions', 'money', true],
        ['Net Payment', 'net', 'money', true],
        ['PF', fn ($r) => $r['payslip'] ? round((float) $r['employer_pf'] + (float) $r['employer_pf_admin'], 2) : '', 'money', true], ['ESIC', 'employer_esi', 'money', true], ['Welfare Fund', 'employer_lwf', 'money', true],
        ['Receipt by Employee / Bank Transaction ID', fn ($r) => $r['account'] ? 'A/c '.$r['account'] : ''], ['Date of Payment', 'paid_on'], ['Remarks', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
