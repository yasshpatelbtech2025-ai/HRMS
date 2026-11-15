{{-- Offer letter, one page (English), from the firm's "One Page Offer letter for WWSS". --}}
@php use App\Support\Letters; @endphp
<div class="page">
    {!! $head !!}
    <h1>Offer Letter</h1>
    <p>{{ Letters::date($v['date'], 'numeric') }}</p>

    @include('employees.letters._addressee', ['comma' => ','])

    <p style="margin-top:12px">Dear {{ $v['name'] }},</p>
    <p>We are pleased to appoint you as {{ $v['designation'] }} on contractual basis in our organization on the following terms and conditions.</p>
    <ul class="points">
        <li>This Job offer will be valid upon your joining us on or before {{ Letters::date($v['joining_date'], 'numeric') }} or any other date mutually agreed.</li>
        <li>You will be paid Rs {{ (int) $v['salary'] }}/- as remuneration (take home) per month.</li>
        <li>Your work location will be {{ $v['work_location'] }} and shall be governed by the policies and regulations of Srympex Staffing Pvt Ltd as communicated from time to time.</li>
        <li>This appointment and your continuance as employee is subject to your having been found medically (physically and mentally) fit by the authorized Medical Practitioner.</li>
        <li>This employment can be terminated by either you or the Company by giving 30 days prior written notice or payment of CTC, in lieu thereof.</li>
        <li>If at any time in our opinion, which is final in this matter you are found non- performer or guilty of fraud, dishonest, disobedience, disorderly behaviour, negligence, indiscipline, absence from duty without permission or any other conduct considered by us deterrent to our interest or of violation of one or more terms of this letter, your services may be terminated without notice and on account of reason of any of the acts or omission the company shall be entitled to recover the damages from you.</li>
    </ul>
    <p>Please sign a copy of the offer letter as your acceptance. At the time of joining please bring photocopy of all testimonials, educational certificates, four recent passport size photographs, experience letter from your previous employer’s copy of your relieving letter from your past employer and documentary evidence of the last drawn salary.</p>
    <p>We welcome you to Srympex family and look forward to a fruitful collaboration.</p>

    {!! $sign('For, Srympex Staffing Private Limited,', 'Authorized Signatory') !!}
</div>
