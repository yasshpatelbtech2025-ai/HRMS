{{-- Gujarat: Form 22, register of advances (Rule 78 (2) (a)), from Payroll › Salary advance. --}}
@include('compliance.forms.sheets._state-head', [
    'lines' => [['Register of Advance', 'h1'], ['Form No. 22 [See rule 78 (2) (a)]', 'sub']],
    'pairs' => [['Name and address of contractor', $contractor], ['Name and address of principal employer', $establishment], ['Nature and location of work', $location], ['For the month of', $month->format('F Y')]],
])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['SR. No.', fn ($a) => $a['n']], ['Name of workman', fn ($a) => $a['advance']->employee?->full_name], ["Father's / husband's name", fn ($a) => $a['advance']->employee ? \App\Services\Compliance\ComplianceForms::guardian($a['advance']->employee) : ''],
    ['Name of employment / Designation', fn ($a) => $a['advance']->employee?->position?->name], ['Wage period and wages payable', fn ($a) => $month->format('F Y')],
    ['Date & amount of advance given', fn ($a) => $a['advance']->advance_date->format('d-m-Y').' — '.number_format((float) $a['advance']->amount, 2)],
    ['Purpose(s) for which advance made', fn ($a) => __('Salary advance')], ['No. of instalments by which advance to be repaid', fn ($a) => 1],
    ['Date & amount of each instalment repaid', fn ($a) => (float) $a['advance']->released_amount > 0 ? $a['advance']->salary_month->endOfMonth()->format('d-m-Y').' — '.number_format((float) $a['advance']->released_amount, 2) : ''],
    ['Date on which last instalment was repaid', fn ($a) => (float) $a['advance']->released_amount >= (float) $a['advance']->amount ? $a['advance']->salary_month->endOfMonth()->format('d-m-Y') : ''],
    ['Remarks', null],
], 'rows' => $advances->values()->map(fn ($a, $i) => ['advance' => $a, 'n' => $i + 1])->all(), 'empty' => 'Advance — NIL — for the month of '.$month->format('F Y')])
