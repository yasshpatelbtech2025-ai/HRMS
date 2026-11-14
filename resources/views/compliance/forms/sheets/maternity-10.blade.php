{{--
    Maternity Benefit Act: Form 10, Maternity Benefit Register for the month. One row per woman employed in the month:
    name, appointment date, department, nature of work, days employed and nominee from the records; the rest typed in and
    saved for the month (keys "<employee id>_<column>").
--}}
@php
    $period = $month->format('Y-m');
    $value = fn (string $key, int $width = 110) => view('compliance.forms.sheets._value', ['values' => $values, 'key' => $key, 'width' => $width, 'printing' => $printing])->render();
    $typed = [5 => 'laid_off', 7 => 'notice_on', 8 => 'child_born_on', 9 => 'pregnancy_proof_on', 10 => 'delivery_proof_on', 11 => 'advance_paid',
        12 => 'subsequent_paid', 13 => 'medical_bonus', 14 => 'leave_wages', 16 => 'death_paid', 17 => 'child_paid', 18 => 'remarks'];
    $headings = ['Sl. No.', '1. Name of the Woman', '2. Date of Appointment', '3. Department in which Employed', '4. Nature of Work',
        '5. Dates (Month & Year) on which she is Laid-off and Not Employed', '6. Total Days Employed in the Payment Period',
        '7. Date on which Woman gives Notice under Section 6 of the Maternity Benefit Act, 1961', '8. Date of Birth of Child',
        '9. Date of Production of Proof of Pregnancy under Section 6', '10. Date of Production of Proof of Delivery / Miscarriage / Death',
        '11. Where Maternity Benefit is Paid in Advance before Delivery: Date of Payment & Amount (₹)', '12. Date on which Subsequent Payment of Maternity Benefit is Made & Amount (₹)',
        '13. Where Medical Bonus is Paid: Date of Payment & Amount (₹)', '14. Date on which Wages on Account of Leave are Paid & Amount (₹)',
        '15. Name of the Person Nominated by the Woman', '16. If the Woman Dies: Date of Death, Name of Person Paid, Amount (₹) & Date of Payment',
        '17. If the Woman Dies & Child Survives: Name of Person Paid on Behalf of Child & Period Paid For', '18. Remarks Column for Use of Inspector'];
@endphp
@unless ($printing)
<form method="POST" action="{{ route('compliance.forms.values', [$company, $form]) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="period" value="{{ $period }}">
@endunless
<p style="text-align: center; font-weight: 700; font-size: 18px; margin: 0;">FORM 10</p>
<p style="text-align: center; margin: 2px 0;">[See Rule 12(1) of the Maternity Benefit Rules / Maternity Benefit Act, 1961]</p>
<p style="text-align: center; font-weight: 700; margin: 2px 0 10px;">MATERNITY BENEFIT REGISTER</p>
<table style="width: 100%; margin-bottom: 8px;"><tr>
    <td>Name of Establishment: <strong>{{ $company->establishment_name }}</strong></td>
    <td>Address of Establishment: <strong>{{ $address }}</strong></td>
    <td style="text-align: right;">Month / Year: <strong>{{ $month->format('F Y') }}</strong></td>
</tr></table>
<table class="reg">
    <tr>@foreach ($headings as $heading)<th>{{ $heading }}</th>@endforeach</tr>
    <tr class="colno">@foreach ($headings as $heading)<td>({{ $loop->index }})</td>@endforeach</tr>
    @forelse ($rows as $r)
        @php $id = $r['employee']->id; @endphp
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td style="text-align: left;">{{ $r['name'] }}</td>
            <td>{{ $r['doj'] }}</td>
            <td>{{ $r['department'] }}</td>
            <td>{{ $r['designation'] }}</td>
            @foreach (range(5, 18) as $column)
                @if ($column === 6)
                    <td>{{ $r['paid_days'] }}</td>
                @elseif ($column === 15)
                    <td>{{ $r['nominee'] }}</td>
                @else
                    <td>{!! $value($id.'_'.$typed[$column]) !!}</td>
                @endif
            @endforeach
        </tr>
    @empty
        @foreach (range(1, 5) as $sl)
            <tr style="height: 32px;"><td>{{ $sl }}</td>@foreach (range(1, 18) as $column)<td></td>@endforeach</tr>
        @endforeach
    @endforelse
</table>
<table style="width: 100%; margin-top: 28px;"><tr>
    <td>Signature of Employer / Authorised Signatory: _______________________</td>
    <td style="text-align: right;">Signature &amp; Seal of Inspector: _______________________</td>
</tr></table>
@unless ($printing)
    <p class="small" style="color: #555;">{{ __('Women employed in the month are listed from the employee records; columns 1–4, 6 and 15 come from the records and the rest are typed in and saved for the month.') }}</p>
    @include('compliance.forms.sheets._save', ['period' => $period])
</form>
@endunless
