{{-- Experience letter (English), from the firm's "Experience letter for Amresh shah". --}}
@php
    use App\Support\Letters;
    [$he, $his] = match ($v['pronoun'] ?? '') { 'she' => ['She', 'her'], 'he' => ['He', 'his'], default => ['He/She', 'his/her'] };
@endphp
<div class="page">
    {!! $head !!}
    <p>Date: {{ $fill(Letters::date($v['date'], 'ordinal'), 'date') }}</p>

    <h1>TO WHOMSOEVER IT MAY CONCERN</h1>
    <p>This is to certify that {{ $fill($v['title'], 'title') }} {{ $fill($v['name'], 'name') }} had joined Srympex Staffing Private Limited on {{ $fill(Letters::date($v['joining_date'], 'ordinal'), 'joining_date') }}. {{ $fill($he, 'he') }} was deputed at {{ $fill($v['work_location'], 'work_location') }}.</p>
    <p>{{ $fill(ucfirst($his), null) }} designation at the time of leaving Srympex Staffing Private Limited was {{ $fill($v['designation'], 'designation') }}. {{ $fill($he, 'he') }} has been relieved from the services of the company with effect from the closing hours of {{ $fill(Letters::date($v['relieved_on'], 'ordinal'), 'relieved_on') }}.</p>
    <p>We thank for {{ $fill($his, 'his') }} efforts and contribution during tenure with us and we wish all the best for {{ $fill($his, 'his') }} future endeavors.</p>

    {!! $sign('For Srympex Staffing Private Limited', 'Authorized Signatory') !!}
</div>
