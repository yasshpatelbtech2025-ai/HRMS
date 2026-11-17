<x-mail::message>
@if (filled($note))
{!! nl2br(e($note)) !!}
@else
{{ __('Please find your letter attached.') }}
@endif

{{ __('Regards,') }}<br>
{{ config('mail.from.name') }}
</x-mail::message>
