{{-- Labour code: Form 14, attendance register (muster roll): a mark per day and the days worked. --}}
@include('compliance.forms.sheets._lc-head', ['lines' => [['Form 14', 'h1'], ['Attendance Register (Muster Roll)', 'sub']]])
<div class="scroll-x">
<table class="reg">
    <tr>
        <th>Sr. No.</th><th>Name</th><th>Father's / Husband's name</th><th>Date of appointment</th>
        @foreach ($dates as $date)<th class="day">{{ $date->format('j') }}</th>@endforeach
        <th>Total</th>
    </tr>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $loop->iteration }}</td><td style="text-align: left;">{{ $r['name'] }}</td><td>{{ $r['father'] }}</td><td class="nw">{{ $r['doj'] }}</td>
            @foreach ($r['days'] as $d)<td class="day">{{ ($d['status'] ?? '') === 'WO' ? 'W/O' : ($d['status'] ?? '') }}</td>@endforeach
            @for ($i = count($r['days']); $i < $dates->count(); $i++)<td class="day"></td>@endfor
            <td><strong>{{ $r['paid_days'] !== null ? $r['paid_days'] + 0 : '' }}</strong></td>
        </tr>
    @empty
        <tr><td colspan="{{ 5 + $dates->count() }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
</table>
</div>
