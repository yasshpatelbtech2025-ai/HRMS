{{-- TOESL: Attendance Register (TOESL Attendance.xlsx): two lines per employee, the day's attendance and its OT hours. --}}
@php
    $days = $month->daysInMonth;
    $num = fn ($v) => $v ? rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') : '';
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['ATTENDANCE REGISTER', 'h1']],
    'pairs' => [
        ['Name of Establishment', $firmName], ['Site Name', $company->establishment_name],
        ['LIN', $firm?->registration_no], ['Wages period', 'From '.$month->startOfMonth()->format('d-m-Y').' To '.$month->endOfMonth()->format('d-m-Y')],
        ['Name of Sub Contractor', ''], ['LIN (Sub Contractor)', ''],
    ],
])
<div class="scroll-x">
<table class="reg">
    <tr><th rowspan="2">Sr. No.</th><th rowspan="2">Sr. No in Emp. Reg.</th><th rowspan="2">Name</th><th rowspan="2">Employe ID No</th><th rowspan="2">Relay # or set work</th><th rowspan="2">Place of work</th>
        <th colspan="{{ $days }}">DATE</th><th rowspan="2">Total Payable days</th><th rowspan="2">Total OT Hours</th><th rowspan="2">Sign. of Reg. Keeper</th></tr>
    <tr>@foreach (range(1, $days) as $day)<th class="day">{{ $day }}</th>@endforeach</tr>
    @forelse ($rows as $r)
        <tr>
            <td rowspan="2">{{ $loop->iteration }}</td><td rowspan="2">{{ $r['sr'] }}</td><td rowspan="2">{{ $r['name'] }}</td><td rowspan="2">{{ $r['code'] }}</td>
            <td rowspan="2">{{ $r['shift'] }}</td><td rowspan="2">{{ $company->establishment_name }}</td>
            @include('compliance.forms.sheets._grid', ['days' => $r['days']])
            <td rowspan="2">{{ $num($r['paid_days']) }}</td><td rowspan="2">{{ $num($r['ot_hours']) }}</td><td rowspan="2"></td>
        </tr>
        <tr>@foreach ($r['days'] as $d)<td class="day">{{ $num($d['ot'] ?? 0) }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ 9 + $days }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
    @if (count($rows))
        <tr><td colspan="{{ 6 + $days }}"><strong>Total</strong></td><td><strong>{{ $num($rows->sum('paid_days')) }}</strong></td><td><strong>{{ $num($rows->sum('ot_hours')) }}</strong></td><td></td></tr>
    @endif
</table>
</div>
