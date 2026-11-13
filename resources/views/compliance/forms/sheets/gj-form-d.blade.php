{{-- Gujarat: Form D, attendance register (muster roll): one mark per day of the month and the present days. --}}
@include('compliance.forms.sheets._gj-head', ['lines' => [['Form D', 'h1'], ['Attendance Register', 'sub']], 'periodLabel' => 'For the Period'])
<div class="scroll-x">
<table class="reg">
    <tr>
        <th>Sr No</th><th>Principal Employer</th><th>Sr. Number in Employee register</th><th>Name</th><th>Gender</th><th>Designation</th>
        @foreach (range(1, $month->daysInMonth) as $day)<th class="day">{{ $month->setDay($day)->format('d') }}<br>{{ $month->setDay($day)->format('D')[0] }}</th>@endforeach
        <th>Present Days</th>
    </tr>
    <tr class="colno"><td></td><td>1</td><td>2</td><td>3</td><td>4</td><td>5</td><td colspan="{{ $month->daysInMonth + 1 }}"></td></tr>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $loop->iteration }}</td><td>{{ $company->establishment_name }}</td><td>{{ $r['sr'] }}</td><td style="text-align: left;">{{ $r['name'] }}</td>
            <td>{{ $r['gender'] }}</td><td>{{ $r['designation'] }}</td>
            @foreach ($r['days'] as $d)<td class="day">{{ $d['status'] ?? '' }}</td>@endforeach
            @for ($i = count($r['days']); $i < $month->daysInMonth; $i++)<td class="day"></td>@endfor
            <td><strong>{{ $r['present'] !== null ? rtrim(rtrim(number_format((float) $r['present'], 1), '0'), '.') : '' }}</strong></td>
        </tr>
    @empty
        <tr><td colspan="{{ 7 + $month->daysInMonth }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
</table>
</div>
<p class="small">P = Present, A = Absent, HD = Half day, WO = Weekly off, PH = Public holiday, L = Leave.</p>
