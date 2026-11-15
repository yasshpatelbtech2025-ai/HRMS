{{-- Appointment letter (English), from the firm's "Appointment Letter - Himanshu Mistry". --}}
@php use App\Support\Letters; @endphp
<div class="page">
    {!! $head !!}
    @if (! empty($v['lin']))<p style="margin:0"><b>LIN: {{ $fill($v['lin'], 'lin') }}</b></p>@endif
    <p>Date – {{ $fill(Letters::date($v['date']), 'date') }}</p>

    @include('employees.letters._addressee', ['prefix' => $v['title'], 'aadhaarLabel' => 'Aadhar No:'])

    <p class="subject">SUBJECT: LETTER OF EMPLOYMENT</p>
    <p>Dear {{ $fill($v['title'], 'title') }} {{ $fill($v['name'], 'name') }}</p>
    <p>We are pleased to appoint you as {{ $fill($v['designation'], 'designation') }} with our company on retainer ship basis in our organization on the following terms and conditions.</p>

    <ol class="terms">
        <li><b>Work location:</b> Your primary place of posting will be at {{ $fill($v['work_location'], 'work_location') }}. However, during employment, you may be transferred to another location, department, establishment or branch of the company or its affiliate associate or subsidiary companies as and when required depending upon the exigency of the work. Such transfers will not create for you any right to ask for revision in your salary or other terms and conditions of your services. Consequent to such transfers, you will be governed by the terms and conditions of service as applicable to your category of employees in the new place.</li>
        <li><b>Joining date:</b> This Job offer will be valid upon your joining us on or before {{ $fill(Letters::date($v['joining_date'], 'ordinal-short'), 'joining_date') }} or any other date mutually agreed.</li>
        <li><b>Compensation:</b> You will be paid Rs. {{ $fill(Letters::rupees($v['salary']), 'salary') }}/- (Rupees {{ $fill($v['salary_words'], 'salary_words') }}) per payroll cycle (Calculated per number of days worked per working days in a month). Your salary will be disbursed on or before 7th of every month.</li>
        <li><b>Medical fitness &amp; verification of particulars:</b> This appointment and your continuance as employee is subject to your having been found medically (physically and mentally) fit by the authorized Medical Practitioner.</li>
        <li><b>Rules of employment:</b>
            <ul class="points">
                <li>You agree to follow &amp; comply with all the internal regulations, guidelines and policies of the company. You will not take up any other work for remuneration (part time or otherwise) or work in advisory or be involved directly and indirectly in any trade or business during employment with the company without written permission of the management.</li>
                <li>You shall diligently and faithfully carry out instructions of your superiors in connection with your work and the affairs of the organization and to the best of your skills and ability serve the interest of the organization. Company/Client’s officials from concerned departments shall supervise your work and the workmanship. In case, your performance is not satisfactory, we have right to terminate your services with immediate effect without giving reasons, compensation and notice period.</li>
                <li>You will be responsible for the safe keeping and return in good condition and order of all the property of the Company or our client, which may be in your use, custody, care or charge. For any loss, damage or non-return of any property of the company or our client in your possession and care, the company will have the right, in its sole discretion, to either take steps to recover the said property of the company by due process of law or recover the original value of all such materials from you.</li>
            </ul>
        </li>
        <li><b>Termination/Separation:</b>
            <p>This employment contract can be terminated by either you or the Company by giving 30 days prior written notice or payment of CTC, in lieu thereof. You are required to serve a notice period of 30 days’, failing which will attract deduction of notice pay. You are required to submit the resignation letter in physical copy. Full and Final settlement will be initiated only after we receive the physical copy of the resignation letter. Full &amp; Final payment will be made only after we receive the physical copy of the signed copy of Full&amp; Final Settlement Form.</p>
            <p>Your services are liable to be terminated forthwith without any notice or salary or any compensation in lieu thereof for any of the following reasons:</p>
            <ul class="points">
                <li>Any act of misconduct, without being exhaustive and without prejudice to the general meaning of the term "misconduct" in the case of reasonable suspicion of misconduct, commission of an act involving moral turpitude, any act of indiscipline or inefficiency.</li>
                <li>In case particulars mentioned in your application or unsubstantiated or discussions, papers submitted by you to the Company are found false or any certificates/testimonials or documentary evidence submitted by you are found to be false or incorrect and/ or that you have suppressed and/or withheld any information.</li>
                <li>In case you have undertaken any direct/ indirect - full time or part time business or work whether for honorarium or remuneration, without prior written permission of the Company.</li>
                <li>In cases of Three days of unexcused or uninformed absence.</li>
            </ul>
        </li>
        <li><b>General:</b>
            <ul class="points">
                <li>You shall provide us with all necessary credentials’ prior joining as per enclosed list for required documents and all other details and provide in writing any changes to them from time to time.</li>
                <li>On completion of your contract, you will have to submit all assets of the company or the client handed over to you in due course of time. You will have to submit the company/client’s assets in person, If you fail to so legal action on accord of theft will be charged on you.</li>
            </ul>
        </li>
    </ol>

    <p>Your appointment is governed by the company’s policies and rules as applicable from time to time.</p>
    <p>Please note that this letter of appointment shall automatically stand withdrawn in case we do not receive your acknowledgement and acceptance within fifteen days of issuance of this letter.</p>
    <p>We look forward to your joining our team for a long, successful and pleasant association.</p>

    {!! $sign('For Srympex Staffing Pvt Ltd', 'Authorized Signatory', 'Yours faithfully,') !!}
</div>

@if (! empty($v['annexure']))
    @include('employees.letters._annexure')
@endif
