{{--
    EPF New Form 11, declaration by a person taking up employment, for the employee picked. Filled from the employee
    record; the Yes / No answers, previous scheme details and the employer's declaration are typed in and saved per employee.
--}}
@if (! $employee)
    <p class="empty">{{ __('Select an employee.') }}</p>
@else
@php
    $e = $employee;
    $period = 'employee:'.$e->id;
    $value = fn (string $key, int $width = 160, string $type = 'text') => view('compliance.forms.sheets._value', ['values' => $values, 'key' => $key, 'width' => $width, 'type' => $type, 'inline' => true, 'printing' => $printing])->render();
    // A Yes / No answer: typed in, or what the record suggests until then.
    $yesNo = fn (string $key, bool $default) => $printing ? ($values->value($key) ?: ($default ? 'Yes' : 'No')) : $value($key, 90);
    $family = $e->familyMembers->keyBy('relation');
    $female = $e->gender?->value === 'female';
    $married = in_array(strtolower((string) $e->marital_status), ['married'], true);
    $relative = $female && $married && isset($family['spouse']) ? ['Spouse', $family['spouse']->full_name] : ['Father', $family['father']->full_name ?? ''];
    $earlier = (bool) $e->uan_code && (bool) $e->date_of_exit_prev_org;
    $international = $e->country && $e->country !== 'India';
    $label = 'text-align: left; width: 46%;';
