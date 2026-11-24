{{--
    Labour code: Form V wage slip (Wage Code rule 52 central / rule 43 state; Form XVI under OSHW rule 72(2)), as
    Payslip.docx: one slip per employee paid in the month, items numbered as on that format.
--}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values();
    $m = fn ($v) => $v === null || $v === '' ? '' : number_format((float) $v, 2);
    $n = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $period = $cycleLabel ?? $month->format('F Y');
    $location = collect([$company->establishment_name, $company->village ?: $company->city])->filter()->unique()->implode(', ');
@endphp
@forelse ($paid as $r)
    @php
        $pfAdjustment = round(collect($r['payslip']->deductions)->filter(fn ($l) => stripos((string) ($l['label'] ?? ''), 'pf adj') !== false)->sum('amount'), 2);
        $issued = $r['paid_on'] ?? $r['payslip']->sheet?->approved_at?->format('d-m-Y') ?? '';
    @endphp
    <div class="card14" style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <p class="sub" style="margin: 0;">FORM V (See rule 52) - Central Rules - Wage Code</p>
        <p class="sub" style="margin: 0;">FORM V (See rule 43) - State Rules - Wage Code</p>
        <p class="sub" style="margin: 0;">FORM XVI (See rule 72(2)) - Central Rules - OSHW</p>
        <h1>WAGE SLIP</h1>
        <table class="info">
            <tr><td class="label">Date of issue</td><td class="sep">:</td><td>{{ $issued }}</td></tr>
            <tr><td class="label">Name of the Establishment</td><td class="sep">:</td><td><strong>{{ $firmName }}</strong></td></tr>
            <tr><td class="label">Address</td><td class="sep">:</td><td>{{ $firmAddress }}</td></tr>
            <tr><td class="label">Work Location</td><td class="sep">:</td><td>{{ $location }}</td></tr>
            <tr><td class="label">Period</td><td class="sep">:</td><td>{{ $period }}</td></tr>
        </table>
        <table class="reg">
            @foreach ([
                ['1', 'Name of employee', $r['name']],
                ['2', "Father's / Mother's / Spouse Name", $r['father']],
                ['3', 'Designation', $r['designation']],
                ['4', 'UAN', $r['uan']],
                ['5', 'Bank Account Number', $r['account']],
                ['6', 'Wage Period', $period],
                ['7', 'Rate of Wages payable', $m($r['rate_total'])],
                ['a', 'Basic + DA', $m($r['rate_basic_da'])],
                ['b', 'HRA', $m($r['rate_hra'])],
                ['c', 'Conveyance', $m($r['rate_conveyance'])],
                ['8', 'Total attendance / Unit of work done', $n($r['paid_days'])],
                ['9', 'Overtime Wages', $m($r['overtime'])],
                ['10', 'Bonus', $m($r['bonus'])],
                ['11', 'Gross wages payable', $m($r['gross'])],
                ['12', 'Total Deductions', $m($r['total_deductions'])],
                ['a', 'PF', $m($r['pf'])],
                ['b', 'ESIC', $m($r['esi'])],
                ['c', 'PT', $m($r['pt'])],
                ['d', 'PF Adjustment', $m($pfAdjustment)],
                ['16', 'Net wages Paid', $m($r['net'])],
            ] as [$no, $label, $value])
                <tr><td class="num">{{ $no }}</td><td @if (in_array($no, ['a', 'b', 'c', 'd'], true)) style="padding-left: 28px;" @endif>{{ $label }}</td><td class="value">{{ $value }}</td></tr>
            @endforeach
        </table>
        <p style="margin-top: 36px; text-align: right;">* Employer / Pay-in-charge signature</p>
    </div>
@empty
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@endforelse
