{{-- Name, the S/o line, the address (one line per line typed) and, when given, the Aadhar number. --}}
<p style="margin:0">{{ trim(($prefix ?? '').' '.$v['name']) }}{{ $comma ?? '' }}</p>
@if (! empty($v['relation']))<p style="margin:0">{{ $v['relation'] }}</p>@endif
@foreach (preg_split('/\r?\n/', trim((string) ($v['address'] ?? ''))) as $line)
    @if (trim($line) !== '')<p style="margin:0">{{ trim($line) }}</p>@endif
@endforeach
@if (! empty($v['aadhaar']) && isset($aadhaarLabel))<p style="margin:8px 0 0">{{ $aadhaarLabel }} {{ $v['aadhaar'] }}</p>@endif
