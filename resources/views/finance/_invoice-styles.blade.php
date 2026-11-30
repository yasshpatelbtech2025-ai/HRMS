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

    /* The invoice as Srympex prints it (Rallis India 26/27-333): one bordered box, sections stacked without gaps. */
    .rx { font-size: 10pt; }
    .rx > table, .rx > .rx-box { border: 1.2px solid #222; border-top: none; margin: 0; }
    .rx > table.rx-head { border-top: 1.2px solid #222; }
    .rx-head td { vertical-align: top; }
    .rx-title { text-align: center; font-weight: bold; font-size: 10.5pt; border-bottom: 1px solid #222; padding: 1px 0; letter-spacing: .3px; }
    .rx-customer { width: 52%; border-right: 1px solid #222; padding: 4px 6px 6px; }
    .rx-customer p { margin: 0 0 3px; }
    .rx-customer p.big { font-size: 11pt; }
    .rx-customer p.gap { margin-top: 8px; }
    .rx-issuer { padding: 2px 0 0; }
    .rx-issuer table td { padding: 2px 6px; border-bottom: 1px solid #e4e4e4; font-size: 9.5pt; vertical-align: top; }
    .rx-issuer table tr:last-child td { border-bottom: none; }
    .rx-issuer td.k { white-space: nowrap; font-weight: bold; width: 1%; }
    .rx-lines th, .rx-lines td { border: 1px solid #222; padding: 2px 6px; vertical-align: middle; }
    .rx-lines tr > :first-child { border-left: none; }
    .rx-lines tr > :last-child { border-right: none; }
    .rx-lines thead th { border-top: none; font-weight: bold; text-align: center; font-size: 10.5pt; padding: 5px 6px; white-space: nowrap; }
    .rx-lines tbody tr:last-child td { border-bottom: none; }
    .rx-lines td.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .rx-lines td.c { text-align: center; }
    .rx-lines td.r { text-align: right; }
    .rx-lines tr.sum td { font-weight: bold; }
    .rx-bill td { padding: 4px 6px; }
    .rx-bill-label { text-align: center; font-weight: bold; font-size: 12pt; border-right: 1px solid #222; border-bottom: 1px solid #222; }
    .rx-bill-amount { width: 22%; text-align: right; font-weight: bold; font-size: 12.5pt; white-space: nowrap; border-bottom: 1px solid #222; }
    .rx-words { font-weight: bold; font-size: 9.5pt; }
    .rx-sign td { vertical-align: bottom; padding: 4px 8px 4px; }
    .rx-signatory { width: 60%; border-right: 1px solid #222; }
    .rx-sign .inv-sign-space { height: 10mm; }
    .rx-seal { text-align: center; }
    .rx-seal-space { height: 10mm; }
    .rx-box { padding: 3px 6px 4px; }
    .rx-box p { margin: 0 0 2px; }
    .rx-term { border-bottom: 1px solid #ddd; }
    .rx-term:last-child { border-bottom: none; }
    .rx-declaration { padding: 0; }
    .rx-declaration p { padding: 2px 6px; margin: 0; }
    .rx-box-head { font-weight: bold; border-bottom: 1px solid #222; }
</style>
