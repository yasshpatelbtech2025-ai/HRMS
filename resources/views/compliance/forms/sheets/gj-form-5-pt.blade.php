{{--
    Gujarat PT: Form V (Rule 11), return of tax payable by the employer for the month: employees by
    salary range (below ₹12,000 none, ₹12,000 and above ₹200) from the month's payslips.
--}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip']);
    $taxed = $paid->filter(fn ($r) => ($r['pt'] ?? 0) > 0);
    $slabs = [['i) Range up to Rs 12,000/-', $paid->count() - $taxed->count(), 0, 0], ['ii) Range from Rs. 12,000/- & Above', $taxed->count(), 200, $taxed->sum('pt')]];
    $total = $taxed->sum('pt');
    $words = class_exists(\NumberFormatter::class) ? ucfirst((new \NumberFormatter('en_IN', \NumberFormatter::SPELLOUT))->format($total)).' only' : '';
@endphp
<div class="cert full">
    <h1>Form - V</h1>
    <p class="sub">(See Rule 11)</p>
    <p class="sub">Returns of Tax Payable by Employer</p>
    <p class="sub" style="font-weight: 400;">under sub-section (1) of Section 6 of the Gujarat State Tax on Professions, Trades, Callings and Employments Act, 1976</p>
    <table class="info">
        <tr><td class="label">Return of tax payable for the month ending on</td><td class="sep">:</td><td><strong>{{ $month->endOfMonth()->format('d-m-Y') }}</strong></td></tr>
        <tr><td class="label">Name of the employer</td><td class="sep">:</td><td>{{ $firmName }} / {{ $company->establishment_name }}</td></tr>
        <tr><td class="label">Address</td><td class="sep">:</td><td>{{ $firmAddress }}</td></tr>
        <tr><td class="label">Registration Certificate No.</td><td class="sep">:</td><td></td></tr>
    </table>
    <p>Number of employees during the month in respect of whom the tax is payable is as under:</p>
    <table class="reg">
        <tr><th>Employees whose monthly salaries or wages or both are</th><th>Number of Employees</th><th>Rate of Tax per month Rs.</th><th>Amount of Tax deducted Rs.</th></tr>
        @foreach ($slabs as [$label, $count, $rate, $tax])
            <tr><td style="text-align: left;">{{ $label }}</td><td>{{ $count }}</td><td>{{ $rate }}</td><td class="money">{{ number_format($tax, 2) }}</td></tr>
        @endforeach
        <tr><td colspan="3" style="text-align: left;"><strong>Total Rs.</strong></td><td class="money"><strong>{{ number_format($total, 2) }}</strong></td></tr>
        <tr><td colspan="3" style="text-align: left;">Add: Simple interest payable (if any) on the above amount at two percent per month or part thereof (vide section 11 of the Act)</td><td></td></tr>
        <tr><td colspan="3" style="text-align: left;"><strong>GRAND TOTAL Rs.</strong> {{ $words }}</td><td class="money"><strong>{{ number_format($total, 2) }}</strong></td></tr>
    </table>
    @if ($paid->isEmpty() && ! $printing)
        <p class="small" style="color: #b45309;">No salary has been generated for {{ $month->format('F Y') }} yet (Payroll › Salary Generate), so the counts are 0.</p>
    @endif
    <p>Amount paid ……………………… under Challan No ……………… Dated ………………</p>
    <p>I certify that all the employees who are liable to pay the tax in my employ during the period of return have been covered by the foregoing particulars. I also certify that the necessary revision in the amount of tax deductible from the salary or wages of the employees on account of variation in the salary or wages earned by them has been made wherever necessary.</p>
    <p>I, Shri {{ $owner ?: '………………' }} solemnly declare that the above statements are true to the best of my knowledge and belief.</p>
    <p style="margin-top: 32px; display: flex; justify-content: space-between;"><span>Place: {{ $firm?->district ?? '' }}<br>Date:</span><span style="text-align: right;">Signature ………………………<br>(Employer)<br>Status ………………………</span></p>
    <p class="sub" style="margin-top: 24px;">(For Office Use Only)</p>
    <p>The return is accepted on verification.</p>
</div>
