{{-- Gujarat: Form V, wage slip (numbered items 1–17): one per employee paid in the month. --}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values();
    $m = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
@forelse ($paid as $r)
    <div class="card14" style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <h1>Form V</h1>
        <p class="sub">Wage Slip</p>
        <table class="info">
            <tr><td class="label">Date of issue</td><td class="sep">:</td><td>{{ $r['paid_on'] ?? '' }}</td></tr>
            <tr><td class="label">Name of the Establishment</td><td class="sep">:</td><td><strong>{{ $firmName }}</strong></td></tr>
            <tr><td class="label">Address</td><td class="sep">:</td><td>{{ $firmAddress }}</td></tr>
            <tr><td class="label">Period</td><td class="sep">:</td><td>{{ $month->format('F Y') }}</td></tr>
        </table>
        <table class="reg">
            @foreach ([
                'Name of employee' => $r['name'], "Father's / Spouse name" => $r['father'], 'Designation' => $r['designation'], 'UAN' => $r['uan'],
                'Bank Account No.' => $r['account'], 'Wage period' => $month->format('F Y'), 'Rate of wages payable - Basic' => $m($r['rate_basic']),
                'Rate of wages payable - D.A.' => $m($r['rate_da']), 'Rate of wages payable - Other allowances' => $m($r['rate_total'] - $r['rate_basic_da']),
                'Total attendance / unit of work done' => $r['paid_days'], 'Overtime wages' => $m($r['overtime']), 'Gross wages payable' => $m($r['gross']),
                'Total deductions - PF' => $m($r['pf']), 'Total deductions - ESI' => $m($r['esi']),
                'Total deductions - Others' => $m($r['total_deductions'] - $r['pf'] - $r['esi']), 'Net wages paid' => $m($r['net']),
                'Employer / Pay-in-charge signature' => '',
            ] as $label => $value)
                <tr><td class="num">{{ $loop->iteration }}</td><td>{{ $label }}</td><td class="value">{{ $value }}</td></tr>
            @endforeach
        </table>
    </div>
@empty
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@endforelse
