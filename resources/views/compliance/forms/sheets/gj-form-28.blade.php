{{--
    Gujarat: Form 28, muster roll (Factories Rule 110; also Equal Remuneration Rule 6, Gujarat Minimum Wages Rules 21(4),
    25(2), 26(1)/(2) and Payment of Wages Rule 6), as Muster Roll Form 28.xlsx: a mark per day of the pay cycle, then the
    man-days worked, days lost, holidays and man-days paid.
--}}
@php
    $num = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    // The day's mark: the sheet's own code where imported (EL, CO…), P/PH for a holiday worked, LOP for an absence.
    $mark = fn (array $d) => match (true) {
        $d['workedHoliday'] ?? false => 'P/PH',
        ($d['status'] ?? null) === 'LEAVE' => $d['leave'] ?: 'L',
        ($d['status'] ?? null) === 'A' => 'LOP',
        default => $d['status'] ?? '',
    };
@endphp
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Muster Roll', 'h1'], ['Form No. 28 (Prescribed under Rule 110 of Factories Act)', 'sub'],
        ['[Form under Rule 6 Equal Remuneration Rules, 1976.] [Form under Rule 21(4), 25(2), 26(1) and 26(2) of Gujarat Minimum Wages Rules, 1961.] [Form under Rule 6 Payment of Wages Gujarat Rules, 1963 and Rule 110 of Factory Rules, 1963.]', 'caption']],
    'pairs' => [
        ['Name & Address of Company', collect([$firmName, $owner ? "({$owner})" : null])->filter()->implode(', ')], ['For the month of', $cycleLabel ?? $month->format('F Y')],
        ['At', $firmAddress], ['Name of Establishment / Site', $establishment],
    ],
])
<div class="scroll-x">
<table class="reg">
    <tr>
        <th rowspan="2">Sr. No.</th><th rowspan="2">Sr. No. in the reg. of worker</th><th rowspan="2">Full Name of worker</th><th rowspan="2">Date of appointment</th>
        <th rowspan="2">Group No. / Occupation</th><th rowspan="2">Alphabet assigned</th><th rowspan="2">Relay No.</th><th rowspan="2">Adolescent No. &amp; Date / Token number</th>
        <th rowspan="2">Period of work</th>
        @foreach ($dates as $date)<th rowspan="2" class="day">{{ $date->format('d') }}<br>{{ $date->format('D')[0] }}</th>@endforeach
        <th rowspan="2">Total No. of man-days worked</th>
        <th colspan="5">Man-days lost due to</th>
        <th rowspan="2">PH</th><th rowspan="2">Total of col. 13 to 19</th><th rowspan="2">No. of festival &amp; national holidays</th>
        <th rowspan="2">No. of weekly holidays (off) paid for</th><th rowspan="2">Total man-days paid for</th><th rowspan="2">Remarks</th>
    </tr>
    <tr><th>Strike</th><th>Lay off</th><th>Lockout</th><th>Leave with pay</th><th>Leave without pay</th></tr>
    <tr class="colno"><td>1</td><td>2</td><td>3 &amp; 4</td><td>5</td><td>6</td><td>7</td><td>8</td><td>9 &amp; 10</td><td>11</td><td colspan="{{ $dates->count() }}">12</td>
        @foreach (range(13, 24) as $n)<td>{{ $n }}</td>@endforeach</tr>
    @forelse ($rows as $r)
        @php
            $worked = $r['present'];
            $paidLeave = $r['leave'];
            $ph = $r['ph_days'];
            $subtotal = $worked === null ? null : (float) $worked + (float) $paidLeave + (float) $ph;
            // Weekly offs paid: the paid days beyond the days worked, on leave and holidays.
            $offsPaid = $r['paid_days'] === null || $subtotal === null ? null : max(0, (float) $r['paid_days'] - $subtotal);
        @endphp
        <tr>
            <td>{{ $loop->iteration }}</td><td>{{ $r['sr'] }}</td><td style="text-align: left;">{{ $r['name'] }}</td><td class="nw">{{ $r['doj'] }}</td>
            <td>{{ $r['designation'] }}</td><td></td><td></td><td>{{ $r['code'] }}</td>
            <td class="nw">{{ $first->format('d-m-Y') }}<br>{{ $last->format('d-m-Y') }}</td>
            @foreach ($r['days'] as $d)<td class="day">{{ $mark($d) }}</td>@endforeach
            @for ($i = count($r['days']); $i < $dates->count(); $i++)<td class="day"></td>@endfor
            <td><strong>{{ $num($worked) }}</strong></td>
            <td></td><td></td><td></td><td>{{ $num($paidLeave) }}</td><td>{{ $num($r['lop']) }}</td>
            <td>{{ $num($ph) }}</td><td>{{ $num($subtotal) }}</td><td></td><td>{{ $num($offsPaid) }}</td>
            <td><strong>{{ $num($r['paid_days']) }}</strong></td><td></td>
        </tr>
    @empty
        <tr><td colspan="{{ 21 + $dates->count() }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
</table>
</div>
<p class="small">P = Present, P/PH = Present on a public holiday, PH = Public holiday, WO = Weekly off, LOP = Absent (loss of pay), HD = Half day, EL / L = Leave with pay.</p>
