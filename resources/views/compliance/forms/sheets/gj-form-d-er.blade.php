{{--
    Equal Remuneration Act: Form D (Rule 6), register kept by the employer — the month's employees grouped by
    designation, men and women counted, with the rate of remuneration and its components (Gujarat and MP sets).
--}}
@php
    $groups = $rows->groupBy(fn ($r) => $r['designation'] ?: '—')->map(function ($g, $designation) {
        $rate = fn (string $key) => $g->pluck($key)->filter(fn ($v) => $v > 0)->unique()->map(fn ($v) => number_format($v, 2))->implode(' / ');

        return [
            'category' => $designation, 'men' => $g->where('sex', 'M')->count(), 'women' => $g->where('sex', 'F')->count(),
            'rate' => $rate('rate_total'), 'basic' => $rate('rate_basic'), 'da' => $rate('rate_da'), 'hra' => $rate('rate_hra'),
            'other' => $g->map(fn ($r) => $r['rate_conveyance'] + $r['rate_special'] + $r['rate_washing'] + $r['rate_other'])->filter()->unique()->map(fn ($v) => number_format($v, 2))->implode(' / '),
            'per' => $g->pluck('rate_per')->unique()->implode(' / '),
        ];
    })->values();
@endphp
<p class="sub">Equal Remuneration Act</p>
<h1>Form D</h1>
<p class="sub">See Rule 6</p>
<p class="sub" style="font-weight: 400;">Register to be maintained by the employer under Rule 6 of the Equal Remuneration Rules, 1976</p>
<table class="info">
    <tr><td class="label">Name of the Establishment with full address</td><td class="sep">:</td><td>{{ $firmName }}{{ $firmAddress ? ', '.$firmAddress : '' }} — at {{ $establishment }}</td></tr>
    <tr><td class="label">Total number of workers employed</td><td class="sep">:</td><td>{{ $rows->count() }}</td></tr>
    <tr><td class="label">Total number of men workers employed</td><td class="sep">:</td><td>{{ $rows->where('sex', 'M')->count() }}</td></tr>
    <tr><td class="label">Total number of women workers employed</td><td class="sep">:</td><td>{{ $rows->where('sex', 'F')->count() }}</td></tr>
    <tr><td class="label">For the month of</td><td class="sep">:</td><td>{{ $month->format('F Y') }}</td></tr>
</table>
@include('compliance.forms.sheets._state-table', [
    'groups' => [['', 6], ['Components of remuneration', 4]],
    'columns' => [
        ['Category of workers', 'category'], ['Brief description of work', 'category'], ['No. of men employed', 'men', 'num', true], ['No. of women employed', 'women', 'num', true],
        ['Rate of remuneration paid', fn ($g) => $g['rate'] ? $g['rate'].' ('.$g['per'].')' : ''], ['Basic wage or salary', 'basic'],
        ['Dearness allowance', 'da'], ['House rent allowance', 'hra'], ['Other allowances', 'other'], ['Cash value of concessional supply of essential commodities', fn ($g) => 'Nil'],
    ],
    'rows' => $groups,
    'empty' => __('No employees for this month.'),
])
