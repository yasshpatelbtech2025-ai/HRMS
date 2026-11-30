{{--
    Gujarat Labour Welfare Fund: Form A-1, the half-yearly contribution (₹6 employee + ₹12 employer per
    employee) for the half year ending 30 June or 31 December — the one the chosen month falls in.
    Employees counted: those LWF was deducted from that month, else everyone on the rolls.
--}}
@php
    $ending = $month->month <= 6 ? $month->setMonth(6)->endOfMonth() : $month->setMonth(12)->endOfMonth();
    $deducted = $rows->filter(fn ($r) => ($r['lwf'] ?? 0) > 0 || ($r['employer_lwf'] ?? 0) > 0);
    $count = $deducted->isNotEmpty() ? $deducted->count() : $rows->count();
    $primary = collect($firm?->owners ?? [])->firstWhere('is_primary', true) ?? collect($firm?->owners ?? [])->first();
@endphp
<div class="cert full">
    <h1>Form – A : 1</h1>
    <p class="sub">Employees and Employer Contribution Form for the month ending on {{ $ending->format('d-m-Y') }} (30th June / 31st December)</p>
    <table class="info">
        <tr><td class="label">Account No.</td><td class="sep">:</td><td></td></tr>
        <tr><td class="label">Name of Project / Contractor</td><td class="sep">:</td><td>{{ $company->establishment_name }}</td></tr>
        <tr><td class="label">1) Name of the Factory / Institution</td><td class="sep">:</td><td><strong>{{ $firmName }}</strong></td></tr>
        <tr><td class="label">2) Factory / Institution Email Address</td><td class="sep">:</td><td>{{ $primary['email'] ?? '' }}</td></tr>
        <tr><td class="label">3) Factory / Institution Mobile Number</td><td class="sep">:</td><td>{{ $primary['mobile'] ?? '' }}</td></tr>
        <tr><td class="label">4) Name of the Owner / Employer</td><td class="sep">:</td><td>{{ $owner }}</td></tr>
        <tr><td class="label long">5) Nature of Established Factory / Institution</td><td class="sep">:</td><td>{{ $firm?->establishment_category ?? '' }}</td></tr>
        <tr><td class="label">6) Address of the Factory / Institution</td><td class="sep">:</td><td>{{ $firmAddress }}</td></tr>
        <tr><td class="label long">7) Total number of employees registered in the institution as on {{ $ending->format('d-m-Y') }}</td><td class="sep">:</td><td><strong>{{ $count }}</strong></td></tr>
        <tr><td class="label long">8) (i) Employees / Workers Share @ Rs. 6.00 per Employee / Worker</td><td class="sep">:</td><td>{{ number_format($count * 6, 2) }}</td></tr>
        <tr><td class="label long">(ii) Employer / Owner Share @ Rs. 12.00 per Employee / Worker</td><td class="sep">:</td><td>{{ number_format($count * 12, 2) }}</td></tr>
    </table>
    <p><strong>9) Details of total fund to be paid to the Welfare Commissioner:</strong></p>
    <table class="reg">
        <tr><th>A. Number of Employees</th><th>B. Employer's Share</th><th>C. Employee's Share</th><th>Total</th><th>D. Date of Payment</th><th>E. Mode of Payment (Cash / Cheque / DD)</th></tr>
        <tr><td>{{ $count }}</td><td class="money">{{ number_format($count * 12, 2) }}</td><td class="money">{{ number_format($count * 6, 2) }}</td><td class="money"><strong>{{ number_format($count * 18, 2) }}</strong></td><td></td><td></td></tr>
    </table>
    <p>10) Reasons if the contribution not paid / less paid, if any: ______________________________</p>
    <p style="margin-top: 40px; display: flex; justify-content: space-between;"><span>Date:</span><strong>Signature of Employer</strong></p>
    <p class="small">Note: Cheque / DD should be in favour of "Gujarat Labour Welfare Fund".</p>
</div>
