{{-- Gujarat: Form A, employee register: one card of numbered fields (1–31) per employee of the month, in two columns. --}}
@include('compliance.forms.sheets._gj-head', ['lines' => [['Form A', 'h1'], ['Employee Register', 'sub']], 'showPeriod' => false])
@forelse ($rows as $r)
    @php
        $fields = [
            ['Sr. No.', $r['sr']], ['Employee Code', $r['code']], ['Name of Workman', $r['first']], ['Surname', $r['surname']], ['Gender', $r['gender']],
            ["Father's / Spouse Name", $r['father']], ['Date of Birth', $r['dob']], ['Nationality', $r['nationality']], ['Education Level', $r['education']],
            ['Date of Joining', $r['doj']], ['Designation', $r['designation']], ['Category (HS/S/SS/US)', ''], ['Type of Employment', $r['employment_type']],
            ['Mobile', $r['mobile']], ['UAN', $r['uan']], ['PAN', $r['pan']], ['ESIC IP', $r['esic']], ['LWF', ($r['lwf'] ?? 0) > 0 ? 'Yes' : ''],
            ['AADHAAR', $r['aadhar']], ['Bank A/c Number', $r['account']], ['Bank', $r['bank']], ['Branch (IFSC)', $r['ifsc']],
            ['Present Address', $r['present_address']], ['Permanent Address', $r['permanent_address']], ['Service Book No.', ''], ['Date of Exit', $r['dol']],
            ['Reason for Exit', ''], ['Mark of Identification', ''], ['Photo', ''],
            ['Specimen Signature / Thumb Impression', ''], ['Remarks', $r['nominee'] ? 'Nominee: '.$r['nominee'].($r['nominee_relation'] ? ' ('.$r['nominee_relation'].')' : '') : ''],
        ];
        $half = (int) ceil(count($fields) / 2);
    @endphp
    <table class="reg" style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
        @foreach (range(0, $half - 1) as $i)
            <tr>
                @foreach ([$i, $i + $half] as $n)
                    @isset($fields[$n])
                        <td class="num" style="width: 4%;">{{ $n + 1 }}</td><td style="text-align: left; width: 17%;">{{ $fields[$n][0] }}</td><td style="text-align: left; width: 29%;"><strong>{{ $fields[$n][1] }}</strong></td>
                    @else
                        <td></td><td></td><td></td>
                    @endisset
                @endforeach
            </tr>
        @endforeach
    </table>
@empty
    <p class="empty">{{ __('No employees for this month.') }}</p>
@endforelse
