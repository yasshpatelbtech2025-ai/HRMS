{{-- Name, the S/o line, the address (one line per line typed) and, when given, the Aadhar number; each editable on the letter. A blank letter keeps every line, empty. --}}
<p style="margin:0">@if (! empty($prefix)){{ $fill($prefix, $prefix === ($v['title'] ?? null) ? 'title' : 'prefix') }} @endif{{ $fill($v['name'], 'name') }}{{ $comma ?? '' }}</p>
@if (! empty($v['relation']) || ($blank && isset($aadhaarLabel)))<p style="margin:0">{{ $fill($v['relation'] ?? '', 'relation') }}</p>@endif
@php $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', trim((string) ($v['address'] ?? '')))), 'strlen')); @endphp
@if ($lines)
    <p style="margin:0" class="fill" contenteditable="true" spellcheck="false">{!! collect($lines)->map(fn ($line) => e($line))->implode('<br>') !!}</p>
@elseif ($blank)
    <p class="fill blank-lines" contenteditable="true" spellcheck="false"></p>
@endif
@if ((! empty($v['aadhaar']) || $blank) && isset($aadhaarLabel))<p style="margin:8px 0 0">{{ $aadhaarLabel }} {{ $fill($v['aadhaar'] ?? '', 'aadhaar') }}</p>@endif
