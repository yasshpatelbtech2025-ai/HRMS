{{--
    Heading of a labour code register: the form name and title, then (as in the client's sheets) the firm
    as the establishment, the client as the employer, the owner, PAN/TAN and LIN.
    Expects: $lines (as _state-head); optional $showMonth (default true).
--}}
@include('compliance.forms.sheets._state-head', [
    'lines' => $lines,
    'pairs' => array_values(array_filter([
        ['Name of the Establishment', $firmName], ['Name of the Employer', $company->establishment_name],
        ['Name of the Owner', $owner], ['PAN / TAN of the Employer', $firm?->pan],
        ['Labour Identification Number (LIN)', $firm?->registration_no],
        ($showMonth ?? true) ? ['Wage period', ($cycleLabel ?? $month->format('F Y'))] : null,
    ])),
])
