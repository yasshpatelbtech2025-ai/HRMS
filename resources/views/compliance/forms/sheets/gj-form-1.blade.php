{{-- Gujarat: Form I, register of wages, overtime, fines and deductions for damage or loss: the month's payslips with the fines and damage rows typed into Form 20 / 21 / C. --}}
@php
    $date = fn ($v) => $v && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format('d-m-Y') : $v;
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(function ($r) use ($fines, $damages, $date) {
        $f = $fines[$r['employee']->id] ?? collect();
        $d = $damages[$r['employee']->id] ?? collect();

        return $r + [
            'fine_acts' => $f->map(fn ($x) => trim(($x['particular'] ?? '').' '.($date($x['date'] ?? '') ? '('.$date($x['date']).')' : '')))->filter()->implode('; '),
            'fine_amount' => $f->isNotEmpty() ? $f->sum(fn ($x) => (float) ($x['amount'] ?? 0)) : null,
            'damage_desc' => $d->pluck('particular')->filter()->implode('; '),
            'damage_amount' => $d->isNotEmpty() ? $d->sum(fn ($x) => (float) ($x['amount'] ?? 0)) : null,
        ];
    });
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form I', 'h1'], ['Register of Wages, Overtime, Fine, Deduction for Damage and Loss', 'sub']],
    'pairs' => [['Name of the Establishment', $company->establishment_name], ['Name of the Employer', $firmName], ['Name of the Owner', $owner],
        ['PAN / TAN of the Employer', $firm?->pan], ['Labour Identification Number (LIN)', $firm?->registration_no], ['Wage period', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 15], ['Earnings', 9], ['Deductions', 4], ['', 9]],
    'columns' => [
        ['Sr. No. in Employee Register', 'sr'], ['Name of the employee', 'name'], ['Department', 'department'], ['Designation', 'designation'],
        ['Duration of Payment', 'rate_per'], ['Wage Period From', fn ($r) => $month->format('d-m-Y')], ['Wage Period To', fn ($r) => $month->endOfMonth()->format('d-m-Y')],
        ['Total no. of days worked during the period', 'paid_days', 'num', true], ['Total overtime', 'ot_hours', 'num', true],
        ['Rate of wages - Basic', 'rate_basic', 'money'], ['HRA', 'rate_hra', 'money'], ['Rate of wages - D.A.', 'rate_da', 'money'],
        ['Rate of wages - Other Allowances', fn ($r) => $r['rate_conveyance'] + $r['rate_special'] + $r['rate_washing'] + $r['rate_other'], 'money'],
        ['Overtime Rate', 'ot_rate', 'money'], ['Overtime Earnings', 'overtime', 'money', true],
        ['Basic + DA', 'basic_da', 'money', true], ['HRA', 'hra', 'money', true],
        ['Reimbursement / Other Allowance', fn ($r) => $r['conveyance'] + $r['special'] + $r['washing'] + $r['other_earnings'], 'money', true],
        ['Bonus', 'bonus', 'money', true], ['Leave Wages', 'leave_wages', 'money', true], ['PH Wages', 'ph_wages', 'money', true],
        ['Gross Salary', 'gross_without_ot', 'money', true], ['Total Earnings', 'gross', 'money', true], ['Salary For PF', 'pf_wages', 'money', true],
        ['PF', 'pf', 'money', true], ['P.Tax', 'pt', 'money', true], ['Other (ESIC, LWF, advance, others)', fn ($r) => $r['esi'] + $r['lwf'] + $r['tds'] + $r['advance'] + $r['other_deductions'], 'money', true],
        ['Total Deduction', 'total_deductions', 'money', true],
        ['Nature of acts / omissions for which fine imposed (with date)', 'fine_acts'], ['Amount of fine imposed', 'fine_amount', 'money', true],
        ['Damage or loss caused (description)', 'damage_desc'], ['Amount of deduction from wages (damage / loss)', 'damage_amount', 'money', true],
        ['Total deduction Amount', 'total_deductions', 'money', true], ['Total Amount of wages paid', 'net', 'money', true], ['Date of Payment', 'paid_on'],
        ['Signature', null], ['Remarks', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
