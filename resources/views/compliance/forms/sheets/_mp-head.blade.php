{{--
    Heading of an MP register: form number, rule, "The Madhya Pradesh Contract Labour Rules, 1973", title,
    then the contractor, establishment, work location, principal employer, immediate employer and month.
    Expects: $form_no, $rule, $heading; optional $showMonth (default true).
--}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [[$form_no, 'sub'], [$rule, 'sub'], ['The Madhya Pradesh Contract Labour Rules, 1973', 'sub'], [$heading, 'h1']],
    'pairs' => array_values(array_filter([
        ['Name and address of contractor', $contractor], ['Name and address of establishment in/under which contract is carried on', $establishment],
        ['Nature and location of work', $location], ['Name and address of principal employer', $establishment],
        ['Name of immediate employer', $firmName], ($showMonth ?? true) ? ['Month / Year', ($cycleLabel ?? $month->format('F Y'))] : null,
    ])),
])
