{{-- Labour code: Form 19, register for leave with wages: per employee, a row for each month of the calendar year. --}}
@php $n = fn ($v) => $v === null || $v === '' ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); @endphp
<h1>Form 19 – Register for Leave with Wages</h1>
<p class="sub">{{ $firmName }} — {{ $company->establishment_name }} — Calendar year {{ $year }}</p>
@forelse ($rows as $r)
    @php $l = $leave[$r['employee']->id]; @endphp
    <div style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <table class="reg">
            <tr><td style="text-align: left;">Name: <strong>{{ $r['name'] }}</strong></td><td style="text-align: left;">Sex: <strong>{{ strtoupper((string) $r['gender']) }}</strong></td><td style="text-align: left;">Father's / Husband's name: <strong>{{ $r['father'] }}</strong></td></tr>
            <tr><td style="text-align: left;">Serial no. in Register of adult / adolescent: <strong>{{ $r['sr'] }}</strong></td><td style="text-align: left;">Department: <strong>{{ $r['department'] }}</strong></td><td style="text-align: left;">Designation: <strong>{{ $r['designation'] }}</strong></td></tr>
            <tr><td style="text-align: left;">Date of joining: <strong>{{ $r['doj'] }}</strong></td><td style="text-align: left;">Date of discharge / dismissal / quitting / superannuation / death: <strong>{{ $r['dol'] }}</strong></td><td style="text-align: left;">Date of payment in lieu of leave (if applicable): &nbsp; Leave refused under scheme (Yes/No):</td></tr>
        </table>
        <div class="scroll-x">
        <table class="reg">
            <tr>
                <th rowspan="2">Calendar year of service</th><th rowspan="2">Leave due on 1st of the period</th><th colspan="3">Leave availed</th>
                <th colspan="5">Number of working days for computation of leave</th><th rowspan="2">Regular leave earned</th>
                <th rowspan="2">Balance of leave admissible (col. 2 + 11 – 5)</th><th colspan="3">Date &amp; amount paid in lieu of leave due</th>
                <th colspan="4">Discharged worker</th><th rowspan="2">Signature of worker</th>
            </tr>
            <tr>
                <th>From</th><th>To</th><th>No. of days</th><th>Days worked</th><th>Layoff days</th><th>Maternity leave (&lt;= 12 weeks)</th><th>Leave with wages enjoyed</th><th>Total (6 to 9)</th>
                <th>No. of days for which leave paid</th><th>Rate of wage (Section 2(zzj) OSH Code 2020)</th><th>Total amount paid (13 × 14)</th>
                <th>Date of discharge</th><th>Balance leave days paid</th><th>Rate of wage</th><th>Date &amp; amount paid in lieu</th>
            </tr>
            <tr class="colno">@foreach (range(1, 20) as $c)<td>{{ $c }}</td>@endforeach</tr>
            @foreach ($l['lines'] as $line)
                <tr>
                    <td class="nw">{{ $line['month']->format('M Y') }}</td><td>{{ $n($line['due']) }}</td>
                    <td class="nw">{{ $line['worked'] !== null ? $line['month']->format('d-m-Y') : '' }}</td><td class="nw">{{ $line['worked'] !== null ? $line['month']->endOfMonth()->format('d-m-Y') : '' }}</td>
                    <td>{{ $n($line['enjoyed']) }}</td><td>{{ $n($line['worked']) }}</td><td></td><td></td><td>{{ $n($line['enjoyed']) }}</td>
                    <td>{{ $line['worked'] !== null ? $n($line['worked'] + $line['enjoyed']) : '' }}</td><td>{{ $n($line['earned']) }}</td><td>{{ $n($line['balance']) }}</td>
                    <td>{{ $line['enjoyed'] ? $n($line['enjoyed']) : '' }}</td><td class="money">{{ $line['worked'] !== null ? number_format($l['rate'], 2) : '' }}</td>
                    <td class="money">{{ $line['enjoyed'] ? number_format($l['rate'] * $line['enjoyed'], 2) : '' }}</td>
                    <td>{{ $r['employee']->separation_date && $line['month']->format('Y-m') === $r['employee']->separation_date->format('Y-m') ? $r['dol'] : '' }}</td><td></td><td></td><td></td><td></td>
                </tr>
            @endforeach
            <tr>
                <td><strong>Total</strong></td><td></td><td></td><td></td><td><strong>{{ $n($l['enjoyed']) }}</strong></td><td><strong>{{ $n($l['worked']) }}</strong></td><td></td><td></td>
                <td><strong>{{ $n($l['enjoyed']) }}</strong></td><td><strong>{{ $n($l['worked'] + $l['enjoyed']) }}</strong></td><td><strong>{{ $n($l['earned']) }}</strong></td>
                <td><strong>{{ $n($l['balance']) }}</strong></td><td><strong>{{ $n($l['enjoyed']) }}</strong></td><td></td>
                <td class="money"><strong>{{ number_format($l['rate'] * $l['enjoyed'], 2) }}</strong></td><td></td><td></td><td></td><td></td><td></td>
            </tr>
        </table>
        </div>
    </div>
@empty
    <p class="empty">{{ __('No employees for this year.') }}</p>
@endforelse
<p class="small">Leave earned is 1 day for every 20 days worked (OSH Code 2020); the balance carries from month to month within the year.</p>
