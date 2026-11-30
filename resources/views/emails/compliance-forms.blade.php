<x-mail::message>
{{ trans_choice('{1} Please find your :titles attached.|[2,*] Please find attached: :titles.', count($files), ['titles' => collect($files)->pluck('title')->implode(', ')]) }}

{{ __('Regards,') }}<br>
{{ config('mail.from.name') }}
</x-mail::message>
