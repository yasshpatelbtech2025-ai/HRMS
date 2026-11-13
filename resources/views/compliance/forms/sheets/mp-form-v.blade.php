{{-- MP: Form V (Rule 29 (5)), muster roll: a mark per day, then working days, festival holidays and total days. --}}
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form V', 'rule' => 'See Rule 29 (5)', 'heading' => 'Muster Roll'])
<div class="scroll-x">
<table class="reg">
    <tr>
        <th rowspan="2">S.No.</th><th rowspan="2">Name of Workman</th><th rowspan="2">Father's / Husband's Name</th><th rowspan="2">Category</th><th rowspan="2">Sex</th>
        <th colspan="{{ $month->daysInMonth }}">Dates</th><th rowspan="2">Working days</th><th rowspan="2">Festival Holiday</th><th rowspan="2">Total Days</th>
    </tr>
    <tr>@foreach (range(1, $month->daysInMonth) as $day)<th class="day">{{ $day }}</th>@endforeach</tr>
    @forelse ($rows as $r)
        @php $working = $r['present'] !== null ? (float) $r['present'] : null; $ph = (float) ($r['ph_days'] ?? 0); @endphp
        <tr>
            <td>{{ $loop->iteration }}</td><td style="text-align: left;">{{ $r['name'] }}</td><td>{{ $r['father'] }}</td><td>{{ $r['designation'] }}</td><td>{{ $r['sex'] }}</td>
            @foreach ($r['days'] as $d)<td class="day">{{ $d['status'] ?? '' }}</td>@endforeach
            @for ($i = count($r['days']); $i < $month->daysInMonth; $i++)<td class="day"></td>@endfor
            <td>{{ $working !== null ? $working + 0 : '' }}</td><td>{{ $ph + 0 }}</td><td><strong>{{ $working !== null ? $working + $ph : '' }}</strong></td>
        </tr>
    @empty
        <tr><td colspan="{{ 8 + $month->daysInMonth }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
</table>
</div>
