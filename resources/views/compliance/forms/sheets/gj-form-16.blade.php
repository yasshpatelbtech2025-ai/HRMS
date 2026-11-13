{{-- Gujarat: Form XVI, muster roll (Rule 78 (1) (a) (i)). --}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Form XVI', 'sub'], ['[See rule 78 (1) (a) (i)]', 'sub'], ['Muster Roll', 'h1']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of establishment in/under which contract is carried on', $establishment],
        ['Nature and location of work', $location], ['Name and address of principal employer', $establishment], ['For the month of', $month->format('F Y')]],
])
<div class="scroll-x">
<table class="reg">
    <tr><th rowspan="2">Sr. No.</th><th rowspan="2">Name of workman</th><th rowspan="2">Father's / Husband's name</th><th rowspan="2">Sex</th>
        <th colspan="{{ $month->daysInMonth }}">Dates</th><th rowspan="2">Remarks</th></tr>
    <tr>@foreach (range(1, $month->daysInMonth) as $day)<th class="day">{{ $day }}</th>@endforeach</tr>
    <tr class="colno"><td>1</td><td>2</td><td>3</td><td>4</td><td colspan="{{ $month->daysInMonth }}">5</td><td>6</td></tr>
    @forelse ($rows as $r)
        <tr><td>{{ $r['sr'] }}</td><td>{{ $r['name'] }}</td><td>{{ $r['father'] }}</td><td>{{ $r['gender'] }}</td>
            @include('compliance.forms.sheets._grid', ['days' => $r['days']])<td></td></tr>
    @empty
        <tr><td colspan="{{ 5 + $month->daysInMonth }}" class="empty">{{ __('No employees for this month.') }}</td></tr>
    @endforelse
</table>
</div>
