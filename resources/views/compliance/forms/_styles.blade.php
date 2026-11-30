{{--
    Styles for statutory forms, matched to the old HRMS: 15px text, 22px
    bold titles, 18px semibold rule lines, bordered cells with 8px padding
    centred as on the old registers. Inside .compact (print and PDF) the
    same layout is scaled down so wide registers fit a page.
--}}
<style>
    .sheet { font-family: 'Funnel Display', 'DejaVu Sans', ui-sans-serif, system-ui, sans-serif; font-size: 15px; color: #070707; line-height: 1.4; }
    .sheet h1 { font-size: 22px; font-weight: 700; text-align: center; margin: 4px 0 6px; }
    .sheet h1.big { font-size: 35px; }
    .sheet .sub { text-align: center; font-size: 18px; font-weight: 600; margin: 0 0 6px; }
    .sheet .caption { text-align: center; font-size: 18px; font-weight: 600; margin: 6px 0 14px; }
    .sheet p { margin: 0 0 8px; }
    .sheet table { border-collapse: collapse; width: 100%; margin-bottom: 20px; }
    .sheet table.reg th, .sheet table.reg td { border: 1px solid #070707; padding: 8px; text-align: center; vertical-align: middle; }
    .sheet table.reg th { background: #f1f1f1; font-weight: 600; }
    .sheet table.reg tr.colno td { font-weight: 600; background: #fafafa; }
    .sheet table.reg td.money { white-space: nowrap; }
    .sheet table.info td { padding: 5px 6px 5px 0; vertical-align: top; text-align: left; font-size: 16px; }
    /* Label : value. The label column is as wide as its labels (a long one wraps at 20em), the colon right after it,
       and the value takes the rest; with two pairs on a row, the two values share the width evenly. */
    .sheet table.info td.label { width: 1%; white-space: nowrap; padding-right: 4px; }
    .sheet table.info td.label.long { white-space: normal; width: 20em; min-width: 20em; }
    .sheet table.info td.sep { width: 1%; white-space: nowrap; padding: 5px 8px 5px 2px; }
    .sheet table.info td.sep + td { width: 50%; padding-right: 18px; }
    .sheet .small { font-size: 13px; }
    .sheet td.nw { white-space: nowrap; }
    .sheet .scroll-x { overflow-x: auto; }
    .sheet .day { padding: 8px 6px !important; white-space: nowrap; }
    .sheet .empty { text-align: center; color: #555; padding: 14px; }
    .sheet input, .sheet select, .sheet textarea { font: inherit; font-size: 15px; border: 1px solid #c7c7c7; border-radius: 4px; padding: 6px 8px; width: 100%; box-sizing: border-box; background: #fff; }

    /* Form XIV: a centred employment card, as in the old system. */
    .sheet .card14 { max-width: 900px; margin: 0 auto; padding: 32px 40px; border: 1px solid #d5d5d5; }
    .sheet .card14 table.reg td { text-align: left; padding: 9px 14px; font-size: 15px; }
    .sheet .card14 table.reg td.num { text-align: center; font-weight: 600; width: 6%; }
    .sheet .card14 table.reg td.value { font-weight: 700; width: 38%; }
    .sheet .card14 table.reg { table-layout: fixed; }
    .sheet .card14 .head td { border: none !important; padding: 8px 12px; font-size: 14px; }
    .sheet .card14 .head strong { font-size: 15px; }

    /* Factory Act certificates (Form 5, 27-A, 30, 32): a bordered sheet, 16px
       numbered rows, values on dotted lines. */
    .sheet .cert { max-width: 900px; margin: 0 auto; padding: 48px 56px; border: 1px solid #d5d5d5; font-size: 16px; }
    .sheet .cert.full { max-width: none; padding: 32px; }
    .sheet .cert .sub { margin-bottom: 4px; }
    .sheet .cert table.fields td { padding: 4px 0; vertical-align: top; text-align: left; border: none; }
    .sheet table.fields td.sep { padding-left: 4px; padding-right: 6px; white-space: nowrap; }
    .sheet .cert table.fields td.no { width: 36px; min-width: 36px; white-space: nowrap; padding-right: 8px; }
    .sheet .cert table.fields td.label { width: 1%; white-space: nowrap; padding-right: 4px; }
    .sheet .cert table.fields td.label.long { white-space: normal; width: 22em; min-width: 22em; }
    .sheet .cert table.fields td.sep { width: 24px; text-align: center; }
    .sheet .cert table.fields td.sep + td { width: 100%; }
    .sheet .cert .dots { display: inline-block; min-width: 180px; border-bottom: 1px dotted #070707; padding: 0 6px; font-weight: 600; }
    .sheet .cert p.text { line-height: 2.1; }
    .sheet .cert .photo { float: right; width: 110px; height: 130px; border: 1px solid #070707; display: flex; align-items: center; justify-content: center; text-align: center; font-size: 13px; margin: 0 0 12px 16px; }
    .sheet .cert .signs { display: flex; justify-content: space-between; gap: 24px; margin-top: 48px; }
    .sheet .cert .signs div { width: 45%; }
    .sheet .cert .signs div:last-child { text-align: right; }
    .sheet .cert table.reg th, .sheet .cert table.reg td { font-size: 14px; }

    /* Police verification: bold question lines with the answer below. */
    .sheet .police h6 { font-size: 15px; font-weight: 700; margin: 12px 0 2px; }
    .sheet .police h6 + p { margin: 0 0 4px; }

    /* Form 25: larger heading, 16px rows, 14px boxed tables. */
    .sheet .form25 table.reg th, .sheet .form25 table.reg td { font-size: 14px; }

    /* Print and PDF: same layout, scaled to fit the page. */
    .sheet.compact { font-size: 13px; }
    .sheet.compact h1 { font-size: 19px; }
    .sheet.compact h1.big { font-size: 26px; }
    .sheet.compact .sub, .sheet.compact .caption { font-size: 14px; }
    /* The heading block kept tight, so a landscape register starts high and fills the A4 page. */
    .sheet.compact h1 { margin: 0 0 2px; }
    .sheet.compact .sub { margin: 0; }
    .sheet.compact table.info td { font-size: 13px; padding: 1px 6px 1px 0; }
    .sheet.compact table.reg th, .sheet.compact table.reg td { padding: 5px; }
    .sheet.compact .small { font-size: 11px; }
    .sheet.compact .card14 { padding: 0; border: none; }
    .sheet.compact .cert { padding: 0; border: none; font-size: 14px; max-width: none; }
    .sheet.compact .cert.full { font-size: inherit; }
    .sheet.compact .cert.full table.fields td { font-size: 12px; }
    .sheet.compact .cert .signs { display: block; }
    .sheet.compact .cert .photo { display: block; height: 80px; padding-top: 40px; }
    .sheet.compact .cert table.reg th, .sheet.compact .cert table.reg td { font-size: inherit; }
    .sheet.compact .scroll-x { overflow: visible; }
    .sheet.compact .cert .dots { display: inline; min-width: 0 !important; padding: 0 4px; }
    .sheet.compact.xwide td.nw { white-space: normal; }
    .sheet.compact .cert .signs div { display: inline-block; vertical-align: top; width: 48%; }
    .sheet.compact.mid { font-size: 11.5px; }
    /* Long registers, printed landscape: a step smaller so every column fits. */
    .sheet.compact.wide { font-size: 10px; }
    .sheet.compact.wide table.reg th, .sheet.compact.wide table.reg td { padding: 3px 2px; }
    .sheet.compact.wide .day { padding: 3px 1px !important; }
    .sheet.compact.xwide { font-size: 7.5px; }
    .sheet.compact.xwide table.reg th, .sheet.compact.xwide table.reg td { padding: 2px 1px; }
    /* The widest registers (30 columns and more): smaller again, so the PDF fits A4 too (the print page also scales to fit). */
    .sheet.compact.xxwide { font-size: 6px; }
    .sheet.compact.xxwide table.reg th, .sheet.compact.xxwide table.reg td { padding: 1px; }
    .sheet.compact.xxwide table.info td { font-size: 9px; }
</style>
