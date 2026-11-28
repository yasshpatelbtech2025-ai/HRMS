{{--
    A4 pages, laid out the same on screen, in print and in a PDF made from the page (letters, annexures, invoices):
    every block (paragraph, list item, table row, signature, [data-keep]) is placed clear of the page margins (the
    letterhead's header and footer when body.lh), a heading goes with what it heads, a page ending with only a few
    lines is set a little smaller or carries the block before over, and a page not full is centred between header
    and footer. The page markup: <div class="lh-flow"><div class="page">…</div>…</div>, each .page starting a sheet.
    $margins: the top and bottom margin in mm, with the letterhead and without.
--}}
@php $margins ??= ['lh' => [40, 43], 'plain' => [20, 20]]; @endphp
<style>
    .lh-img { display: none; }
    .page > * { zoom: var(--fit, 1); }
    @media screen {
        .page { position: relative; }
        .page::after { content: ''; position: absolute; inset: 0; pointer-events: none; background: repeating-linear-gradient(to bottom, transparent 0, transparent calc(297mm - 10px), #e5e7eb calc(297mm - 10px), #e5e7eb 297mm); }
    }
    div.page-gap { display: block; }
    tr.page-gap > td { border: none !important; padding: 0 !important; background: none !important; }
    @media print {
        /* A table's heading row is repeated on the next page by paginateLetter (.page-head), not by the printer. */
        .page thead { display: table-row-group; }
        .page { min-height: 0 !important; }
        body.lh .page { background: none; }
        body.lh .lh-img { display: block; position: fixed; top: 0; left: 0; width: 210mm; height: 297mm; z-index: 0; }
        body.lh .lh-flow { position: relative; z-index: 1; }
        .page + .page { break-before: page; }
    }
</style>
    <script>
        // The letter on A4 sheets, laid out the same on screen, in print and in the emailed PDF: a block (paragraph,
        // point, table row, signature) that would run into a page's bottom margin (the letterhead's footer) starts on
        // the next page, below its top margin (the letterhead's header), and a heading goes with what it heads.
        // A letter whose last page would hold only a few lines is set a little smaller (to 88% at most) so it ends a
        // page sooner; when even that is not enough, the signature takes the paragraph before it to the last page.
        (() => {
            const mm = 96 / 25.4, sheet = 297 * mm;
            const blocks = 'p, li, h1, h2, h3, tr, .sign, .subject, .head, [data-keep], ol.terms > li > b:first-child';
            const headings = 'h1, h2, h3, .subject, ol.terms > li > b:first-child';
            const sizes = @js($margins);
            const margins = () => (document.body.classList.contains('lh') ? sizes.lh : sizes.plain).map((n) => n * mm);

            // The blocks that are placed: not one inside a kept-together block, nor one holding other blocks (its parts are placed).
            const placed = (page) => [...page.querySelectorAll(blocks)].filter((el) => {
                if (el.classList.contains('page-gap') || el.classList.contains('page-head')) return false;
                const keep = el.parentElement && el.parentElement.closest('[data-keep]');
                if (keep && page.contains(keep)) return false;
                return el.tagName === 'TR' || el.hasAttribute('data-keep') || ! el.querySelector('p, li, tr, ul, ol, table');
            });

            // Space before el so that it starts at target (px from the page's top): an empty block (before the list
            // item or table it starts, so a list number or a table's top line goes with it), or in a table a
            // borderless row. In two parts, one ending at the sheet's edge and one starting there, so the printer
            // breaks the page exactly there.
            const gap = (page, el, target) => {
                const part = () => {
                    if (el.tagName === 'TR' && el.closest('table').rows[0] !== el) {
                        const row = document.createElement('tr');
                        const cell = row.insertCell();
                        cell.colSpan = [...el.cells].reduce((n, c) => n + c.colSpan, 0);
                        return [row, cell, el];
                    }
                    let at = el.tagName === 'TR' ? el.closest('table') : el;
                    while (at.parentElement && at.parentElement.tagName === 'LI' && at.parentElement.firstElementChild === at) at = at.parentElement;
                    const div = document.createElement('div');
                    return [div, div, at];
                };
                const y = (node) => node.getBoundingClientRect().top - page.getBoundingClientRect().top;
                const size = (node, h) => { node.style.height = (Math.max(0, h) / (node.currentCSSZoom || 1)) + 'px'; };
                const parts = [part(), part()];
                for (const [g, sized, at] of parts) {
                    g.className = 'page-gap';
                    g.setAttribute('aria-hidden', 'true');
                    at.parentNode.insertBefore(g, at);
                    size(sized, 0);
                }
                const edge = Math.floor(target / sheet) * sheet;
                size(parts[0][1], edge - 1 - y(parts[0][0]));
                // A table row going to the next page: the table's heading row again above it, at the page's top.
                const table = el.tagName === 'TR' ? el.closest('table') : null;
                if (table && table.tHead && table.tHead.rows.length && table.rows[0] !== el && ! table.tHead.contains(el)) {
                    const head = table.tHead.rows[table.tHead.rows.length - 1].cloneNode(true);
                    head.classList.add('page-head');
                    head.setAttribute('aria-hidden', 'true');
                    el.parentNode.insertBefore(head, el);
                    size(parts[1][1], target - y(head));
                } else {
                    size(parts[1][1], target - y(el));
                }
            };
            const paginate = (page, breakAt = -1) => {
                page.querySelectorAll('.page-gap, .page-head').forEach((g) => g.remove());
                const [top, bottom] = margins();
                const list = placed(page);
                let heading = null;
                list.forEach((el, i) => {
                    const r = el.getBoundingClientRect();
                    if (! r.height) return; // hidden
                    const y = r.top - page.getBoundingClientRect().top;
                    const k = Math.floor(y / sheet), start = k * sheet + top, end = (k + 1) * sheet - bottom;
                    let push = 0;
                    if (y < start - 1) push = start - y; // in a page's top margin
                    else if (y + r.height > end + 1 && r.height <= end - start) push = (k + 1) * sheet + top - y; // over the bottom margin
                    else if (i === breakAt) push = (k + 1) * sheet + top - y; // asked to start a page
                    if (push > 0 && heading && y >= start - 1) {
                        // Its heading, at the foot of the page before, goes with it.
                        const h = heading.getBoundingClientRect().top - page.getBoundingClientRect().top;
                        if (Math.floor(h / sheet) === k) { gap(page, heading, (k + 1) * sheet + top); heading = null; return; }
                    }
                    if (push > 0) gap(page, el, y + push);
                    heading = el.matches(headings) ? el : null;
                });
            };

            // How many sheets the page fills, and how much of the last one is used (px from its top margin).
            const measure = (page) => {
                const top = page.getBoundingClientRect().top;
                let end = 0;
                for (const el of placed(page)) {
                    const r = el.getBoundingClientRect();
                    if (r.height) end = Math.max(end, r.bottom - top);
                }
                const sheets = Math.max(1, Math.ceil((end - 1) / sheet));
                return { sheets, used: end - (sheets - 1) * sheet - margins()[0] };
            };

            const fit = (page) => {
                const [top, bottom] = margins(), area = sheet - top - bottom;
                page.style.removeProperty('--fit');
                paginate(page);
                let m = measure(page);
                if (m.sheets > 1 && m.used < 0.4 * area) {
                    let fitted = false;
                    for (const zoom of [0.97, 0.94, 0.91, 0.88]) {
                        page.style.setProperty('--fit', zoom);
                        paginate(page);
                        if (measure(page).sheets < m.sheets) { fitted = true; break; }
                    }
                    if (! fitted) {
                        page.style.removeProperty('--fit');
                        // Not just the signature (or a line or two) on the last page: the block or two before it go too.
                        paginate(page);
                        const list = placed(page), pageTop = page.getBoundingClientRect().top;
                        const first = list.findIndex((el) => el.getBoundingClientRect().height && el.getBoundingClientRect().top - pageTop >= (m.sheets - 1) * sheet);
                        let moved = false;
                        for (let n = 1; n <= 3 && first - n > 0 && ! moved; n++) {
                            paginate(page, first - n);
                            const now = measure(page);
                            moved = now.sheets === m.sheets && now.used >= 0.15 * area;
                        }
                        if (! moved) paginate(page);
                    }
                    m = measure(page);
                }
                // The last (or only) page, when not full, is centred between the header and the footer: as much
                // space above its first word as below its last.
                const pageTop = page.getBoundingClientRect().top, start = (m.sheets - 1) * sheet + top;
                const first = placed(page).find((el) => { const r = el.getBoundingClientRect(); return r.height && r.top - pageTop >= start - 1; });
                if (first) {
                    const y = first.getBoundingClientRect().top - pageTop, height = start + m.used - y;
                    const target = start + (area - height) / 2;
                    const prev = first.previousElementSibling, before = prev && prev.previousElementSibling;
                    if (target - y <= 2 * mm) {
                        // nearly full: as it is
                    } else if (prev && prev.classList.contains('page-head') && before && before.classList.contains('page-gap')) {
                        // A table carried over (its heading row repeated): the space goes above the heading row.
                        const cell = before.cells[0];
                        cell.style.height = (parseFloat(cell.style.height) + (target - y) / (cell.currentCSSZoom || 1)) + 'px';
                    } else {
                        gap(page, first, target);
                    }
                }
                page.style.minHeight = m.sheets * 297 + 'mm';
            };

            window.paginateLetter = () => document.querySelectorAll('.lh-flow .page').forEach(fit);
            window.paginateLetter();
            (document.fonts ? document.fonts.ready : Promise.resolve()).then(() => window.paginateLetter());
            window.addEventListener('load', () => window.paginateLetter());
            window.addEventListener('beforeprint', () => window.paginateLetter());
            let timer;
            document.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(window.paginateLetter, 300); });
        })();
    </script>
