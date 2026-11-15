{{-- Experience letter (English), from the firm's "Experience letter for Amresh shah". --}}
@php
    use App\Support\Letters;
    [$he, $his] = $v['pronoun'] === 'she' ? ['She', 'her'] : ['He', 'his'];
@endphp
<div class="page">
    {!! $head !!}
    <p>Date: {{ Letters::date($v['date'], 'ordinal') }}</p>

    <h1>TO WHOMSOEVER IT MAY CONCERN</h1>
    <p>This is to certify that {{ $v['title'] }} {{ $v['name'] }} had joined Srympex Staffing Private Limited on {{ Letters::date($v['joining_date'], 'ordinal') }}. {{ $he }} was deputed at {{ $v['work_location'] }}.</p>
    <p>{{ ucfirst($his) }} designation at the time of leaving Srympex Staffing Private Limited was {{ $v['designation'] }}. {{ $he }} has been relieved from the services of the company with effect from the closing hours of {{ Letters::date($v['relieved_on'], 'ordinal') }}.</p>
    <p>We thank for {{ $his }} efforts and contribution during tenure with us and we wish all the best for {{ $his }} future endeavors.</p>

    {!! $sign('For Srympex Staffing Private Limited', 'Authorized Signatory') !!}
</div>
