{{-- Warning letter for misconduct (English), from the firm's "Warning letter". --}}
@php use App\Support\Letters; @endphp
<div class="page">
    {!! $head !!}
    <p style="margin:0">{{ $fill($v['place'], 'place') }}</p>
    <p>{{ $fill(Letters::date($v['date']), 'date') }}</p>

    <p style="margin-top:12px">{{ $fill($v['title'], 'title') }} {{ $fill($v['name'], 'name') }},</p>

    <p class="subject">Subject: {{ $fill($v['subject'], 'subject') }}</p>
    <p>We have received a complaint from our client about your behaviour in the workplace. The complaint alleges that you have {{ $fill(rtrim(trim((string) $v['incident']), '.'), 'incident') }}@if ($v['incident_date']) on {{ $fill(\Carbon\Carbon::parse($v['incident_date'])->format('d-F-Y'), 'incident_date') }}@endif. Such behaviour is a violation of our company's policies and code of conduct.</p>
    <p>We take these matters very seriously and expect all employees to act professionally at all times. Your behaviour has caused disruption in the workplace, and we cannot tolerate such misconduct. We expect all employees to follow the company's policies and to behave cordially with each other.</p>
    <p>This letter is to inform you that we are issuing you a formal warning regarding your misconduct. Please note that this warning will be placed in your personnel file. If such misconduct occurs again in the future, we will be forced to take further disciplinary action, which may include termination of your employment.</p>
    <p>We hope that you understand the seriousness of this issue and take the necessary steps to correct your behaviour. If you have any questions or concerns, feel free to discuss them with us.</p>

    {!! $sign('For Srympex Staffing Pvt Ltd', 'Authorised Signatory') !!}
</div>
