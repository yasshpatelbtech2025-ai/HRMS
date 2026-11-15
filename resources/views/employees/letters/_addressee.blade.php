{{-- Name, the S/o line, the address (one line per line typed) and, when given, the Aadhar number; each editable on the letter. --}}
<p style="margin:0">@if (! empty($prefix)){{ $fill($prefix, $prefix === ($v['title'] ?? null) ? 'title' : 'prefix') }} @endif{{ $fill($v['name'], 'name') }}{{ $comma ?? '' }}</p>
@if (! empty($v['relation']))<p style="margin:0">{{ $fill($v['relation'], 'relation') }}</p>@endif
@php $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', trim((string) ($v['address'] ?? '')))), 'strlen')); @endphp
@if ($lines)
    <p style="margin:0" class="fill" contenteditable="true" spellcheck="false">{!! collect($lines)->map(fn ($line) => e($line))->implode('<br>') !!}</p>
@endif
@if (! empty($v['aadhaar']) && isset($aadhaarLabel))<p style="margin:8px 0 0">{{ $aadhaarLabel }} {{ $fill($v['aadhaar'], 'aadhaar') }}</p>@endif
