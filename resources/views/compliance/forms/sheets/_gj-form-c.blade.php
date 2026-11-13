{{--
    Gujarat: Form C, one of its four registers (advance, damage or loss, fine, recovery = all of them).
    Advances and loans come from payroll; the rest are typed in with Add Row (kept in the Form C register).
    Expects: $heading, $items, $register.
--}}
@php
    $columns = [
        'type' => ['Recovery Type (Damage/Loss/Fine/Advance/Loans)', 'recovery'], 'particular' => ['Particulars', 'text'], 'date' => ['Date of damage / loss', 'date'],
        'amount' => ['Amount', 'amount'], 'show_cause' => ['Whether show cause issued', 'yesno'], 'heard_by' => ['Explanation heard in presence of', 'text'],
        'installments' => ['Number of Instalments', 'number'], 'first' => ['First Month/Year', 'text'], 'last' => ['Last Month/Year', 'text'],
        'recovered' => ['Date of Complete Recovery', 'date'], 'remarks' => ['Remarks', 'text'],
    ];
    $date = fn ($v) => $v && preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format('d-m-Y') : $v;
    $list = $items->values()->map(fn ($r, $i) => $r + ['n' => $i + 1, 'pe' => $company->establishment_name]);
@endphp
@include('compliance.forms.sheets._gj-head', ['lines' => [['Form C', 'h1'], [$heading, 'sub']]])
@include('compliance.forms.sheets._state-table', [
    'columns' => [
        ['Sr. No.', 'n'], ['Principal Employer Name', 'pe'], ['Sr. Number in Employee Register', 'code'], ['Name', 'name'],
        ...collect($columns)->map(fn ($c, $key) => [$c[0], fn ($r) => in_array($key, ['date', 'recovered'], true) ? $date($r[$key] ?? '') : ($r[$key] ?? ''), $c[1] === 'amount' ? 'money' : '', $c[1] === 'amount'])->values()->all(),
    ],
    'rows' => $list,
    'empty' => $heading.' — NIL — for the month of '.$month->format('F Y'),
])
@unless ($printing)
    @php $typed = $items->filter(fn ($r) => isset($r['entry'])); @endphp
    @if ($typed->isNotEmpty())
        <p class="small">{{ __('Typed-in rows:') }}
            @foreach ($typed as $item)
                @can('delete-records')
                    <form method="POST" action="{{ route('compliance.entries.destroy', $item['entry']) }}" data-confirm="{{ __('Delete this row?') }}" style="display: inline;">
                        @csrf
                        @method('DELETE')
                        <button class="text-xs font-medium text-red-600 hover:underline">{{ __('Delete :name (:type)', ['name' => $item['name'], 'type' => $item['type'] ?? '']) }}</button>
                    </form>
                @endcan
            @endforeach
        </p>
    @endif
    <p class="small">{{ __('Advances and loan instalments come from Payroll automatically; use Add Row for damage, loss and fines.') }}</p>
    @include('compliance.forms.sheets._entry-form', ['leading' => 'sr-name'])
@endunless
