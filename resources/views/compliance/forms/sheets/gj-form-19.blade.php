{{-- Gujarat: Form XIX (Rule 78 (1) (b)), wage slip: one per employee paid in the month. --}}
@php
    $paid = $rows->filter(fn ($r) => $r['payslip'])->values();
    $m = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
@forelse ($paid as $r)
    <div class="card14" style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <h1>Form - XIX - [See Rule - 78 (1) (b)] - Wages Slip</h1>
        <table class="reg">
            <tr><td colspan="2" style="text-align: left;">Employee No.: <strong>{{ $r['code'] }}</strong></td><td colspan="2" style="text-align: left;">Month: <strong>{{ $month->format('F Y') }}</strong></td></tr>
            <tr><td colspan="4" style="text-align: left;">Name &amp; Address of Contractor: <strong>{{ $firmName }}</strong>{{ $firmAddress ? ', '.$firmAddress : '' }}</td></tr>
            <tr><td colspan="2" style="text-align: left;">Employee Name: <strong>{{ $r['name'] }}</strong></td><td colspan="2" style="text-align: left;">Designation: <strong>{{ $r['designation'] }}</strong></td></tr>
            <tr><td colspan="2" style="text-align: left;">Nature and Location of Work: <strong>{{ $location }}</strong></td><td style="text-align: left;">ESIC: <strong>{{ $r['esic'] }}</strong></td><td style="text-align: left;">UAN: <strong>{{ $r['uan'] }}</strong></td></tr>
            <tr><td colspan="2" style="text-align: left;">Work Days: <strong>{{ $r['paid_days'] }}</strong> &nbsp; OT Hrs: <strong>{{ $r['ot_hours'] + 0 }}</strong> &nbsp; Leave amount: <strong>{{ $m($r['leave_wages']) }}</strong></td><td colspan="2" style="text-align: left;">DOJ: <strong>{{ $r['doj'] }}</strong></td></tr>
            <tr><th>Earning</th><th>Amount</th><th>Deduction</th><th>Amount</th></tr>
            @foreach ([
                ['Basic + DA', $r['basic_da'], 'Prof. Tax', $r['pt']], ['HRA', $r['hra'], 'PF', $r['pf']], ['OT Earn', $r['overtime'], 'ESIC', $r['esi']],
                ['Other Allowance', $r['special'] + $r['other_earnings'] - $r['arrears'],'G.L.W.F', $r['lwf']], ['Conveyance', $r['conveyance'], 'Advance', $r['advance']],
                ['Wash', $r['washing'], 'Income Tax', $r['tds']], ['Arrears', $r['arrears'], 'Other Ded.', $r['other_deductions']],
                ['Leaves', $r['leave_wages'], '', null], ['Bonus', $r['bonus'], '', null], ['PH Amount', $r['ph_wages'], '', null],
            ] as [$el, $ev, $dl, $dv])
                <tr><td style="text-align: left;">{{ $el }}</td><td class="money">{{ $m($ev) }}</td><td style="text-align: left;">{{ $dl }}</td><td class="money">{{ $dl ? $m($dv) : '' }}</td></tr>
            @endforeach
            <tr><th style="text-align: left;">Gross Earn.</th><th class="money">{{ $m($r['gross']) }}</th><th style="text-align: left;">Total Deductions</th><th class="money">{{ $m($r['total_deductions']) }}</th></tr>
            <tr><td colspan="2"></td><th style="text-align: left;">Net Pay</th><th class="money">{{ $m($r['net']) }}</th></tr>
        </table>
        <p class="small" style="text-align: center;">This is a computer generated pay slip; stamp &amp; signature are not required.</p>
    </div>
@empty
    <p class="empty">{{ __('No salary generated for :month (Payroll › Salary Generate).', ['month' => $month->format('F Y')]) }}</p>
@endforelse
