{{-- Gujarat: Form XIV, employment card (Rule 76), one per employee of the month. MP Form XIV uses it too ($mp). --}}
@forelse ($rows as $r)
    <div class="card14" style="{{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <p class="sub">Form XIV</p>
        <p class="sub">[See Rule 76]</p>
        @isset($mp)<p class="sub">The Madhya Pradesh Contract Labour Rules, 1973</p>@endisset
        <h1>Employment Card</h1>
        <table class="info">
            <tr><td class="label">Name and address of contractor</td><td class="sep">:</td><td><strong>{{ $contractor }}</strong></td></tr>
            <tr><td class="label long">Name and address of establishment in/under which contract is carried on</td><td class="sep">:</td><td><strong>{{ $establishment }}</strong></td></tr>
            <tr><td class="label">Nature of work and location of work</td><td class="sep">:</td><td><strong>{{ $location }}</strong></td></tr>
            <tr><td class="label">Name and address of principal employer</td><td class="sep">:</td><td><strong>{{ $establishment }}</strong></td></tr>
        </table>
        <table class="reg">
            @foreach ([
                'Name of workman' => $r['name'], 'Sl. No. in the register of workmen employed' => $r['sr'], 'Nature of employment / Designation' => $r['designation'],
                'Wage rate (with particulars of unit, in case of piece-work)' => $r['rate_total'] ? number_format($r['rate_total'], 2).' '.($r['rate_per'] === 'Daily' ? 'per day' : 'per month') : '',
                'Wage period' => 'Monthly', 'Tenure of employment' => $r['doj'] ? 'From '.$r['doj'].($r['dol'] ? ' to '.$r['dol'] : '') : '', 'Remarks' => '',
            ] as $label => $value)
                <tr><td class="num">{{ $loop->iteration }}</td><td>{{ $label }}</td><td class="value">{{ $value }}</td></tr>
            @endforeach
        </table>
        <p style="margin-top: 36px; display: flex; justify-content: space-between;"><span>Signature of workman</span><strong><em>Signature of Contractor</em></strong></p>
    </div>
@empty
    <p class="empty">{{ __('No employees for this month.') }}</p>
@endforelse
