{{--
    Heading of the Gujarat Form A / B / C / D registers: the form name and title,
    then the firm (establishment), its owner, the principal employer and the site address.
    Expects: $lines (as _state-head), optional $periodLabel (e.g. "Wage Period"), $showPeriod (default true).
--}}
@include('compliance.forms.sheets._state-head', [
    'lines' => $lines,
    'pairs' => array_values(array_filter([
        ['Name of Establishment', $firmName], ['Name of Owner', $owner],
        ['Principal Employer Name', $company->establishment_name], ['Site Address', $address],
        ['Labour Identification Number (LIN)', $firm?->registration_no],
        ($showPeriod ?? true) ? [$periodLabel ?? 'Month', ($cycleLabel ?? $month->format('F Y'))] : null,
    ])),
])
