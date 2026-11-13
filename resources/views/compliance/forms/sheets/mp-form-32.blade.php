{{-- MP: Form 32 (Rule 130), register of accidents and dangerous occurrences for the year; shares its rows with the Factory Act Form 29. --}}
@php
    $columns = [
        'date' => ['Date of accident', 'date', true], 'notice_at' => ['Date of report to Inspector', 'datetime-local'],
        'nature' => ['Nature of accident or dangerous occurrence', 'text'], 'returned_on' => ['Date of return of injured person to work', 'date'],
        'days_absent' => ['Number of days absent', 'number'],
    ];
    $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d-m-Y') : '';
@endphp
<p class="sub">Form 32</p>
<p class="sub" style="font-weight: 400;">Prescribed under Rule 130</p>
<h1>Register of Accidents and Dangerous Occurrences</h1>
<p class="sub" style="font-size: 16px;">{{ $establishment }} — {{ $year }}</p>
<table class="reg">
    <tr>
        <th>Name of injured person (if any)</th><th>Date of accident or dangerous occurrence</th><th>Date of report (in Form 25) to Inspector</th>
        <th>Nature of accident or dangerous occurrence</th><th>Date of return of injured person to work</th><th>Number of days the injured person was absent from work</th>
    </tr>
    <tr class="colno">@foreach (range(1, 6) as $n)<td>{{ $n }}</td>@endforeach</tr>
    @forelse ($entries as $entry)
        @php $d = $entry->data; @endphp
        <tr>
            <td>{{ $entry->employee?->full_name }} ({{ $entry->employee?->employee_code }})</td><td class="nw">{{ $date($d['date'] ?? null) }}</td>
            <td class="nw">{{ $date($d['notice_at'] ?? null) }}</td><td>{{ $d['nature'] ?? ($d['cause'] ?? '') }}</td>
            <td class="nw">{{ $date($d['returned_on'] ?? null) }}</td><td>{{ $d['days_absent'] ?? '' }}</td>
            @unless ($printing)
                <td style="border: none;">
                    @can('delete-records')
                        <form method="POST" action="{{ route('compliance.entries.destroy', $entry) }}" data-confirm="{{ __('Delete this accident?') }}">
                            @csrf
                            @method('DELETE')
                            <button class="text-xs font-medium text-red-600 hover:underline">{{ __('Delete') }}</button>
                        </form>
                    @endcan
                </td>
            @endunless
        </tr>
    @empty
        <tr><td colspan="6" class="empty">No accidents recorded in {{ $year }}</td></tr>
    @endforelse
</table>
@unless ($printing)
    <p class="small" style="color: #555;">Use <strong>Add Row</strong> to record an accident; it is filed under the year it happened and also shows on the Factory Act Form 29.</p>
    @include('compliance.forms.sheets._entry-form')
@endunless
