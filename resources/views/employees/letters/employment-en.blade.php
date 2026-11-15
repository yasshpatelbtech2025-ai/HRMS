{{-- Employment letter on retainer-ship basis (English), from the firm's "Offer letter of Naresh Vasava Helper Eng". --}}
@php use App\Support\Letters; $days = (int) ($v['notice_days'] ?: 15); @endphp
<div class="page">
    {!! $head !!}
    <h1>Employment Letter</h1>
    <p>{{ Letters::date($v['date'], 'numeric') }}</p>

    @include('employees.letters._addressee', ['comma' => ','])

    <p style="margin-top:12px">Dear {{ $v['name'] }},</p>
    <p>We are pleased to appoint you as {{ $v['designation'] }} on retainer ship basis in our organization on the following terms and conditions.</p>
    <ul class="points">
        <li>This Job offer will be valid upon your joining us on or before {{ Letters::date($v['joining_date'], 'numeric') }} or any other date mutually agreed.</li>
        <li>You will be paid Rs. {{ (int) $v['salary'] }}/- (Rupees {{ $v['salary_words'] }}) (Including Bonus) per payroll cycle (Calculated per number of days worked per working days in a month). Your salary will be disbursed on or before 7th of every month.</li>
        <li>Your work location will be {{ $v['work_location'] }} and shall be governed by the policies and regulations of Srympex Staffing Pvt Ltd as communicated from time to time.</li>
        <li>This appointment and your continuance as employee is subject to your having been found medically (physically and mentally) fit by the authorized Medical Practitioner.</li>
        <li>This employment contract can be terminated by either you or the Company by giving {{ $days }} days prior written notice or payment of CTC, in lieu thereof. You are required to serve a notice period of {{ $days }} days, failing which will attract deduction of notice pay. You are required to submit the resignation letter in physical copy. Full and Final settlement will be initiated only after we receive the physical copy of the resignation letter. Full &amp; Final payment will be made only after we receive the physical copy of the signed copy of Full&amp; Final Settlement Form.</li>
        <li>If at any time in our opinion, which is final in this matter you are found non- performer or guilty of fraud, dishonest, disobedience, disorderly behaviour, negligence, indiscipline, absence from duty without permission or any other conduct considered by us deterrent to our interest or of violation of one or more terms of this letter, your services may be terminated without notice and on account of reason of any of the acts or omission the company shall be entitled to recover the damages from you.</li>
        <li>On completion of your contract, you will have to submit all assets of the company or the client handed over to you in due course of time. You will have to submit the company/client’s assets in person, If you fail to so legal action on accord of theft will be charged on you.</li>
    </ul>
    <p>Please sign a copy of the offer letter as your acceptance.</p>
    <p>We welcome you to Srympex family and look forward to a fruitful collaboration.</p>

    {!! $sign('For, Srympex Staffing Private Limited,', 'Authorized Signatory') !!}
</div>
