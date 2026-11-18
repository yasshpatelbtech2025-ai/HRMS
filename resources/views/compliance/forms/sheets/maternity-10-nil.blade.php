{{--
    Maternity Benefit Act: Form 10 (Rule 12(1)), the maternity benefit register for the month as a list, as Srympex
    files it when there is no case ("Form 10 Maternity benefit register"): every entry Nil.
--}}
@php
    $items = [
        'Name of the woman', 'Date of appointment', 'Department in which employed', 'Nature of work',
        'Dates (with month and year) on which she is laid off and not employed', 'Total days employed in the payment period',
        'Date on which woman gives notice under section 6 of the Maternity Benefit Act, 1961', 'Date of birth of child',
        'Date of production of proof of pregnancy under section 6 of the Maternity Benefit Act, 1961',
        'Date of production of proof of delivery / miscarriage / death under section 6 of the Maternity Benefit Act, 1961',
        'Where the maternity benefit is paid in advance before delivery, the date on which it is paid and the amount thereof',
        'Date on which subsequent payment of maternity benefit is made and the amount thereof', 'Where the medical bonus is paid, the date on which it is paid and the amount thereof',
        'Date on which wages on account of leave are paid and amount thereof', 'Name of the person nominated by the woman',
        'If the woman dies, the date of her death, the name of the person to whom maternity benefit and/or other amount was paid, the amount thereof, and the date of payment',
        'If the woman dies and the child survives, the name of the person to whom the amount of maternity benefit was paid on behalf of the child and the period for which it was paid',
        'Remarks column for the use of Inspector',
    ];
@endphp
<div style="max-width: 680px; margin: 0 auto; font-size: 14px;">
    <p style="text-align: center; font-weight: 700; font-size: 16px; margin: 0;">FORM 10</p>
    <p style="text-align: center; font-weight: 700; margin: 4px 0;">[Rule 12 (1)]</p>
    <p style="text-align: center; font-weight: 700; margin: 4px 0 18px;">Maternity Benefit Register</p>
    <p style="margin: 0 0 4px;"><strong>Name of Establishment:</strong> {{ $company->establishment_name }}</p>
    <p style="margin: 0 0 12px;"><strong>Month - {{ $month->format('F-Y') }}</strong></p>
    <ol style="margin: 0; padding-left: 22px; line-height: 1.6;">
        @foreach ($items as $item)
            <li>{{ $item }}. Nil</li>
        @endforeach
    </ol>
</div>
