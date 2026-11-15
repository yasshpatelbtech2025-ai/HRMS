{{-- Relieving letter (English), from the firm's "Relieving Letter Balvant gohil". --}}
@php use App\Support\Letters; $on = Letters::date($v['relieved_on'], 'ordinal'); @endphp
<div class="page">
    {!! $head !!}
    <p>{{ Letters::date($v['date'], 'ordinal') }}</p>

    <h1>Relieving Letter</h1>
    <p>Dear {{ $v['title'] }} {{ $v['name'] }},</p>
    <p>This has reference to your letter of resignation, wherein you have requested to be relieved from the services of the company on {{ $on }}.</p>
    <p>We would like to inform you that your resignation is hereby accepted and you are being relieved from the services of the company, with effect from closing office hours of {{ $on }}.</p>
    @if (! empty($v['settled']))
        <p>We also certify that your full and final settlement of account has been cleared with the organization.</p>
    @endif
    <p>Your contributions to the organization and its success will always be appreciated.</p>
    <p>We wish you all the best in your future endeavors.</p>

    {!! $sign('For Srympex Staffing Pvt Ltd.', 'Authorized Signatory') !!}
</div>
