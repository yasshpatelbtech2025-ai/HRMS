{{-- Annexure-A: the salary structure, monthly and yearly (monthly × 12). Kept in English in every language, as in the firm's letters. --}}
@php
    use App\Support\Letters;
    $amount = fn ($key) => (float) ($v[$key] ?? 0);
    $row = fn ($label, $monthly) => ['label' => $label, 'monthly' => $monthly];
    $gross = Letters::gross($v);
    $deductions = Letters::deductions($v);
    // Typed-in (Others) letters leave an amount not given empty, to be written in.
    $money = fn ($n) => $blank && ! (float) $n ? '' : Letters::money($n);
@endphp
<div class="page">
    {!! $head !!}
    <h1>ANNEXURE-A</h1>
    <table class="annexure">
        <tr class="band"><th colspan="3">Salary Structure</th></tr>
        <tr><td>Name of Employee</td><td colspan="2">{{ $fill($v['name'], 'name') }}</td></tr>
        <tr><td>Designation</td><td colspan="2">{{ $fill($v['designation'], 'designation') }}</td></tr>
        <tr><td>Category</td><td colspan="2">{{ $fill($v['category'] ?? '', 'category') }}</td></tr>
        <tr><td>Date of Joining</td><td colspan="2">{{ $fill($v['joining_date'] ? \Carbon\Carbon::parse($v['joining_date'])->format('d-M-y') : '', 'joining_date_annexure') }}</td></tr>
        <tr><td>UAN</td><td colspan="2">{{ $fill($v['uan'] ?? '', 'uan') }}</td></tr>
        <tr class="band"><td>Components</td><td class="num">Monthly</td><td class="num">Annually</td></tr>
        @foreach (Letters::EARNINGS as $key)
            <tr><td>{{ Letters::ANNEXURE[$key] }}</td><td class="num">{{ $fill($money($amount($key)), null) }}</td><td class="num">{{ $fill($money($amount($key) * 12), null) }}</td></tr>
        @endforeach
        <tr class="band"><td>Gross Earnings (A)</td><td class="num">{{ $fill($money($gross), null) }}</td><td class="num">{{ $fill($money($gross * 12), null) }}</td></tr>
        <tr><td colspan="3">&nbsp;</td></tr>
        <tr class="band"><td colspan="3">Deductions</td></tr>
        @foreach (Letters::DEDUCTIONS as $key)
            <tr><td>{{ Letters::ANNEXURE[$key] }}</td><td class="num">{{ $fill($amount($key) ? $money($amount($key)) : '', null) }}</td><td class="num">{{ $fill($amount($key) ? $money($amount($key) * 12) : '', null) }}</td></tr>
        @endforeach
        <tr class="band"><td>Total Deductions</td><td class="num">{{ $fill($money($deductions), null) }}</td><td class="num">{{ $fill($money($deductions * 12), null) }}</td></tr>
        <tr class="band"><td>Net Payable Salary</td><td class="num">{{ $fill($money($gross - $deductions), null) }}</td><td class="num">{{ $fill($money(($gross - $deductions) * 12), null) }}</td></tr>
    </table>
</div>
