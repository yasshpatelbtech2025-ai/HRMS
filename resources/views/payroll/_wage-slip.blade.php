{{--
    A payslip in the statutory Wage Slip format (WageSlip), for the payslip page and its PDF alike:
    plain CSS, since dompdf reads no Tailwind. Expects: $payslip.
--}}
@php
    $w = \App\Services\Payroll\WageSlip::for($payslip);
    $money = fn ($n) => number_format((float) $n, 2);
    $rate = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $letters = range('a', 'z');
    $dash = fn ($v) => filled($v) ? $v : '—';
@endphp
<style>
    .ws { width: 100%; border-collapse: collapse; font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #111; background: #fff; }
    .ws td { border: 1px solid #000; padding: 4px 6px; vertical-align: top; }
    .ws .c { text-align: center; }
    .ws .r { text-align: right; }
    .ws .h { text-align: center; font-weight: bold; }
    .ws .title { text-align: center; font-weight: bold; font-size: 14px; letter-spacing: 1px; padding: 6px; }
    .ws .sl { width: 6%; text-align: center; }
    .ws .ltr { width: 6%; text-align: center; }
    .ws .val { width: 34%; }
    .ws .b { font-weight: bold; }
    .ws .sign { height: 90px; vertical-align: bottom; text-align: right; }
    .ws .sign img { max-height: 70px; max-width: 200px; }
    .ws-draft { margin: 0 0 6px; text-align: center; color: #b45309; font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; }
</style>
@unless ($payslip->sheet->isApproved())
    <p class="ws-draft">{{ __('Draft — salary not yet approved') }}</p>
@endunless
<table class="ws">
    <tr><td colspan="4" class="h">{{ __('FORM V (See rule 52) - Central Rules - Wage Code') }}</td></tr>
    <tr><td colspan="4" class="h">{{ __('FORM V (See rule 43) - State Rules - Wage Code') }}</td></tr>
    <tr><td colspan="4" class="h">{{ __('FORM XVI (See rule 72(2)) - Central Rules - OSHW') }}</td></tr>
    <tr><td colspan="4" class="title">{{ __('WAGE SLIP') }}</td></tr>
    @foreach ([__('Date of issue') => $w['issued'], __('Name of the Establishment') => $w['firm'], __('Address') => $w['address'], __('Period') => $w['period']] as $label => $value)
        <tr><td colspan="3">{{ $label }}</td><td class="val">{{ $dash($value) }}</td></tr>
    @endforeach

    @foreach ([
        1 => [__('Name of employee'), $w['employee']],
        2 => [__("Father's / Mother's / Spouse Name"), $w['relative']],
        3 => [__('Designation'), $w['designation']],
        4 => [__('UAN'), $w['uan']],
        5 => [__('Bank Account Number'), $w['account']],
        6 => [__('Wage Period'), $w['period']],
    ] as $sl => [$label, $value])
        <tr><td class="sl">{{ $sl }}</td><td colspan="2">{{ $label }}</td><td class="val">{{ $dash($value) }}</td></tr>
    @endforeach
    <tr><td class="sl">7</td><td colspan="2">{{ __('Rate of Wages payable') }} ({{ $w['rates']['per'] }})</td><td class="val">{{ $rate($w['rates']['total']) }}</td></tr>
    @foreach ($w['rates']['lines'] as $i => $line)
        <tr><td class="sl"></td><td class="ltr">{{ $letters[$i] }}</td><td>{{ $line['label'] }}</td><td class="val">{{ $rate($line['amount']) }}</td></tr>
    @endforeach
    <tr><td class="sl">8</td><td colspan="2">{{ __('Total attendance / Unit of work done') }}</td><td class="val">{{ $w['attendance'] + 0 }}</td></tr>
    <tr><td class="sl">9</td><td colspan="2">{{ __('Overtime Wages') }}</td><td class="val">{{ $money($w['overtime']) }}</td></tr>
    <tr><td class="sl">10</td><td colspan="2">{{ __('Bonus') }}</td><td class="val">{{ $money($w['bonus']) }}</td></tr>
    <tr><td class="sl">11</td><td colspan="2">{{ __('Gross wages payable') }}</td><td class="val">{{ $money($w['gross']) }}</td></tr>
    <tr><td class="sl">12</td><td colspan="2">{{ __('Total Deductions') }}</td><td class="val">{{ $money($w['total_deductions']) }}</td></tr>
    @foreach ($w['deductions'] as $i => $line)
        <tr><td class="sl"></td><td class="ltr">{{ $letters[$i] }}</td><td>{{ $line['label'] }}</td><td class="val">{{ $money($line['amount']) }}</td></tr>
    @endforeach
    <tr><td class="sl b">16</td><td colspan="2" class="b">{{ __('Net wages Paid') }}</td><td class="val b">{{ $money($w['net']) }}</td></tr>
    <tr>
        <td colspan="4" class="sign">
            @if ($w['signature'])
                <img src="{{ $w['signature'] }}" alt=""><br>
            @endif
            {{ __('* Employer / Pay-in-charge signature') }}
        </td>
    </tr>
</table>
