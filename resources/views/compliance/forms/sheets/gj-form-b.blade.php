{{-- Gujarat: Form B, wage register: the month's payslips with the minimum-wage rates above. --}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(fn ($r, $i) => ['n' => $i + 1] + $r);
    $positions = $rows->pluck('employee.position')->filter()->unique('id')->filter(fn ($p) => (float) $p->minimum_wage > 0);
@endphp
@include('compliance.forms.sheets._gj-head', ['lines' => [['Form B', 'h1'], ['Wage Register', 'sub']], 'periodLabel' => 'Wage Period'])
@if ($positions->isNotEmpty())
    <table class="reg" style="width: auto;">
        <tr><th>Rate of minimum wage</th>@foreach ($positions as $p)<th>{{ $p->name }}</th>@endforeach</tr>
        <tr><td>Minimum Basic + DA</td>@foreach ($positions as $p)<td class="money">{{ number_format((float) $p->minimum_wage, 2) }}</td>@endforeach</tr>
        <tr><td>Overtime</td>@foreach ($positions as $p)<td>Double rate of minimum wages</td>@endforeach</tr>
    </table>
@endif
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 7], ['Earnings', 11], ['Deductions', 8], ['', 1], ['Employer Share', 3], ['', 3]],
    'columns' => [
        ['Sr. No.', 'n'], ['Sr. No. in Employee Register', 'sr'], ['Name of workman', 'name'], ['Designation', 'designation'],
        ['Rate of Wage', 'rate_total', 'money'], ['No. of Days Worked', 'paid_days', 'num', true], ['Overtime hours worked', 'ot_hours', 'num', true],
        ['Basic', 'basic', 'money', true], ['Special Basic', null], ['DA', 'da', 'money', true], ['HRA', 'hra', 'money', true],
        ['Special Allowance', 'special', 'money', true], ['Other Allowances', fn ($r) => $r['conveyance'] + $r['washing'] + $r['other_earnings'], 'money', true],
        ['Bonus @ 8.33%', 'bonus', 'money', true], ['Leave', 'leave_wages', 'money', true], ['PH Wages', 'ph_wages', 'money', true], ['Total', 'gross_without_ot', 'money', true], ['OT Amount', 'overtime', 'money', true],
        ['PF', 'pf', 'money', true], ['ESIC', 'esi', 'money', true], ['PT', 'pt', 'money', true], ['LWF', 'lwf', 'money', true], ['Income tax', 'tds', 'money', true],
        ['Advance Deduction', 'advance', 'money', true], ['Other Deductions', 'other_deductions', 'money', true], ['Total Deductions', 'total_deductions', 'money', true],
        ['Net Payment', 'net', 'money', true],
        ['PF', 'employer_pf', 'money', true], ['ESIC', 'employer_esi', 'money', true], ['Welfare Fund', 'employer_lwf', 'money', true],
        ['Receipt by Employee / Bank Transaction ID / Cheque No.', fn ($r) => $r['account'] ? 'A/c '.$r['account'] : ''], ['Date of Payment', 'paid_on'], ['Remarks', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
