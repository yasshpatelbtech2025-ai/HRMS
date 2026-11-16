{{-- Transfer letter (English), from the firm's "Transfer Letter": with a new salary ($revised) or with the salary unchanged. --}}
@php use App\Support\Letters; @endphp
<div class="page">
    {!! $head !!}
    <p>{{ $fill(Letters::date($v['date']), 'date') }}</p>

    @include('employees.letters._addressee', ['prefix' => $v['title'] ?? 'Mr.'])
    @if (! empty($v['mobile']) || $blank)<p style="margin:0">Mob. No.: {{ $fill($v['mobile'] ?? '', 'mobile') }}</p>@endif

    <p class="subject" style="margin-top:16px">Subject: Transfer Letter</p>
    <p>Dear {{ $fill($v['title'] ?? 'Mr.', 'title') }} {{ $fill($v['name'], 'name') }},</p>
    <p>This is to inform you that, with effect from {{ $fill(Letters::date($v['transfer_from']), 'transfer_from') }}, you are hereby transferred to {{ $fill($v['transfer_to'], 'transfer_to') }}, and your designation will be {{ $fill($v['designation'], 'designation') }}.</p>
    <p>Your salary and other terms of employment shall be as follows:</p>
    @if ($revised)
        <p><b>a)</b> Your monthly take-home remuneration shall be Rs. {{ $fill(Letters::rupees($v['salary'], true), 'salary') }}/- (Rupees {{ $fill($v['salary_words'], 'salary_words') }}) per month.</p>
    @else
        <p><b>a)</b> Your existing monthly take-home remuneration shall remain unchanged and will continue as per the terms of your existing appointment letter.</p>
    @endif
    <p><b>b)</b> All other terms and conditions of your employment shall remain unchanged and shall continue to be governed by the terms and conditions stipulated in your appointment letter.</p>
    <p>You are requested to report at the transferred location from the effective date mentioned above and extend your full cooperation in carrying out your duties and responsibilities.</p>
    <p>We wish you continued success in your new assignment.</p>

    {!! $sign('For, Srympex Staffing Private Limited', 'Authorized Signatory') !!}

    <div style="margin-top:22px; page-break-inside: avoid;">
        <p style="margin-bottom:4px"><b>Employee Acknowledgement</b></p>
        <p>I, {{ $fill($v['title'] ?? 'Mr.', 'title') }} {{ $fill($v['name'], 'name') }}, acknowledge and accept the above transfer and the applicable salary terms stated herein.</p>
        <p style="margin-top:14px">Employee Signature: ______________________________</p>
        <p>Date: ______________________________</p>
    </div>
</div>
