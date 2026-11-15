{{-- Annexure-A: the salary structure, monthly and yearly (monthly × 12). Kept in English in every language, as in the firm's letters. --}}
@php
    use App\Support\Letters;
    $amount = fn ($key) => (float) ($v[$key] ?? 0);
    $row = fn ($label, $monthly) => ['label' => $label, 'monthly' => $monthly];
    $gross = Letters::gross($v);
    $deductions = Letters::deductions($v);
@endphp
<div class="page">
    {!! $head !!}
    <h1>ANNEXURE-A</h1>
    <table class="annexure">
        <tr class="band"><th colspan="3">Salary Structure</th></tr>
        <tr><td>Name of Employee</td><td colspan="2">{{ $v['name'] }}</td></tr>
        <tr><td>Designation</td><td colspan="2">{{ $v['designation'] }}</td></tr>
        <tr><td>Category</td><td colspan="2">{{ $v['category'] ?? '' }}</td></tr>
        <tr><td>Date of Joining</td><td colspan="2">{{ $v['joining_date'] ? \Carbon\Carbon::parse($v['joining_date'])->format('d-M-y') : '' }}</td></tr>
        <tr><td>UAN</td><td colspan="2">{{ $v['uan'] ?? '' }}</td></tr>
        <tr class="band"><td>Components</td><td class="num">Monthly</td><td class="num">Annually</td></tr>
        @foreach (Letters::EARNINGS as $key)
            <tr><td>{{ Letters::ANNEXURE[$key] }}</td><td class="num">{{ Letters::money($amount($key)) }}</td><td class="num">{{ Letters::money($amount($key) * 12) }}</td></tr>
        @endforeach
        <tr class="band"><td>Gross Earnings (A)</td><td class="num">{{ Letters::money($gross) }}</td><td class="num">{{ Letters::money($gross * 12) }}</td></tr>
        <tr><td colspan="3">&nbsp;</td></tr>
        <tr class="band"><td colspan="3">Deductions</td></tr>
        @foreach (Letters::DEDUCTIONS as $key)
            <tr><td>{{ Letters::ANNEXURE[$key] }}</td><td class="num">{{ $amount($key) ? Letters::money($amount($key)) : '' }}</td><td class="num">{{ $amount($key) ? Letters::money($amount($key) * 12) : '' }}</td></tr>
        @endforeach
        <tr class="band"><td>Total Deductions</td><td class="num">{{ Letters::money($deductions) }}</td><td class="num">{{ Letters::money($deductions * 12) }}</td></tr>
        <tr class="band"><td>Net Payable Salary</td><td class="num">{{ Letters::money($gross - $deductions) }}</td><td class="num">{{ Letters::money(($gross - $deductions) * 12) }}</td></tr>
    </table>
</div>
