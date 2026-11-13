{{-- MP: Form XII (Rule 29 (2)), wage slip (items 1–29): one per employee paid in the month. --}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values();
    $m = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
@forelse ($paid as $r)
    <div class="card14" style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <p class="sub">Form XII</p>
        <p class="sub">[See Rule 29 (2)]</p>
        <p class="sub">The Madhya Pradesh Contract Labour Rules, 1973</p>
        <h1>Wage Slip</h1>
        <table class="info">
            <tr><td class="label">Name &amp; Address of the Contractor</td><td class="sep">:</td><td><strong>{{ $contractor }}</strong></td></tr>
            <tr><td class="label">Nature and Location of Work</td><td class="sep">:</td><td>{{ $location }}</td></tr>
            <tr><td class="label">Name of Immediate Employer</td><td class="sep">:</td><td>{{ $firmName }}</td></tr>
            <tr><td class="label">For the Month Ending</td><td class="sep">:</td><td>{{ $month->endOfMonth()->format('d-m-Y') }}</td></tr>
            <tr><td class="label">Name of Workman</td><td class="sep">:</td><td><strong>{{ $r['name'] }}</strong></td></tr>
            <tr><td class="label">Employee ID</td><td class="sep">:</td><td>{{ $r['code'] }}</td></tr>
            <tr><td class="label">Father / Husband Name of the Workman</td><td class="sep">:</td><td>{{ $r['father'] }}</td></tr>
        </table>
        <table class="reg">
            @foreach ([
                'No. of Days Worked / Paid' => $r['paid_days'], 'NH/FH Days' => $r['ph_days'], 'No. of Units Worked in case of Piece Workers' => 'Nil',
                'Rates of Daily Wages / Piece Rate / Monthly' => $m($r['rate_total']).' ('.$r['rate_per'].')', 'Basic Wages' => $m($r['basic_da']),
                'Conveyance' => $m($r['conveyance']), 'HRA' => $m($r['hra']), 'PF Wages' => $m($r['pf_wages']), 'Medical Allowance' => $m(0),
                'Bonus @ 8.33%' => $m($r['bonus']), 'Amount of Overtime Wages' => $m($r['overtime']), 'Arrear Basic' => $m($r['arrears']), 'Arrear VDA' => $m(0),
                'Arrear Other' => $m(0), 'Allowance' => $m($r['leave_wages']), 'Special Allowance' => $m($r['special']), 'Transport Allowance' => $m(0),
                'Washing Allowance' => $m($r['washing']), 'Field Allowance' => $m(0), 'Other Allowance' => $m($r['other_earnings'] + $r['ph_wages'] - $r['arrears']),
                'Incentive-1' => $m(0), 'Gross Wages Payable' => $m($r['gross']), 'PF' => $m($r['pf']), 'ESIC' => $m($r['esi']), 'Ptax' => $m($r['pt']),
                'LWF' => $m($r['lwf']), 'Misc Deduction' => $m($r['tds'] + $r['advance'] + $r['other_deductions']), 'Total Deduction' => $m($r['total_deductions']),
                'Net Amount of Wages Paid' => $m($r['net']),
            ] as $label => $value)
                <tr><td class="num">{{ $loop->iteration }}</td><td>{{ $label }}</td><td class="value">{{ $value }}</td></tr>
            @endforeach
        </table>
        <p style="margin-top: 36px; display: flex; justify-content: space-between;"><span>Signature of the Individual</span><strong>Initials / Signature of the Contractor or his Representative</strong></p>
    </div>
@empty
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@endforelse
