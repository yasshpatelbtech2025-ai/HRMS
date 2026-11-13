{{--
    Labour code wage register (Form 1, and Form 13 with its attendance column): the month's payslips with
    the fines and damage rows typed into Form 20 / 21 / C, "NIL" where there are none.
    Expects: $lines, $attendance (bool: Form 13 adds an attendance column and joins designation / department).
--}}
@php
    $date = fn ($v) => $v && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format('d-m-Y') : $v;
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values()->map(function ($r, $i) use ($fines, $damages, $date) {
        $f = $fines[$r['employee']->id] ?? collect();
        $d = $damages[$r['employee']->id] ?? collect();

        return $r + [
            'n' => $i + 1,
            'fine_acts' => $f->map(fn ($x) => trim(($x['particular'] ?? '').' '.($date($x['date'] ?? '') ? '('.$date($x['date']).')' : '')))->filter()->implode('; ') ?: 'NIL',
            'fine_amount' => $f->isNotEmpty() ? number_format($f->sum(fn ($x) => (float) ($x['amount'] ?? 0)), 2) : 'NIL',
            'damage_desc' => $d->pluck('particular')->filter()->implode('; ') ?: 'NIL',
            'damage_amount' => $d->sum(fn ($x) => (float) ($x['amount'] ?? 0)),
        ];
    });
    $job = $attendance
        ? [['Designation / Department', fn ($r) => trim($r['designation'].($r['department'] ? ' / '.$r['department'] : ''), ' /')]]
        : [['Department', 'department'], ['Designation', 'designation']];
@endphp
@include('compliance.forms.sheets._lc-head', ['lines' => $lines])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['Sr No.', 'n'], ['Sr. No. in Employee Register (Emp. Code)', 'code'], ['Name of the employee', 'name'], ...$job,
        ['Duration of Payment (Monthly / Fortnightly / Weekly / Daily / Piece-rated)', 'rate_per'],
        ['Wage Period From', fn ($r) => $month->format('d-m-Y')], ['Wage Period To', fn ($r) => $month->endOfMonth()->format('d-m-Y')],
        ['Total no. of days worked during the period', 'paid_days', 'num', true], ['Total overtime (hours / production)', 'ot_hours', 'num', true],
        ['Rate of wages - Basic', 'rate_basic', 'money'], ['Rate of wages - D.A.', 'rate_da', 'money'], ['Earn Basic', 'basic_da', 'money', true],
        ['Other Allowances - Advanced Bonus', 'bonus', 'money', true], ['Other Allowances - Advanced Leave', 'leave_wages', 'money', true],
        ['Overtime Earnings', 'overtime', 'money', true], ['Gross Salary (without overtime)', 'gross_without_ot', 'money', true],
        ['Nature of acts / omissions for which fine imposed (with date)', 'fine_acts'], ['Amount of fine imposed', 'fine_amount'],
        ['Damage or loss caused (description)', 'damage_desc'],
        ['PF', 'pf', 'money', true], ['PTAX', 'pt', 'money', true], ['ESIC', 'esi', 'money', true], ['GLWF', 'lwf', 'money', true],
        ['PF Adjustment', fn ($r) => $r['vpf'] ?: null, 'money', true], ['Amount of deduction from wages (Damage / Loss)', 'damage_amount', 'money', true],
        ['Other deductions (advance, TDS, others)', fn ($r) => $r['advance'] + $r['tds'] + $r['other_deductions'], 'money', true],
        ['Total Deduction', 'total_deductions', 'money', true], ['Total amount of wages paid', 'net', 'money', true], ['Date of Payment', 'paid_on'],
        ...($attendance ? [['Attendance', fn ($r) => $r['present'] !== null ? $r['present'] + 0 : '']] : []),
        ['Signature', null], ['Remarks', null],
    ],
    'rows' => $paid,
    'empty' => __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]),
])
