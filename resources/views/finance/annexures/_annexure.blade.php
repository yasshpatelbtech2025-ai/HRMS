{{-- An annexure as it prints (WWSS Manpower / Guest House Annexure formats). Expects $annexure, $v (rows, extras, service_rate), $t (totals). --}}
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $num = fn ($x) => \App\Services\Finance\MasterInvoice::number($x);
    $manpower = $annexure->type === 'manpower';
    // The Service Charge line: an amount typed in; an older annexure's "@ x%".
    $hasService = ($v['service_amount'] ?? '') !== '' || $v['service_rate'] > 0;
    $serviceLabel = ($v['service_amount'] ?? '') !== '' ? __('Service Charge') : __('Service Charge@:rate', ['rate' => \App\Services\Finance\MasterInvoice::percent((float) $v['service_rate'])]);
@endphp
<div class="inv">
    <h1>{{ $annexure->title }}</h1>
    <p style="text-align: center;"><strong>{{ __('Site') }} :-</strong> {{ $annexure->site }}</p>
    <p style="text-align: center; margin-bottom: 4px;"><strong>Srympex Staffing Private Limited</strong></p>
    @if ($annexure->month || $annexure->invoice)
        <p style="text-align: center; margin-bottom: 6px;">
            @if ($annexure->month){{ __('For the month of :month', ['month' => $annexure->month->format('F Y')]) }}@endif
            @if ($annexure->month && $annexure->invoice) · @endif
            @if ($annexure->invoice){{ __('Annexure to invoice :no dated :date', ['no' => $annexure->invoice->invoice_no, 'date' => $annexure->invoice->invoice_date?->format('d-m-Y')]) }}@endif
        </p>
    @endif
    <table class="inv-lines">
        @if ($manpower)
            <thead><tr><th style="width: 8%">{{ __('Sr No') }}</th><th>{{ __('Employee Name') }}</th><th style="width: 13%">{{ __('Present Days') }}</th><th style="width: 17%">{{ __('CTC') }}</th><th style="width: 18%">{{ __('Remarks') }}</th></tr></thead>
            <tbody>
                @foreach ($v['rows'] as $i => $r)
                    <tr><td class="c">{{ $i + 1 }}</td><td>{{ $r['name'] }}</td><td class="c">{{ $r['days'] }}</td><td class="n">{{ $num($r['ctc']) !== null ? $money($num($r['ctc'])) : $r['ctc'] }}</td><td>{{ $r['remarks'] }}</td></tr>
                @endforeach
                @foreach ($v['extras'] as $e)
                    <tr><td></td><td>{{ $e['description'] }}</td><td></td><td class="n">{{ $num($e['amount']) !== null ? $money($num($e['amount'])) : $e['amount'] }}</td><td></td></tr>
                @endforeach
                {{-- Free rows before the Total, for arrears and the like: three in all with the extra lines. --}}
                @for ($i = count($v['extras']); $i < \App\Services\Finance\Annexure::FREE_ROWS; $i++)
                    <tr class="free"><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
                @endfor
                <tr class="sum"><td></td><td>{{ __('Total') }}</td><td class="c">{{ rtrim(rtrim(number_format($t['days'], 2, '.', ''), '0'), '.') }}</td><td class="n">{{ $money($t['total']) }}</td><td></td></tr>
                @if ($hasService)
                    <tr><td></td><td>{{ $serviceLabel }}</td><td></td><td class="n">{{ $money($t['service']) }}</td><td></td></tr>
                    <tr class="sum grand"><td></td><td>{{ __('Total') }}</td><td></td><td class="n">{{ $money($t['grand']) }}</td><td></td></tr>
                @endif
            </tbody>
        @else
            <thead><tr><th style="width: 8%">{{ __('Sr No') }}</th><th>{{ __('Description') }}</th><th style="width: 22%">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($v['rows'] as $i => $r)
                    <tr><td class="c">{{ $i + 1 }}</td><td>{{ $r['description'] }}</td><td class="n">{{ $num($r['amount']) !== null ? $money($num($r['amount'])) : $r['amount'] }}</td></tr>
                @endforeach
                @if ($hasService)
                    <tr><td></td><td>{{ $serviceLabel }}</td><td class="n">{{ $money($t['service']) }}</td></tr>
                @endif
                <tr class="sum grand"><td></td><td>{{ __('Total Amounts') }}</td><td class="n">{{ $money($t['grand']) }}</td></tr>
            </tbody>
        @endif
    </table>
    <table class="inv-sign" data-keep style="margin-top: 24px;"><tr><td><strong>{{ config('invoice.issuer.signatory') }}</strong><br><br><br>{{ __('Authorised Signatory') }}</td></tr></table>
</div>
