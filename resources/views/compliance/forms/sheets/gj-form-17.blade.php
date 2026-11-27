{{--
    Form 17, register of wages, as Form_17_Wage_register.xlsx: per worker the payable days, earnings (basic, HRA,
    conveyance, bonus 8.33%, leave, gross, OT hours and earning), deductions (PF 12%, PT, ESIC, LWF, then a column per
    other deduction: each salary adjustment title such as Canteen or Travelling, Advance, Other), PH present
    hours and amount, arrears, total deduction and net salary payable, from the month's payslips.
    "Conveyance allowance" also carries the other allowances (special, washing …), so Gross is the sum of the
    earnings before it (with the wage register's round-off), and Gross + OT + PH + arrears is the payslip's gross.
--}}
@php
    $site = collect([$company->address_line_1, $company->address_line_2, $company->village, $company->city, $company->district, $company->state, $company->pincode])->filter()->unique()->implode(', ');
    $m = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2);
    $q = fn ($v) => $v === null || $v === '' || (float) $v == 0 ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $lines = $rows->filter(fn ($r) => $r['payslip'])->values()->map(function ($r) {
        // The wage register rounds wages to the rupee (ROUND OFF): that goes in Gross, as on the sheet, not in an allowance.
        $roundOff = round(collect($r['payslip']->earnings)->where('key', 'round_off')->sum('amount'), 2);
        $conveyance = (float) $r['conveyance'] + (float) $r['special'] + (float) $r['washing'] + (float) $r['other_earnings'] - (float) $r['arrears'] - $roundOff;
        $earned = [(float) $r['basic_da'], (float) $r['hra'], round($conveyance, 2), (float) $r['bonus'], (float) $r['leave_wages'], $roundOff];
        $a = (array) $r['payslip']->attendance;

        return $r + [
            'f17_conveyance' => round($conveyance, 2),
            'f17_gross' => round(array_sum($earned), 2),
            'f17_ph_hours' => $a['ph_hours'] ?? (isset($a['ph_days']) ? (float) $a['ph_days'] * (float) $r['daily_hours'] : null),
        ];
    });
    $sum = fn (string $key) => $lines->sum(fn ($r) => (float) ($r[$key] ?? 0));
    // After L.W.F, a column for each other deduction of the month: each salary adjustment title (Canteen, Travelling …),
    // Advance, and Other Deduction for anything else, so the columns add up to the total deduction.
    $lines = $lines->map(function ($r) {
        $adjust = collect($r['payslip']->deductions)->filter(fn ($l) => str_starts_with($l['key'], 'adjustment:'))
            ->groupBy(fn ($l) => mb_strtolower(trim($l['label'])))
            ->map(fn ($ls) => ['label' => trim($ls->first()['label']), 'amount' => round($ls->sum('amount'), 2)]);

        return $r + ['f17_adjust' => $adjust, 'f17_other' => round((float) $r['other_deductions'] - $adjust->sum('amount'), 2)];
    });
    $extra = $lines->flatMap(fn ($r) => $r['f17_adjust']->pluck('label'))->unique(fn ($label) => mb_strtolower($label))
        ->sortBy(fn ($label) => mb_strtolower($label))->mapWithKeys(fn ($label) => ['adj:'.mb_strtolower($label) => $label]);
    if ($lines->contains(fn ($r) => (float) $r['advance'] != 0)) {
        $extra['advance'] = 'Advance';
    }
    if ($lines->contains(fn ($r) => abs($r['f17_other']) >= 0.01)) {
        $extra['other'] = 'Other Deduction';
    }
    $extraAmount = fn ($r, string $key) => match (true) {
        $key === 'advance' => (float) $r['advance'],
        $key === 'other' => $r['f17_other'],
        default => (float) ($r['f17_adjust'][substr($key, 4)]['amount'] ?? 0),
    };
