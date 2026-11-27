{{--
    EPF Form 2 (Revised): nomination and declaration under the EPF Scheme 1952 (paras 33 and 61(1)) and EPS 1995 (para 18),
    for the employee picked. Particulars, nominees (Part A) and family (Part B) come from the employee record; the PF account
    number, guardian of a minor nominee and the employer's certificate are typed in and saved per employee.
--}}
@if (! $employee)
    <p class="empty">{{ __('Select an employee.') }}</p>
@else
@php
    $e = $employee;
    $period = 'employee:'.$e->id;
    $value = fn (string $key, int $width = 160, string $type = 'text') => view('compliance.forms.sheets._value', ['values' => $values, 'key' => $key, 'width' => $width, 'type' => $type, 'inline' => true, 'printing' => $printing])->render();
    $family = $e->familyMembers;
    $relations = config('employee.family_relations');
    $female = $e->gender?->value === 'female';
    $married = strtolower((string) $e->marital_status) === 'married';
    $spouse = $family->firstWhere('relation', 'spouse');
    $guardian = $female && $married && $spouse ? $spouse->full_name : ($family->firstWhere('relation', 'father')->full_name ?? \App\Services\Compliance\ComplianceForms::guardian($e));
    $permanent = \App\Services\Compliance\ComplianceForms::address($e->address('permanent'));
    $present = \App\Services\Compliance\ComplianceForms::address($e->address('present'));
    $nomineeAddress = \App\Services\Compliance\ComplianceForms::address($e->address('nominee_permanent') ?? $e->address('permanent'));

    // Part A: the family members marked as nominee, else the nominee in Statutory Info; the share is split equally.
    $nominees = $family->where('is_nominee', true)->values()->map(fn ($m) => ['name' => $m->full_name, 'relation' => $relations[$m->relation] ?? ucfirst((string) $m->relation), 'dob' => $m->date_of_birth]);
    if ($nominees->isEmpty() && $e->nominee_name) {
        $match = $family->first(fn ($m) => mb_strtolower(trim((string) $m->full_name)) === mb_strtolower(trim($e->nominee_name)));
        $nominees = collect([['name' => $e->nominee_name, 'relation' => $e->nominee_relationship, 'dob' => $match?->date_of_birth]]);
    }
    $share = $nominees->count() ? rtrim(rtrim(number_format(100 / $nominees->count(), 2), '0'), '.').'%' : '';

    // Part B: the family eligible for widow / children pension (spouse and children), up to the form's five lines.
    $pensionFamily = $family->whereIn('relation', ['spouse', 'child'])->values();
    $label = 'text-align: left; width: 38%;';
