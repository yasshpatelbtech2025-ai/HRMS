{{--
    Gujarat: Form 18, register of leave with wages: per employee, a row for each month of the calendar
    year from the payslips (days worked, leave with wages enjoyed); leave earned is 1 day per 20 days worked.
--}}
@php $n = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp
<h1>Form 18 — Register of Leave with Wages</h1>
<p class="sub">{{ $company->establishment_name }} — Calendar year {{ $year }}</p>
@forelse ($rows as $r)
    @php
        $slips = $leaveSlips[$r['employee']->id] ?? collect();
        $dailyRate = $r['rate_per'] === 'Daily' ? $r['rate_basic_da'] : round($r['rate_basic_da'] / 26, 2);
        $lines = $months->map(function ($m) use ($slips) {
            $a = $slips->get((int) $m->format('n'))?->attendance;

            return ['month' => $m, 'worked' => $a ? $a['present'] + $a['half_days'] / 2 : null, 'leave' => $a ? ($a['paid_leave'] ?? 0) : null];
        });
        $worked = $lines->sum('worked');
        $enjoyed = $lines->sum('leave');
        $earned = floor($worked / 20);
    @endphp
    <div style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <table class="reg">
            <tr>
                <td style="text-align: left;">1. Name: <strong>{{ $r['name'] }}</strong></td><td style="text-align: left;">5. Department: <strong>{{ $r['department'] }}</strong></td>
                <td style="text-align: left;">8. Date of discharge / dismissal / quitting employment: <strong>{{ $r['dol'] }}</strong></td>
            </tr>
            <tr>
                <td style="text-align: left;">2. Sex: <strong>{{ $r['gender'] }}</strong></td><td style="text-align: left;">6. Designation: <strong>{{ $r['designation'] }}</strong></td>
                <td style="text-align: left;">9. Date of payment in lieu of leave with wages due in such case:</td>
            </tr>
            <tr>
                <td style="text-align: left;">3. Father's / Husband's name: <strong>{{ $r['father'] }}</strong></td><td style="text-align: left;">7. Date of joining employment: <strong>{{ $r['doj'] }}</strong></td>
                <td style="text-align: left;">10. Whether leave in accordance with scheme under section 79 (8) was refused:</td>
            </tr>
            <tr><td colspan="3" style="text-align: left;">4. Sr. No. in the register of adult / child workers: <strong>{{ $r['sr'] }}</strong></td></tr>
        </table>
        <div class="scroll-x">
        <table class="reg">
            <tr>
                <th rowspan="2">Calendar year of service</th><th colspan="2">Leave due as on 1st Jan of the year</th><th colspan="2">Leave availed during the year</th>
                <th colspan="2">Dates</th><th rowspan="2">Leave refused out of regular leave</th><th colspan="5">No. of working days for computation of leave during the year</th>
                <th colspan="2">Balance of leave admissible on 1st Jan of the following year</th><th rowspan="2">Leave period (col. 4+5) in days</th>
                <th rowspan="2">Normal rate of wages excluding overtime and bonus but including DA</th><th rowspan="2">Cash equivalent of concessional sale of food grains and other articles</th>
                <th rowspan="2">Rate of wages for leave with wages paid (col. 17 × 20)</th><th rowspan="2">Total wages paid of leave with wages enjoyed Rs.</th><th rowspan="2">Sign</th>
            </tr>
            <tr>
                <th>Refused</th><th>Regular</th><th>Refused</th><th>Regular</th><th>From</th><th>To</th>
                <th>Days worked</th><th>Lay off</th><th>Maternity leave up to 12 weeks</th><th>Leave with wages enjoyed</th><th>Total (9 to 12)</th>
                <th>Refused (col. 2+8-4)</th><th>Regular (col. 3+14-5-8)</th>
            </tr>
            <tr class="colno">@foreach (range(1, 22) as $c)<td>{{ $c }}</td>@endforeach</tr>
            @foreach ($lines as $l)
                <tr>
                    <td class="nw">{{ $l['month']->format('M Y') }}</td><td></td><td></td><td></td><td>{{ $n($l['leave'] ?: null) }}</td><td></td><td></td><td></td>
                    <td>{{ $n($l['worked']) }}</td><td></td><td></td><td>{{ $n($l['leave'] ?: null) }}</td>
                    <td>{{ $l['worked'] !== null ? $n($l['worked'] + $l['leave']) : '' }}</td><td colspan="4"></td>
                    <td class="money">{{ $l['worked'] !== null ? number_format($dailyRate, 2) : '' }}</td><td></td>
                    <td class="money">{{ $l['leave'] ? number_format($dailyRate, 2) : '' }}</td><td class="money">{{ $l['leave'] ? number_format($dailyRate * $l['leave'], 2) : '' }}</td><td></td>
                </tr>
            @endforeach
            <tr>
                <td><strong>Total</strong></td><td></td><td></td><td></td><td><strong>{{ $n($enjoyed) }}</strong></td><td></td><td></td><td></td>
                <td><strong>{{ $n($worked) }}</strong></td><td></td><td></td><td><strong>{{ $n($enjoyed) }}</strong></td><td><strong>{{ $n($worked + $enjoyed) }}</strong></td>
                <td><strong>{{ $n($earned) }}</strong></td><td></td><td><strong>{{ $n(max(0, $earned - $enjoyed)) }}</strong></td><td><strong>{{ $n($enjoyed) }}</strong></td>
                <td></td><td></td><td></td><td class="money"><strong>{{ number_format($dailyRate * $enjoyed, 2) }}</strong></td><td></td>
            </tr>
        </table>
        </div>
    </div>
@empty
    <p class="empty">{{ __('No employees for this year.') }}</p>
@endforelse
<p class="small">Leave earned (col. 14) is 1 day for every 20 days worked in the year (Factories Act, section 79).</p>
