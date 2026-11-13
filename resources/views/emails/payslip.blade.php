<x-mail::message>
{{ __('Dear :name,', ['name' => $payslip->employee->full_name]) }}

{{ __('Your pay slip for :month is attached.', ['month' => $payslip->month->format('F Y')]) }}

**{{ __('Net pay') }}: ₹ {{ number_format((float) $payslip->net_pay, 2) }}**

{{ __('If anything in it looks wrong, please contact your HR office.') }}

{{ __('Regards,') }}<br>
{{ config('mail.from.name') }}
</x-mail::message>