@endphp
@unless ($printing)
<form method="POST" action="{{ route('compliance.forms.values', [$company, $form]) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="period" value="{{ $period }}">
@endunless
<div class="cert">
    <h1>FORM 2 (REVISED)</h1>
    <p class="sub">Nomination and Declaration form for Unexempted/Exempted Establishments</p>
    <p class="sub" style="font-weight: 400;">Declaration and Nomination Form under the Employees' Provident Funds and Employees' Pension Scheme<br>(Paragraphs 33 &amp; 61(1) of the Employees' Provident Fund Scheme, 1952 and Paragraph 18 of the Employees' Pension Scheme, 1995)</p>

    <table class="info" style="margin-top: 10px;">
        @foreach ([
            'Name (in Block Letters)' => mb_strtoupper((string) $e->full_name),
            "Father's / Husband's Name" => $guardian,
            'Date of Birth' => $e->date_of_birth?->format('d-m-Y'),
            'Sex' => $e->gender?->label(),
            'Marital Status' => config('employee.marital_statuses')[$e->marital_status] ?? ($e->marital_status ? ucfirst($e->marital_status) : ''),
        ] as $item => $text)
            <tr><td style="width: 4%;">{{ $loop->iteration }}.</td><td style="{{ $label }}">{{ $item }}</td><td class="sep">:</td><td><strong>{{ $text }}</strong></td></tr>
        @endforeach
        <tr><td>6.</td><td style="{{ $label }}">Account No.</td><td class="sep">:</td><td>{!! $value('pf_account_no', 200) !!}@if ($e->uan_code) &nbsp; UAN: <strong>{{ $e->uan_code }}</strong>@endif</td></tr>
        <tr><td>7.</td><td style="{{ $label }}">Address: Permanent</td><td class="sep">:</td><td>{{ $permanent }}</td></tr>
        <tr><td></td><td style="{{ $label }} padding-left: 62px;">Temporary</td><td class="sep">:</td><td>{{ $present ?: $permanent }}</td></tr>
        <tr><td>8.</td><td style="{{ $label }}">Date of Joining</td><td class="sep">:</td><td><strong>{{ $e->date_of_joining?->format('d-m-Y') }}</strong></td></tr>
    </table>

    <p class="caption">PART - A (EPF)</p>
    <p>I hereby nominate the person(s)/ cancel the nomination made by me previously and nominate the person(s) mentioned below to receive the amount standing to my credit in the Employees' Provident Fund, in the event of my death.</p>
    <table class="reg">
        <tr><th>Name of nominee/ nominees</th><th>Address</th><th>Nominee's relationship with the member</th><th>Date of Birth</th><th>Total amount of share of accumulation in Provident Fund to be paid to each nominee</th><th>If the nominee is a minor, name &amp; relationship &amp; address of the guardian who may receive the amount during the minority of nominee</th></tr>
        <tr class="colno">@foreach (range(1, 6) as $n)<td>{{ $n }}</td>@endforeach</tr>
        @forelse ($nominees as $i => $n)
            <tr>
                <td>{{ $n['name'] }}</td>
                <td>{{ $nomineeAddress }}</td>
                <td>{{ $n['relation'] }}</td>
                <td class="num">{{ $n['dob']?->format('d-m-Y') }}</td>
                <td class="num">{{ $share }}</td>
                <td>{!! $n['dob'] && $n['dob']->age < 18 ? $value('minor_guardian_'.$i, 200) : '' !!}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">{{ __('No nominee is entered in this employee\'s Family Detail or Statutory Info.') }}</td></tr>
        @endforelse
    </table>
    <p>1. *Certified that I have no Family as defined in para 2(g) of the Employees' Provident Fund Scheme, 1952 and should I acquire a family hereafter the above nomination should be deemed as cancelled.</p>
    <p>2. *Certified that my father/mother is /are dependent upon me.</p>
    <table class="info"><tr><td class="small">* Strike out whichever is not applicable.</td><td style="text-align: right;">Signature or thumb impression of the subscriber</td></tr></table>

    <p class="caption" style="page-break-before: always;">PART B (EPS) (Para 18)</p>
    <p>I hereby furnish below particular of the members of my family who would be eligible to receive widow/ children pension in the event of my death.</p>
    <table class="reg">
        <tr><th style="width: 6%;">S No.</th><th>Name</th><th>Address</th><th>Date of Birth</th><th>Relationship with member</th></tr>
        <tr class="colno">@foreach (range(1, 5) as $n)<td>{{ $n }}</td>@endforeach</tr>
        @foreach (range(0, max(4, $pensionFamily->count() - 1)) as $i)
            @php $m = $pensionFamily->get($i); @endphp
            <tr>
                <td class="num">{{ $i + 1 }}.</td>
                <td>{{ $m?->full_name }}</td>
                <td>{{ $m ? $permanent : '' }}</td>
                <td class="num">{{ $m?->date_of_birth?->format('d-m-Y') }}</td>
                <td>{{ $m ? ($relations[$m->relation] ?? ucfirst((string) $m->relation)) : '' }}</td>
            </tr>
        @endforeach
    </table>
    <p>**Certified that I have no family as defined in para 2(vii) of Employees' Pension Scheme, 1995 and should I acquire a family hereafter I shall furnish particulars thereon in the above form.</p>
    <p>I hereby nominate the following person for receiving the monthly widow pension (admissible under para 16 2(a)(i) and (ii)) in the event of my death without leaving any eligible family member for receiving pension.</p>
    <table class="reg">
        <tr><th>Name and Address of the Nominee</th><th>Date of Birth</th><th>Relationship with member</th></tr>
        <tr class="colno">@foreach (range(1, 3) as $n)<td>{{ $n }}</td>@endforeach</tr>
        @php $widow = $pensionFamily->isEmpty() ? $nominees->first() : null; @endphp
        <tr>
            <td>{{ $widow ? $widow['name'].($nomineeAddress ? ', '.$nomineeAddress : '') : '' }}&nbsp;</td>
            <td class="num">{{ $widow ? $widow['dob']?->format('d-m-Y') : '' }}</td>
            <td>{{ $widow['relation'] ?? '' }}</td>
        </tr>
    </table>
    <table class="info" style="margin-top: 8px;">
        <tr><td>Date : {!! $value('signed_on', 140, 'date') !!}</td><td style="text-align: right;">Signature or thumb impression of the subscriber</td></tr>
    </table>
    <p class="small">**Strike out whichever is not applicable</p>

    <p class="caption">CERTIFICATE BY EMPLOYER</p>
    <p>Certified that the above declaration and nomination has been signed/thumb impressed before me by Shri/Smt./Kum. <strong>{{ $e->full_name }}</strong> employed in my establishment after he/she has read the entries/entries been read over to him/her by me and got confirmed by him/her.</p>
    <table class="info" style="margin-top: 24px;">
        <tr>
            <td>Place : {!! $value('place', 140) !!}<br>
                Date : {!! $value('certified_on', 140, 'date') !!}</td>
            <td style="text-align: right;">Signature of the employer or other Authorized Officers of the Establishment<br>
                Designation : {!! $value('designation', 160) !!}<br>
                <strong>{{ $firmName ?: $company->establishment_name }}</strong></td>
        </tr>
    </table>
</div>
@include('compliance.forms.sheets._save', ['period' => $period])
@unless ($printing)
</form>
@endunless
@endif
