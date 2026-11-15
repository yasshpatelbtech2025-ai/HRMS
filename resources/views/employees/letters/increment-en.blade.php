{{-- Increment letter (English), from the firm's "Increment Letter". --}}
@php use App\Support\Letters; @endphp
<div class="page">
    {!! $head !!}
    <p>{{ $fill(Letters::date($v['date']), 'date') }}</p>

    <p style="margin:0">{{ $fill($v['name'], 'name') }},</p>
    <p>{{ $fill($v['designation'], 'designation') }}</p>

    <p class="subject">Subject: Letter of Increment</p>
    <p>Dear {{ $fill($v['name'], 'name') }},</p>
    <p>We are pleased to inform you that, in recognition of your good performance, dedication, and contribution in your assigned role, the Management has decided to grant you a salary increment.</p>
    <p>Accordingly, your compensation has been revised, and the revised compensation will be effective from {{ $fill(Letters::date($v['effective_from'], 'ordinal-short'), 'effective_from') }}.</p>
    <p>Please note that your take-home salary will be ₹{{ $fill(Letters::rupees($v['salary'], true), 'salary') }}/- (Rupees {{ $fill($v['salary_words'], 'salary_words') }}) per month.</p>
    <p>All other terms and conditions of your employment shall remain unchanged and continue to be governed by the terms specified in your offer letter.</p>
    <p>We appreciate your continued efforts and contribution to the organization and look forward to your continued commitment and improved performance in the future.</p>
    <p>We wish you all the best in your continued association with the organization.</p>

    {!! $sign('For Srympex Staffing Pvt Ltd', 'Authorized Signatory') !!}
</div>