@endphp
@unless ($printing)
<form method="POST" action="{{ route('compliance.forms.values', [$company, $form]) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="period" value="{{ $period }}">
@endunless
<div class="cert">
    <p style="text-align: right; margin: 0;"><strong>New Form : 11 - Declaration Form</strong><br><span class="small">(To be retained by the employer for future reference)</span></p>
    <h1>EMPLOYEES' PROVIDENT FUND ORGANISATION</h1>
    <p class="sub">Employees' Provident Fund Scheme, 1952 (Paragraph 34 &amp; 57) and Employees' Pension Scheme, 1995 (Paragraph 24)</p>
    <p class="sub">(Declaration by a person taking up Employment in any Establishment on which EPF Scheme, 1952 and / or EPS, 1995 is applicable)</p>
    <table class="reg" style="margin-top: 12px;">
        <tr><td style="width: 5%;">1.</td><td style="{{ $label }}">Name of Member (Aadhar Name)</td><td style="text-align: left;"><strong>{{ $e->name_as_per_uan ?: $e->full_name }}</strong></td></tr>
        <tr><td>2.</td><td style="{{ $label }}">Father's Name / Spouse's Name<br><span class="small">(Please tick whichever applicable)</span></td><td style="text-align: left;">{{ $relative[0] }} √ : <strong>{{ $relative[1] }}</strong></td></tr>
        <tr><td>3.</td><td style="{{ $label }}">Date of Birth (dd/mm/yyyy)</td><td style="text-align: left;">{{ $e->date_of_birth?->format('d/m/Y') }}</td></tr>
        <tr><td>4.</td><td style="{{ $label }}">Gender (Male / Female / Transgender)</td><td style="text-align: left;">{{ $e->gender?->label() }}</td></tr>
        <tr><td>5.</td><td style="{{ $label }}">Marital Status (Single / Married / Widow / Widower / Divorcee)</td><td style="text-align: left;">{{ $e->marital_status ? ucfirst($e->marital_status) : '' }}</td></tr>
        <tr><td rowspan="2">6.</td><td style="{{ $label }}">(a) eMail ID</td><td style="text-align: left;">{{ $e->email }}</td></tr>
        <tr><td style="{{ $label }}">(b) Mobile No (Aadhar Registered)</td><td style="text-align: left;">{{ $e->phone }}</td></tr>
        <tr><td>7.</td><td style="{{ $label }}">Whether earlier member of the Employees' Provident Fund Scheme, 1952? (Yes / No)</td><td style="text-align: left;">{!! $yesNo('earlier_epf', $earlier) !!}</td></tr>
        <tr><td>8.</td><td style="{{ $label }}">Whether earlier member of the Employees' Pension Scheme, 1995? (Yes / No)</td><td style="text-align: left;">{!! $yesNo('earlier_eps', $earlier) !!}</td></tr>
        <tr><td rowspan="5">9.</td><td colspan="2" style="text-align: left; font-weight: 600;">Previous Employment details (If Yes, 7 &amp; 8 details above) <span class="small">— must enclose scan copy of the documents</span></td></tr>
        <tr><td style="{{ $label }}">a) Universal Account Number (UAN)</td><td style="text-align: left;">{{ $e->uan_code }}</td></tr>
        <tr><td style="{{ $label }}">b) Previous PF Account Number</td><td style="text-align: left;">{!! $value('previous_pf_no') !!}</td></tr>
        <tr><td style="{{ $label }}">c) Date of Exit from previous Employment (dd/mm/yyyy)</td><td style="text-align: left;">{{ $e->date_of_exit_prev_org?->format('d/m/Y') }}</td></tr>
        <tr><td style="{{ $label }}">d) Scheme Certificate No (If issued)<br>e) Pension Payment Order (PPO) (If issued)</td><td style="text-align: left;">d) {!! $value('scheme_certificate_no') !!}<br>e) {!! $value('ppo_no') !!}</td></tr>
        <tr><td rowspan="4">10.</td><td style="{{ $label }}">a) International Worker</td><td style="text-align: left;">{{ $international ? 'Yes' : 'No' }}</td></tr>
        <tr><td style="{{ $label }}">b) If Yes, state country of origin (name of other country)</td><td style="text-align: left;">{{ $international ? $e->country : '' }}</td></tr>
        <tr><td style="{{ $label }}">c) Passport No.</td><td style="text-align: left;">{{ $international ? $e->passport_no : '' }}</td></tr>
        <tr><td style="{{ $label }}">d) Validity of passport (dd/mm/yyyy) to (dd/mm/yyyy)</td><td style="text-align: left;">{!! $international ? $value('passport_validity') : '' !!}</td></tr>
        <tr><td rowspan="4">11.</td><td colspan="2" style="text-align: left; font-weight: 600;">KYC Details: (attach self attested copies of following KYC's)</td></tr>
        <tr><td style="{{ $label }}">a) Bank Account No. &amp; IFS Code</td><td style="text-align: left;">{{ $e->account_number }}{{ $e->ifsc_code ? ' / '.$e->ifsc_code : '' }}</td></tr>
        <tr><td style="{{ $label }}">b) AADHAR Number</td><td style="text-align: left;">{{ $e->aadhar_card_no }}</td></tr>
        <tr><td style="{{ $label }}">c) Permanent Account Number (PAN), If available</td><td style="text-align: left;">{{ $e->pan_card_no }}</td></tr>
    </table>
    <table class="reg" style="margin-top: 10px;">
        <tr><th style="width: 5%;">12.</th><th>First EPF Member Enrolled Date</th><th>First Employment EPF Wages</th><th>Are you EPF Member before 01/09/2014?</th>
            <th>If Yes, EPF Amount Withdrawn?</th><th>If Yes, EPS (Pension) Amount Withdrawn?</th><th>After Sep 2014 earned EPS (Pension) Amount Withdrawn before Join current Employer?</th></tr>
        <tr><td></td><td>{!! $value('first_enrolled_on', 140, 'date') !!}</td><td>{!! $value('first_epf_wages', 100) !!}</td><td>{!! $value('member_before_2014', 70) !!}</td>
            <td>{!! $value('epf_withdrawn', 70) !!}</td><td>{!! $value('eps_withdrawn', 70) !!}</td><td>{!! $value('eps_withdrawn_after_2014', 70) !!}</td></tr>
    </table>

    <p class="sub" style="margin-top: 16px;"><strong>UNDERTAKING</strong></p>
    <ol style="margin: 4px 0 0 18px;">
        <li>Certified that the particulars are true to the best of my knowledge.</li>
        <li>I authorise EPFO to use my Aadhar for verification / authentication / eKYC purpose for service delivery.</li>
        <li>Kindly transfer the fund and service details, if applicable, from the previous PF account as declared above to the present PF account.
            <span class="small">(The transfer would be possible only if the identified KYC details approved by previous employer has been verified by present employer using his Digital Signature.)</span></li>
        <li>In case of changes in above details, the same will be intimated to employer at the earliest.</li>
    </ol>
    <div class="signs">
        <div>Date : {{ $e->date_of_joining?->format('d/m/Y') }}<br>Place : {{ $values->value('place') ?: ($company->city ?: $company->district) }}</div>
        <div>Signature of Member</div>
    </div>

    <p class="sub" style="margin-top: 20px;"><strong>DECLARATION BY PRESENT EMPLOYER</strong></p>
    <p>A. The member Mr./Ms./Mrs. <strong>{{ $e->full_name }}</strong> has joined on <strong>{{ $e->date_of_joining?->format('d/m/Y') }}</strong> and has been allotted PF Number {!! $value('pf_account_no', 200) !!}</p>
    <p>B. In case the person was earlier not a member of EPF Scheme, 1952 and EPS, 1995: (Post allotment of UAN) The UAN allotted for the member is <strong>{{ $e->uan_code }}</strong></p>
    <p>Please tick the appropriate option: The KYC details of the above member in the UAN database
        {!! $printing ? '<strong>'.e($values->value('kyc_status') ?: '').'</strong>' : $value('kyc_status', 260) !!}<br>
        <span class="small">(Have not been uploaded / Have been uploaded but not approved / Have been uploaded and approved with DSC)</span></p>
    <p>C. In case the person was earlier a member of EPF Scheme, 1952 and EPS 1995:</p>
    <p class="small">☐ The KYC details of the above member in the UAN database have been approved with Digital Signature Certificate and transfer request has been generated on portal.<br>
        ☐ As the DSC of establishment are not registered with EPFO, the member has been informed to file physical claim (Form-13) for transfer of funds from his previous establishment.</p>
    <div class="signs">
        <div>Date :</div>
        <div>Signature of Employer with Seal of Establishment<br><strong>{{ $firmName ?: $company->establishment_name }}</strong></div>
    </div>
</div>
@unless ($printing)
    @include('compliance.forms.sheets._save', ['period' => $period])
</form>
@endunless
@endif
