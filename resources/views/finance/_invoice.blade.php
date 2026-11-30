{{--
    The tax invoice as it prints (Finance › Invoice), laid out as Srympex's printed invoices (Rallis India, 26/27-333):
    one bordered box with "TAX INVOICE" on top; the customer (name, address, GST No, duration) on the left and
    Srympex's details on the right; the charges with service charge and tax; the bill amount in figures and words;
    the signature and company seal; then the terms and, for an SEZ supply, the declaration.
    Expects: $invoice, $v (MasterInvoice::normalize), $t (MasterInvoice::totals); $stamp (optional).
--}}
@php
    $mi = \App\Services\Finance\MasterInvoice::class;
    $issuer = config('invoice.issuer');
    $details = ['Invoice No' => $invoice->invoice_no, 'Date' => $invoice->invoice_date?->format('d-M-y')] + $mi::issuerDetails($v);
    $money = fn ($n) => \App\Support\IndianNumber::format((float) $n);
    $qty = fn ($x) => $mi::number($x) !== null ? rtrim(rtrim(number_format($mi::number($x), 2, '.', ''), '0'), '.') : $x;
    $rate = fn ($x) => $mi::number($x) !== null ? $money($mi::number($x)) : $x;
    // Duration: the pay cycle of the month the invoice is for (26-Sep-26 To 25-Oct-26 for a 26th-to-25th company), when one is set.
    $duration = null;
    if ($invoice->for_month) {
        [$from, $to] = \App\Support\PayCycle::range($invoice->company_id, \Carbon\CarbonImmutable::instance($invoice->for_month));
        $duration = $from->format('d-M-y').' To '.$to->format('d-M-y');
    }
    $serial = 0;
@endphp
<div class="inv rx">
    <table class="rx-head" data-keep>
        <tr><td colspan="2" class="rx-title">TAX INVOICE</td></tr>
        <tr>
            <td class="rx-customer">
                <p>Customer Name</p>
                <p class="big"><b>{{ $v['bill_name'] }}</b></p>
                @if ($v['bill_address'] !== '')
                    <p>Address :</p>
                    <p>{!! nl2br(e($v['bill_address'])) !!}</p>
                @endif
                @if ($v['bill_state'] !== '')<p>State : {{ $v['bill_state'] }}</p>@endif
                @if ($v['bill_gst'] !== '')<p class="big"><b>GST No:-</b> {{ $v['bill_gst'] }}</p>@endif
                @if ($v['ship_to'] !== '')<p class="gap">Ship To :</p><p>{!! nl2br(e($v['ship_to'])) !!}</p>@endif
                @if ($v['po_no'] !== '')<p class="gap">PO No : {{ $v['po_no'] }}</p>@endif
                @if ($duration)<p class="big gap"><b>Duration : {{ $duration }}</b></p>@endif
            </td>
            <td class="rx-issuer">
                <table>
                    @foreach ($details as $label => $value)
                        <tr><td class="k">{{ $label }} :</td><td>{{ $value }}</td></tr>
                    @endforeach
                </table>
            </td>
        </tr>
    </table>

    <table class="rx-lines">
        <thead><tr><th style="width:6%">Sr No</th><th>Description</th><th style="width:27%">Details</th><th style="width:7%">Qty</th><th style="width:7%">Unit</th><th style="width:10%">Rate</th><th style="width:13%">Amount</th></tr></thead>
        <tbody>
            @foreach ($v['items'] as $l)
                <tr><td class="c">{{ ++$serial }}</td><td>{{ $l['description'] }}</td><td class="c">{{ $l['detail'] }}</td><td class="c">{{ $qty($l['qty']) }}</td><td class="c">{{ $l['unit'] }}</td><td class="n">{{ $rate($l['rate']) }}</td><td class="n">{{ $money($mi::amount($l)) }}</td></tr>
            @endforeach
            <tr class="sum"><td></td><td colspan="5" class="r">Sub Total</td><td class="n">{{ $money($t['sub_total']) }}</td></tr>
            @if ($v['service_rate'] > 0)
                <tr><td></td><td colspan="5" class="r">Service Charges @ {{ $mi::percent($v['service_rate']) }}</td><td class="n">{{ $money($t['service']) }}</td></tr>
            @endif
            @foreach ($v['other_items'] as $l)
                <tr><td class="c">{{ ++$serial }}</td><td>{{ $l['description'] }}</td><td class="c">{{ $l['detail'] }}</td><td class="c">{{ $qty($l['qty']) }}</td><td class="c">{{ $l['unit'] }}</td><td class="n">{{ $rate($l['rate']) }}</td><td class="n">{{ $money($mi::amount($l)) }}</td></tr>
            @endforeach
            @if ($t['taxes'] || $v['other_items'] || $v['service_rate'] > 0)
                <tr class="sum"><td></td><td colspan="5" class="r">Total</td><td class="n">{{ $money($t['total']) }}</td></tr>
            @endif
            @foreach ($t['taxes'] as [$label, $amount])
                <tr><td></td><td colspan="5" class="r">{{ $label }}</td><td class="n">{{ $money($amount) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <table class="rx-bill" data-keep>
        <tr><td class="rx-bill-label">Bill Amount</td><td class="rx-bill-amount">{{ $money($t['grand_total']) }}</td></tr>
        <tr><td colspan="2" class="rx-words">{{ $t['words'] }}</td></tr>
    </table>

    <table class="rx-sign inv-sign" data-keep>
        {{-- On the letterhead the firm's stamp and signature print here ($stamp, from Company › Firm); else the space to sign by hand. --}}
        <tr>
            <td class="rx-signatory">{{ $issuer['signatory'] }}@if (! empty($stamp))<img class="inv-stamp" src="{{ $stamp }}" alt="">@endif<div class="inv-sign-space"></div>Authorised Signatory</td>
            <td class="rx-seal"><div class="rx-seal-space"></div>Company Seal</td>
        </tr>
    </table>

    <div class="rx-box" data-keep>
        <p>Terms &amp; Conditions :</p>
        @foreach (config('invoice.terms') as $term)
            <p class="rx-term">{{ $term }}</p>
        @endforeach
    </div>

    @if ($v['tax_mode'] === 'sez')
        <div class="rx-box rx-declaration" data-keep>
            <p class="rx-box-head">Declaration</p>
            <p>{{ config('invoice.sez_declaration') }}</p>
        </div>
    @endif
</div>
