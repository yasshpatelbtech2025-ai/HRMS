{{--
    A typed-in register in a state set (fines, damage or loss): Sr, name, father, designation, then $columns
    (key => [label, type]) from the saved rows ($items), "NIL" when none, and on screen the Add Row form.
    Optional $withCode adds the employee ID after Sr. No. (MP registers).
    Expects: $columns, $items, $nil, $month, $company, $form, $printing, $employeeOptions.
--}}
@include('compliance.forms.sheets._state-table', [
    'columns' => [['SR. No.', 'n'], ...(($withCode ?? false) ? [['Emp. ID', 'code']] : []), ['Name of workman', 'name'], ["Father's / husband's name", 'father'], ['Designation / Nature of employment', 'designation'],
        ...collect($columns)->map(fn ($c, $key) => [$c[0], fn ($r) => $c[1] === 'date' && ! empty($r[$key]) ? \Carbon\Carbon::parse($r[$key])->format('d-m-Y') : ($r[$key] ?? ''), $c[1] === 'amount' ? 'money' : '', $c[1] === 'amount'])->values()->all()],
    'rows' => $items->values()->map(fn ($r, $i) => $r + ['n' => $i + 1])->all(),
    'empty' => $nil.' — NIL — for the month of '.$month->format('F Y'),
])
@unless ($printing)
    @if ($items->isNotEmpty())
        <p class="small">{{ __('Saved rows:') }}
            @foreach ($items as $item)
                @can('delete-records')
                    <form method="POST" action="{{ route('compliance.entries.destroy', $item['entry']) }}" data-confirm="{{ __('Delete this row?') }}" style="display: inline;">
                        @csrf
                        @method('DELETE')
                        <button class="text-xs font-medium text-red-600 hover:underline">{{ __('Delete row :n', ['n' => $loop->iteration]) }}</button>
                    </form>
                @endcan
            @endforeach
        </p>
    @endif
    @include('compliance.forms.sheets._entry-form', ['leading' => 'name-father-designation'])
@endunless
