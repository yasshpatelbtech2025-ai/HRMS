{{--
    Heading of a state register (Gujarat / MP sets): title lines, then the
    establishment details as label : value pairs in two columns.
    Expects: $lines (list of [text, class]: 'h1', 'sub' or 'caption'), $pairs (list of [label, value]).
--}}
@foreach ($lines as [$text, $class])
    @if ($class === 'h1')<h1>{{ $text }}</h1>@else<p class="{{ $class }}">{{ $text }}</p>@endif
@endforeach
@if (! empty($pairs))
    <table class="info">
        @foreach (array_chunk($pairs, 2) as $pair)
            <tr>
                @foreach ($pair as [$label, $value])
                    <td class="label{{ mb_strlen($label) > 45 ? ' long' : '' }}">{{ $label }}</td><td class="sep">:</td><td>{{ filled($value) ? $value : '' }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>
@endif
