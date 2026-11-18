{{--
    Maternity Benefit Act: Form A (Rule 3), muster roll for the month, as Srympex keeps it ("26. Form A Matenity Benefit"):
    no maternity case, so the month's row is 0 days and the rest Nil.
--}}
@php
    $rows = [
        [2, 'Name of the woman and her Father or if married, Husband Name'], [3, 'Date of Appointment'], [4, 'Nature of work'],
        [5, 'Dates with month and year in which she is employed, laid off and not employed'],
        [6, 'Date on which the woman gives notice under Section 6'], [7, 'Date of Discharge or Dismissal, if any.'],
        [8, 'Date of production of proof of pregnancy under section 6'], [9, 'Date of birth of child'],
        [10, 'Date of production of proof of delivery or miscarriage or death'], [11, 'Date of production of proof of illness referred to in section 10'],
        [12, 'Date with the amount of maternity benefit paid in advance of expected delivery'], [13, 'Date with the amount of subsequent payment of maternity benefit.'],
        [14, 'Date with the amount of medical bonus, if paid under section 8'], [15, 'Date with the amount of wages paid on account of leave under section 9.'],
        [16, 'Date with amount of wages paid on account of leave under section 10 and period of leave granted'], [17, 'Name of the person nominated by the woman under section 6'],
        [18, 'If the woman dies, the date of her death, the name of the person to whom maternity benefit and / or other amount was paid, the amount thereof, and the date of payment'],
        [19, 'If the woman dies and the child survives, the name of the person to whom the amount of maternity benefit was paid on behalf of the child and the period for which it was paid'],
        [20, 'Signature of the employer of the establishment authenticating the entries in the muster roll'], [21, 'Remarks column for the use of the Inspector'],
    ];
@endphp
<table class="reg" style="width: 100%;">
    <tr><th colspan="6" style="text-align: center;">Form A (See Rule 3)<br>Muster Roll ( Maternity Benefit Act 1961)</th></tr>
    <tr><td style="width: 6%;"></td><td colspan="3" style="text-align: center;">Name of Establishment</td><td colspan="2" style="text-align: center;">{{ $firmName ?: $company->establishment_name }}</td></tr>
    <tr><td>1</td><td colspan="3" style="text-align: center;">Serial Number</td><td colspan="2" rowspan="4" style="text-align: center; vertical-align: middle;">NO CASE INVOLVED</td></tr>
    @foreach (array_slice($rows, 0, 4) as [$no, $label])
        <tr><td>{{ $no }}</td><td colspan="3" style="text-align: left;">{{ $label }}</td></tr>
    @endforeach
    <tr>
        <td></td><td style="text-align: center;">Month</td><td style="text-align: center;">No. of days employed</td><td style="text-align: center;">No. of days laid off</td>
        <td style="text-align: center;">No. of days not employed</td><td style="text-align: center;">Remarks</td>
    </tr>
    <tr><td></td><td style="text-align: center;">{{ $month->format('M-y') }}</td><td style="text-align: center;">0</td><td style="text-align: center;">0</td><td style="text-align: center;">0</td><td style="text-align: center;">NA</td></tr>
    @foreach (array_slice($rows, 4) as [$no, $label])
        <tr>
            <td>{{ $no }}</td><td colspan="3" style="text-align: left; height: 34px;">{{ $label }}</td>
            @if ($loop->first)<td colspan="2" rowspan="{{ count($rows) - 4 }}" style="text-align: center; vertical-align: middle;">Nil</td>@endif
        </tr>
    @endforeach
</table>
