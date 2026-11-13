{{-- MP: Form XXII (Rule 78 (2) (d)), register of advances, from Payroll › Salary advance. --}}
@include('compliance.forms.sheets._mp-head', ['form_no' => 'Form XXII', 'rule' => '[See Rule 78 (2) (d)]', 'heading' => 'Register of Advances'])
@include('compliance.forms.sheets._state-table', ['columns' => [
    ['S.No', fn ($a) => $a['n']], ['Emp. ID', fn ($a) => $a['advance']->employee?->employee_code], ['Name of Workmen', fn ($a) => $a['advance']->employee?->full_name],
    ['Father / Husband Name', fn ($a) => $a['advance']->employee ? \App\Services\Compliance\ComplianceForms::guardian($a['advance']->employee) : ''],
    ['Designation', fn ($a) => $a['advance']->employee?->position?->name], ['Wages period and wages payable', fn ($a) => $month->format('F Y')],
    ['Date and amount of advance given', fn ($a) => $a['advance']->advance_date->format('d-m-Y').' — '.number_format((float) $a['advance']->amount, 2)],
    ['Purpose(s) for which advance made', fn ($a) => __('Salary advance')], ['No. of instalments by which advance to be repaid', fn ($a) => 1],
    ['Date on which last instalment was repaid', fn ($a) => (float) $a['advance']->released_amount >= (float) $a['advance']->amount ? $a['advance']->salary_month->endOfMonth()->format('d-m-Y') : ''],
    ['Remark', null],
], 'rows' => $advances->values()->map(fn ($a, $i) => ['advance' => $a, 'n' => $i + 1])->all(), 'empty' => 'Advance — NIL — for the month of '.$month->format('F Y')])
