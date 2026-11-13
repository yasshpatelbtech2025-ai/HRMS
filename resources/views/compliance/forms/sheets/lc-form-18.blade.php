{{-- Labour code: Form 18, identity card: one card per employee of the month, with the photo from their profile. --}}
@forelse ($rows as $r)
    @php $e = $r['employee']; @endphp
    <div class="card14" style="max-width: 640px; {{ $loop->last ? '' : 'page-break-after: always; margin-bottom: 24px;' }}">
        <h1>Form 18 – Identity Card</h1>
        <table class="reg">
            <tr>
                <td style="text-align: left;">Factory Name &amp; Address</td>
                <td style="text-align: left;"><strong>{{ $company->establishment_name }}</strong>{{ $address ? ', '.$address : '' }}</td>
                <td rowspan="5" style="width: 120px;">
                    @if ($e->photo_path && ! ($pdf ?? false))
                        <img src="{{ route('employees.file', [$e, 'photo']) }}" alt="" style="width: 110px; height: 130px; object-fit: cover;">
                    @else
                        <span class="small">Recent passport size photograph of the worker</span>
                    @endif
                </td>
            </tr>
            <tr><td style="text-align: left;">Worker full name &amp; address</td><td style="text-align: left;"><strong>{{ $r['name'] }}</strong>{{ $r['permanent_address'] ? ', '.$r['permanent_address'] : '' }}</td></tr>
            <tr><td style="text-align: left;">Date of birth</td><td style="text-align: left;">{{ $r['dob'] }}</td></tr>
            <tr><td style="text-align: left;">Date of joining</td><td style="text-align: left;">{{ $r['doj'] }}</td></tr>
            <tr><td style="text-align: left;">Identity card serial no.</td><td style="text-align: left;">{{ $r['code'] }}</td></tr>
            <tr><td style="text-align: left;">Date of issue</td><td colspan="2" style="text-align: left;">{{ $e->id_card_assigned_on?->format('d-m-Y') }}</td></tr>
        </table>
        <p style="margin-top: 36px; display: flex; justify-content: space-between;"><span>Signature / Thumb impression (worker)</span><strong>Manager / Authorised signature</strong></p>
    </div>
@empty
    <p class="empty">{{ __('No employees for this month.') }}</p>
@endforelse
