{{--
    Form 17, register of wages: the month's generated salary in the wage sheet's layout (Payroll › Form 17
    wage sheet, App\Services\Payroll\WageSheet), so the page, its print / PDF and the Excel always match.
    Expects: $register (WageSheet::table() or null when no salary is generated), $sheet.
--}}
@php
    $site = collect([$company->address_line_1, $company->address_line_2, $company->village, $company->city, $company->district, $company->state, $company->pincode])->filter()->unique()->implode(', ');
    $show = fn ($v, bool $money) => $v === null || $v === '' ? '' : ($money && is_numeric($v) ? number_format((float) $v, 2) : (is_float($v) ? rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') : $v));
@endphp
<h1>Form 17 Register of Wages</h1>
<table class="info">
    <tr><td class="label">Contractor Name</td><td class="sep">:</td><td><strong>{{ $firmName }}</strong></td></tr>
    <tr><td class="label">Address</td><td class="sep">:</td><td>{{ $firmAddress }}</td></tr>
    <tr><td class="label">Wage Month</td><td class="sep">:</td><td>{{ $month->format('F Y') }}</td></tr>
    <tr><td class="label">Site Name</td><td class="sep">:</td><td>{{ $company->establishment_name }}{{ $site ? ', '.$site : '' }}</td></tr>
</table>
@if (! $register)
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@else
    @php $money = array_flip($register['money']); @endphp
    @unless ($printing)
        <p class="small"><a href="{{ route('payroll.wage-sheet', $sheet) }}" class="font-semibold text-brand-700 underline">{{ __('Download this register as Excel') }}</a></p>
    @endunless
    <div class="scroll-x">
    <table class="reg">
        <tr>@foreach ($register['groups'] as $title => $columns)<th colspan="{{ count($columns) }}">{{ trim($title) }}</th>@endforeach</tr>
        <tr>@foreach (array_merge(...array_values($register['groups'])) as $heading)<th>{{ $heading }}</th>@endforeach</tr>
        @foreach ($register['lines'] as $line)
            <tr>@foreach ($line as $i => $value)<td class="{{ isset($money[$i]) ? 'money' : '' }}">{{ $show($value, isset($money[$i])) }}</td>@endforeach</tr>
        @endforeach
        <tr>@foreach ($register['totals'] as $i => $value)<td class="{{ isset($money[$i]) ? 'money' : '' }}"><strong>{{ $show($value, isset($money[$i])) }}</strong></td>@endforeach</tr>
    </table>
    </div>
@endif
