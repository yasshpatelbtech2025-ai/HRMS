{{-- A payslip as a PDF (PayslipPdf), for download and email: plain tables, since dompdf reads no Tailwind. --}}
@php
    $p = $payslip;
    $e = $p->employee;
    $a = $p->attendance;
    $money = fn ($n) => number_format((float) $n, 2);
    $masked = fn (?string $v) => $v ? str_repeat('X', max(0, strlen($v) - 4)).substr($v, -4) : '—';
    $lines = max(count($p->earnings), count($p->deductions));
    $details = [
        __('Employee name') => $e->full_name, __('Employee id') => $e->employee_code,
        __('Designation') => $e->position?->name, __('Department') => $e->subDepartment?->name ?? $e->department?->name,
        __('Date of joining') => $e->date_of_joining?->format('d-m-Y'), __('Salary type') => config('employee.pay_frequencies')[$p->pay_frequency] ?? '',
        __('UAN') => $e->uan_code, __('ESIC IP no') => $e->ip_number,
        __('Bank') => $e->bank_name, __('Account no') => $masked($e->account_number),
    ];
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ __('Pay slip') }} {{ $p->month->format('F Y') }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #111; }
        h1 { margin: 0; font-size: 16px; text-transform: uppercase; }
        .center { text-align: center; }
        .muted { color: #555; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; }
        .head { border-bottom: 1px solid #999; padding-bottom: 8px; }
        .details td { padding: 2px 4px; vertical-align: top; }
        .details .label { width: 18%; color: #555; }
        .details .value { width: 32%; font-weight: bold; }
        .days { margin-top: 8px; border-top: 1px solid #999; border-bottom: 1px solid #999; table-layout: fixed; }
        .days td { text-align: center; padding: 6px 2px; }
        .days .n { font-size: 13px; font-weight: bold; }
        .pay { margin-top: 10px; border: 1px solid #999; }
        .pay th { background: #f0f0f0; text-align: left; padding: 5px 6px; border-bottom: 1px solid #999; }
        .pay td { padding: 3px 6px; }
        .pay .split { border-left: 1px solid #999; }
        .pay tfoot td { background: #f0f0f0; font-weight: bold; border-top: 1px solid #999; padding: 5px 6px; }
        .net { margin-top: 10px; background: #eee; padding: 8px 10px; }
        .net strong { font-size: 13px; }
    </style>
</head>
<body>
    <div class="head center">
        <h1>{{ $p->company->establishment_name }}</h1>
        @if ($p->company->address_line_1 || $p->company->district)
            <div class="muted">{{ collect([$p->company->address_line_1, $p->company->address_line_2, $p->company->village, $p->company->district, $p->company->state])->filter()->implode(', ') }}</div>
        @endif
        <div style="margin-top: 6px; font-weight: bold;">{{ __('Pay slip for the month of :month', ['month' => $p->month->format('F Y')]) }}</div>
        @unless ($p->sheet->isApproved())<div style="color: #b45309;">{{ __('Draft — salary not yet approved') }}</div>@endunless
    </div>

    <table class="details" style="margin-top: 8px;">
        @foreach (array_chunk($details, 2, true) as $pair)
            <tr>
                @foreach ($pair as $label => $value)
                    <td class="label">{{ $label }}</td>
                    <td class="value">{{ filled($value) ? $value : '—' }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <table class="days">
        <tr>
            @foreach ([
                __('Days in month') => $a['days_in_month'], __('Paid days') => $a['paid_days'], __('Present') => $a['present'] + $a['half_days'] / 2,
                __('LOP') => $a['lop'] + $a['unpaid_leave'], __('WO / PH') => $a['week_offs'] + $a['holidays'], __('OT hours') => $a['ot_hours'],
            ] as $label => $value)
                <td><div class="muted">{{ $label }}</div><div class="n">{{ $value + 0 }}</div></td>
            @endforeach
        </tr>
    </table>

    <table class="pay">
        <thead>
            <tr>
                <th>{{ __('Earnings') }}</th>
                <th class="right">{{ __('Amount') }}</th>
                <th class="split">{{ __('Deductions') }}</th>
                <th class="right">{{ __('Amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @for ($i = 0; $i < $lines; $i++)
                <tr>
                    <td>{{ $p->earnings[$i]['label'] ?? '' }}</td>
                    <td class="right">{{ isset($p->earnings[$i]) ? $money($p->earnings[$i]['amount']) : '' }}</td>
                    <td class="split">{{ $p->deductions[$i]['label'] ?? '' }}</td>
                    <td class="right">{{ isset($p->deductions[$i]) ? $money($p->deductions[$i]['amount']) : '' }}</td>
                </tr>
            @endfor
        </tbody>
        <tfoot>
            <tr>
                <td>{{ __('Gross earnings') }}</td>
                <td class="right">{{ $money($p->gross_earnings) }}</td>
                <td class="split">{{ __('Total deductions') }}</td>
                <td class="right">{{ $money($p->total_deductions) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="net">
        <strong>{{ __('Net pay') }}: ₹ {{ $money($p->net_pay) }}</strong><br>
        <span class="muted">{{ \App\Support\IndianNumber::rupeesInWords((float) $p->net_pay) }}</span>
    </div>

    @if ($p->employer)
        <p class="muted">{{ __('Employer contribution') }}: {{ collect($p->employer)->map(fn ($l) => $l['label'].' ₹'.$money($l['amount']))->implode(' · ') }}</p>
    @endif

    <p class="center muted" style="margin-top: 24px;">{{ __('This is a computer-generated pay slip.') }}</p>
</body>
</html>
