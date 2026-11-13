{{--
    A state register's table: one row per item of $rows, columns from
    $columns, the column numbers row, and a total row for summed columns.
    Expects: $columns (list of [heading, key|closure|null, 'money'|'num'|'' , total?]), $rows,
    optional $groups (list of [heading, span]), $numbers (bool, default true), $empty (message), $after (closure → extra rows html).
--}}
@php
    $value = fn ($row, $key) => $key instanceof \Closure ? $key($row) : ($key === null ? '' : ($row[$key] ?? ''));
    $show = fn ($v, $type) => $v === null || $v === '' ? '' : match ($type) {
        'money' => number_format((float) $v, 2),
        'num' => is_numeric($v) ? rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') : $v,
        default => $v,
    };
    $totals = collect($columns)->contains(fn ($c) => $c[3] ?? false);
@endphp
<div class="scroll-x">
<table class="reg">
    @isset($groups)
        <tr>@foreach ($groups as [$heading, $span])<th colspan="{{ $span }}">{{ $heading }}</th>@endforeach</tr>
    @endisset
    <tr>@foreach ($columns as $c)<th>{{ $c[0] }}</th>@endforeach</tr>
    @if ($numbers ?? true)
        <tr class="colno">@foreach ($columns as $c)<td>{{ $loop->iteration }}</td>@endforeach</tr>
    @endif
    @forelse ($rows as $row)
        <tr>@foreach ($columns as $c)<td class="{{ ($c[2] ?? '') === 'money' ? 'money' : '' }}">{{ $show($value($row, $c[1] ?? null), $c[2] ?? '') }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}" class="empty">{{ $empty ?? __('No entries for this month.') }}</td></tr>
    @endforelse
    @if ($totals && count($rows))
        <tr>
            @foreach ($columns as $i => $c)
                <td><strong>{{ $i === 0 ? __('Total') : (($c[3] ?? false) ? $show(collect($rows)->sum(fn ($r) => (float) $value($r, $c[1])), $c[2] ?? '') : '') }}</strong></td>
            @endforeach
        </tr>
    @endif
</table>
</div>
