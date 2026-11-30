{{--
    The tax invoice as it prints (Finance › Invoice): customer and Srympex's details, the charges,
    service charge, other charges, tax, grand total in figures and words, signature and terms.
    Expects: $invoice, $v (MasterInvoice::normalize), $t (MasterInvoice::totals).
--}}
@php
    $mi = \App\Services\Finance\MasterInvoice::class;
    $issuer = config('invoice.issuer');
    $details = ['Invoice No' => $invoice->invoice_no, 'Date' => $invoice->invoice_date?->format('d-m-Y')] + $mi::issuerDetails($v);
    $money = fn ($n) => \App\Support\IndianNumber::format((float) $n);
    $qty = fn ($x) => $mi::number($x) !== null ? rtrim(rtrim(number_format($mi::number($x), 2, '.', ''), '0'), '.') : $x;
    $rate = fn ($x) => $mi::number($x) !== null ? $money($mi::number($x)) : $x;
    $serial = 0;
@endphp
<div class="inv">
    <h1>TAX INVOICE</h1>
    <table class="inv-top">
        <tr>
            <td class="inv-customer">
                <p class="lbl">Bill To :</p>
                <p><b>{{ $v['bill_name'] }}</b></p>
                @if ($v['bill_address'] !== '')<p>{!! nl2br(e($v['bill_address'])) !!}</p>@endif
                @if ($v['bill_gst'] !== '')<p>GST No : {{ $v['bill_gst'] }}</p>@endif
                @if ($v['bill_state'] !== '')<p>State : {{ $v['bill_state'] }}</p>@endif
                @if ($v['ship_to'] !== '')
                    <p class="lbl" style="margin-top:6px">Ship To :</p>
                    <p>{!! nl2br(e($v['ship_to'])) !!}</p>
                @endif
                @if ($v['po_no'] !== '')<p style="margin-top:6px">PO No : {{ $v['po_no'] }}</p>@endif
            </td>
            <td class="inv-issuer">
                <table>
                    @foreach ($details as $label => $value)
                        <tr><td class="k">{{ $label }} :</td><td>{{ $value }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <table class="inv-lines">
        <thead><tr><th style="width:6%">No</th><th>Description</th><th style="width:18%">Details</th><th style="width:8%">Qty</th><th style="width:7%">Unit</th><th style="width:11%">Rate</th><th style="width:14%">Amount</th></tr></thead>
        <tbody>
            @foreach ($v['items'] as $l)
                <tr><td class="c">{{ ++$serial }}</td><td>{{ $l['description'] }}</td><td>{{ $l['detail'] }}</td><td class="n">{{ $qty($l['qty']) }}</td><td>{{ $l['unit'] }}</td><td class="n">{{ $rate($l['rate']) }}</td><td class="n">{{ $money($mi::amount($l)) }}</td></tr>
            @endforeach
            <tr class="sum"><td></td><td colspan="5">Sub Total</td><td class="n">{{ $money($t['sub_total']) }}</td></tr>
            @if ($v['service_rate'] > 0)
                <tr><td></td><td colspan="5">Service Charges @ {{ $mi::percent($v['service_rate']) }}</td><td class="n">{{ $money($t['service']) }}</td></tr>
            @endif
            @foreach ($v['other_items'] as $l)
                <tr><td class="c">{{ ++$serial }}</td><td>{{ $l['description'] }}</td><td>{{ $l['detail'] }}</td><td class="n">{{ $qty($l['qty']) }}</td><td>{{ $l['unit'] }}</td><td class="n">{{ $rate($l['rate']) }}</td><td class="n">{{ $money($mi::amount($l)) }}</td></tr>
            @endforeach
            <tr class="sum"><td></td><td colspan="5">Total</td><td class="n">{{ $money($t['total']) }}</td></tr>
            @foreach ($t['taxes'] as [$label, $amount])
                <tr><td></td><td colspan="5">{{ $label }}</td><td class="n">{{ $money($amount) }}</td></tr>
            @endforeach
            <tr class="sum grand"><td></td><td colspan="5">Grand Total</td><td class="n">{{ $money($t['grand_total']) }}</td></tr>
            <tr><td colspan="7"><b>{{ $t['words'] }}</b></td></tr>
        </tbody>
    </table>

    @if ($v['tax_mode'] === 'sez')
        <p style="margin-top:8px"><b>Declaration</b><br>{{ config('invoice.sez_declaration') }}</p>
    @endif

    <table class="inv-sign" data-keep>
        {{-- On the letterhead the firm's stamp and signature print here ($stamp, from Company › Firm); else the space to sign by hand. --}}
        <tr><td><b>{{ $issuer['signatory'] }}</b>@if (! empty($stamp))<img class="inv-stamp" src="{{ $stamp }}" alt="">@endif<div class="inv-sign-space" style="height:11mm"></div><b>Authorised Signatory</b></td><td class="seal"><div style="height:11mm"></div><b>Company Seal</b></td></tr>
    </table>
    <p style="margin-top:8px"><b>Terms &amp; Conditions :</b></p>
    @foreach (config('invoice.terms') as $term)
        <p>{{ $term }}</p>
    @endforeach
</div>
