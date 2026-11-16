{{-- Styles of the printed invoice (finance._invoice). --}}
<style>
    .inv { font-family: Calibri, Carlito, Arial, sans-serif; font-size: 9.5pt; color: #111; line-height: 1.3; }
    .inv p { margin: 0; }
    .inv h1 { font-size: 15pt; text-align: center; margin: 0 0 8px; letter-spacing: .5px; }
    .inv table { border-collapse: collapse; width: 100%; }
    .inv-top > tbody > tr > td { border: 1px solid #333; vertical-align: top; padding: 6px 8px; }
    .inv-customer { width: 55%; }
    .inv-customer .lbl { font-weight: bold; }
    .inv-issuer table td { padding: 1px 4px; font-size: 9.5pt; }
    .inv-issuer td.k { white-space: nowrap; font-weight: bold; width: 1%; }
    .inv-lines { margin-top: 8px; }
    .inv-lines th, .inv-lines td { border: 1px solid #333; padding: 3px 6px; vertical-align: top; }
    .inv-lines th { background: #e5e7eb; font-weight: bold; text-align: center; }
    .inv-lines td.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .inv-lines td.c { text-align: center; }
    .inv-lines tr.sum td { font-weight: bold; }
    .inv-lines tr.grand td { background: #f3f4f6; font-size: 10.5pt; }
    .inv-sign { margin-top: 10px; }
    .inv-sign td { vertical-align: top; padding: 0; }
    .inv-sign td.seal { text-align: right; }
</style>