@endphp
<h1>Form-17, Register Of Wages</h1>
<table class="info">
    <tr><td class="label">Contractor Name</td><td class="sep">:</td><td><strong>{{ $firmName }}</strong></td>
        <td class="label">Client Name</td><td class="sep">:</td><td><strong>{{ $company->establishment_name }}</strong></td></tr>
    <tr><td class="label">Address</td><td class="sep">:</td><td>{{ $firmAddress }}</td>
        <td class="label">Address</td><td class="sep">:</td><td>{{ $site }}</td></tr>
    <tr><td class="label">Wage Month</td><td class="sep">:</td><td>{{ $cycleLabel ?? $month->format('F Y') }}</td><td></td><td></td><td></td></tr>
</table>
@if ($lines->isEmpty())
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@else
    <div class="scroll-x">
    <table class="reg">
        <tr><th colspan="6"></th><th colspan="8">Earnings</th><th colspan="{{ 4 + count($extra) }}">Deductions</th><th colspan="4"></th><th>Total</th></tr>
        <tr>
            <th>Sr No</th><th>Name</th><th>Emp Code</th><th>Designation</th><th>DOJ</th><th>Payable Days</th>
            <th>Basic Salary</th><th>HRA</th><th>Conveyance allowance</th><th>Bonus 8.33%</th><th>Leave</th><th>Gross Salary</th><th>OT Hrs</th><th>OT Earning</th>
            <th>PF @12%</th><th>PT</th><th>ESIC</th><th>L.W.F</th>@foreach ($extra as $label)<th>{{ $label }}</th>@endforeach
            <th>PH OT Hrs (Present)</th><th>PH OT Amt (Present)</th><th>Arrear</th><th>Total deduction</th><th>Net Salary Payable</th>
        </tr>
        @foreach ($lines as $i => $r)
            <tr>
                <td>{{ $i + 1 }}</td><td style="text-align: left;">{{ $r['name'] }}</td><td>{{ $r['code'] }}</td><td>{{ $r['designation'] }}</td><td class="nw">{{ $r['doj'] }}</td><td>{{ $q($r['paid_days']) }}</td>
                <td class="money">{{ $m($r['basic_da']) }}</td><td class="money">{{ $m($r['hra']) }}</td><td class="money">{{ $m($r['f17_conveyance']) }}</td><td class="money">{{ $m($r['bonus']) }}</td><td class="money">{{ $m($r['leave_wages']) }}</td>
                <td class="money"><strong>{{ $m($r['f17_gross']) }}</strong></td><td>{{ $q($r['ot_hours']) }}</td><td class="money">{{ $m($r['overtime']) }}</td>
                <td class="money">{{ $m($r['pf']) }}</td><td class="money">{{ $m($r['pt']) }}</td><td class="money">{{ $m($r['esi']) }}</td><td class="money">{{ $m($r['lwf']) }}</td>
                @foreach ($extra as $key => $label)<td class="money">{{ $m($extraAmount($r, $key)) }}</td>@endforeach
                <td>{{ $q($r['f17_ph_hours']) }}</td><td class="money">{{ $m($r['ph_wages']) }}</td><td class="money">{{ $m($r['arrears']) }}</td>
                <td class="money">{{ $m($r['total_deductions']) }}</td><td class="money"><strong>{{ $m($r['net']) }}</strong></td>
            </tr>
        @endforeach
        <tr>
            <td colspan="5"><strong>Total</strong></td><td><strong>{{ $q($sum('paid_days')) }}</strong></td>
            @foreach (['basic_da', 'hra', 'f17_conveyance', 'bonus', 'leave_wages', 'f17_gross'] as $key)<td class="money"><strong>{{ $m($sum($key)) }}</strong></td>@endforeach
            <td><strong>{{ $q($sum('ot_hours')) }}</strong></td>
            @foreach (['overtime', 'pf', 'pt', 'esi', 'lwf'] as $key)<td class="money"><strong>{{ $m($sum($key)) }}</strong></td>@endforeach
            @foreach ($extra as $key => $label)<td class="money"><strong>{{ $m($lines->sum(fn ($r) => $extraAmount($r, $key))) }}</strong></td>@endforeach
            <td><strong>{{ $q($sum('f17_ph_hours')) }}</strong></td>
            @foreach (['ph_wages', 'arrears', 'total_deductions', 'net'] as $key)<td class="money"><strong>{{ $m($sum($key)) }}</strong></td>@endforeach
        </tr>
    </table>
    </div>
@endif
