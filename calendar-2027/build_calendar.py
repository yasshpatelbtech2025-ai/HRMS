#!/usr/bin/env python3
"""
Rebuild the "you pretend to see life clearly, yearly" table-top calendar for any year.

It takes the original 2026 Canva export as a template and reuses its own vector
artwork (cover drawing, month titles, handwritten lines, weekday headers, day
numerals, praying-hands motif) so the typography and imagery stay identical:

  * cover / month title pages / October pattern page  -> copied, year digits swapped
  * month grid pages                                  -> re-laid-out for the target year

Usage:  python3 build_calendar.py ORIGINAL_2026.pdf OUTPUT.pdf [YEAR]
Needs:  pypdf
"""
import calendar
import re
import statistics
import sys

from pypdf import PdfReader, PdfWriter
from pypdf.generic import DecodedStreamObject, NameObject

SRC_YEAR = 2026
# Page layout of the original (1-based): 1 cover, then per month: grid, title.
GRID_PAGE = {m: 2 * m for m in range(1, 13)}
TITLE_PAGE = {m: 2 * m + 1 for m in range(1, 13)}
BLACK_GRID_TEMPLATE = 2   # Jan 2026 grid: has numerals 1..31 as reusable forms
RED_GRID_TEMPLATE = 20    # Oct 2026 grid: red, black FRI, special "24" + praying hands

# Geometry (page units are 1/10 pt because every page starts with "0.1 0 0 0.1 0 0 cm").
PAGE_H = 5760.0
COLS = [(506.262, 1312.57), (1564.35, 2370.83), (2562.78, 3369.26), (3539.78, 4346.27),
        (4541.27, 5347.75), (5548.45, 6354.93), (6527.43, 7413.74)]  # Sun..Sat underline spans
FIRST_ROW_Y = 3840.0      # baseline of first week's underline (PDF coords, 1/10 pt)
FIVE_ROW_LAST_Y = 964.273  # last underline in the original 5-week layout
SIX_ROW_LAST_Y = 420.0     # 6-week months: last rule 42 pt from the bottom, as in May/Aug 2026
SRC_ROWS = [3840.0, 3159.64, 2402.14, 1721.77, 964.273]

FORM_RE = re.compile(r"q\n((?:(?!\nq\n).)*?)W n\n/(R\d+) Do\n", re.S)


def content(page):
    return page.get_contents().get_data().decode("latin1")


def grid_forms(page, src_month):
    """Map day-number -> (clip ops, form name, source row y, source col) for a grid page,
    plus the weekday header form snippets."""
    c = content(page)
    first_wd = (calendar.weekday(SRC_YEAR, src_month, 1) + 1) % 7  # 0 = Sunday
    ndays = calendar.monthrange(SRC_YEAR, src_month)[1]
    headers, numbers = [], []
    for m in FORM_RE.finditer(c):
        clip, name = m.group(1), m.group(2)
        nums = [float(v) for v in re.findall(r"-?\d+\.?\d*", clip)]
        y = nums[1]
        (headers if y > 4600 else numbers).append((clip, name))
    days = [d for d in range(1, ndays + 1) if not (src_month == 10 and d == 24)]
    assert len(numbers) == len(days), (len(numbers), len(days))
    out = {}
    for d, (clip, name) in zip(days, numbers):
        idx = first_wd + d - 1
        out[d] = (clip, name, SRC_ROWS[idx // 7], idx % 7)
    return headers, out


# Glyph boxes of the original numeral forms (Jan-2026 grid; the Oct-2026 forms sit at the
# same spots). day -> (right edge, bottom) in pt, PDF coordinates, measured with pdfminer.
_ROW_BOTTOM = [392.85, 321.98, 249.84, 178.91, 106.48]
_RIGHT = {1: 527.19, 2: 629.17, 3: 737.33,
          4: 128.46, 5: 233.2, 6: 330.28, 7: 427.21, 8: 524.99, 9: 629.91, 10: 739.03,
          11: 130.56, 12: 237.45, 13: 334.44, 14: 431.8, 15: 529.1, 16: 634.11, 17: 738.45,
          18: 132.62, 19: 237.44, 20: 336.4, 21: 431.55, 22: 531.36, 23: 635.99, 24: 740.75,
          25: 130.52, 26: 235.35, 27: 331.85, 28: 429.71, 29: 527.19, 30: 632.34, 31: 734.71}


def numeral_boxes(forms):
    """name -> (right, bottom) in 1/10 pt, and the median right inset / lift above the rule."""
    right, bottom, insets, lifts = {}, {}, [], []
    for d, (_, name, row_y, col) in forms.items():
        row = SRC_ROWS.index(row_y)
        right[name] = _RIGHT[d] * 10
        bottom[name] = _ROW_BOTTOM[row] * 10
        insets.append(COLS[col][1] - right[name])
        lifts.append(bottom[name] - row_y)
    return right, bottom, statistics.median(insets), statistics.median(lifts)


def rows_y(nrows):
    last = FIVE_ROW_LAST_Y if nrows <= 5 else SIX_ROW_LAST_Y
    step = (FIRST_ROW_Y - last) / (nrows - 1)
    return [FIRST_ROW_Y - i * step for i in range(nrows)]


def build_grid(year, month, tmpl_page, tmpl_month, inset, lift, num_right, num_bottom, red=False):
    headers, forms = grid_forms(tmpl_page, tmpl_month)
    c = content(tmpl_page)
    first_wd = (calendar.weekday(year, month, 1) + 1) % 7
    ndays = calendar.monthrange(year, month)[1]
    nrows = (first_wd + ndays + 6) // 7
    ys = rows_y(nrows)

    bg = "0 0.992188 0.984375 0.187988 k" if red else "0.84375 0.748047 0.599609 0.996094 k"
    fri = "0.84375 0.748047 0.599609 0.996094 k" if red else "0 0.992188 0.984375 0.187988 k"
    fri_font = re.search(r"/(R\d+) 23\.6625 Tf", c).group(1)
    gs = re.search(r"/(R\d+) gs\n30 w", c).group(1)

    ops = ["q 0.1 0 0 0.1 0 0 cm", "1 g", "0 0 7920 5760 re", "f", bg, "0 0 7920 5760 re", "f",
           f"/{gs} gs", "30 w", "4 M", "1 G", "506.262 4594.29 m", "7413.74 4594.29 l", "S"]
    for clip, name in headers:
        ops += ["q", clip + "W n", f"/{name} Do", "Q"]
    ops += [fri, "q", "10 0 0 10 0 0 cm BT", f"/{fri_font} 23.6625 Tf", "1 0 0 1 571.4 474.339 Tm",
            "[(\x00#)-0.0928586(\x00V)-0.408578(\x00,)]TJ", "ET", "Q"]

    # Underlines: every cell of every week, except trailing empty cells of the final week.
    ops += ["1 G", "7.5 w"]
    for r, y in enumerate(ys):
        for col, (x0, x1) in enumerate(COLS):
            cell = r * 7 + col
            if r == nrows - 1 and cell - first_wd + 1 > ndays:
                continue
            ops += [f"{x0:.3f} {y:.3f} m", f"{x1:.3f} {y:.3f} l", "S"]

    special = None
    for d in range(1, ndays + 1):
        idx = first_wd + d - 1
        r, col = idx // 7, idx % 7
        if red and d == 24:
            special = (r, col)
            continue
        clip, name, _, _ = forms[d]
        # Right-align each numeral to its underline and sit it a uniform height above it.
        dx = (COLS[col][1] - inset) - num_right[name]
        dy = (ys[r] + lift) - num_bottom[name]
        ops += ["q", f"1 0 0 1 {dx:.3f} {dy:.3f} cm", clip + "W n", f"/{name} Do", "Q"]

    if red and special:
        # Oct 24: black "24" with the praying hands + "6", moved from Sat/week-4 (2026) to its 2027 cell.
        r, col = special
        dx = COLS[col][0] - COLS[6][0]
        dy = ys[r] - SRC_ROWS[3]
        i0 = c.index("BT\n/R1461")
        txt = c[i0:c.index("ET", i0) + 2]
        j0 = c.index("q 753.196 794.809")
        img = c[j0:c.index("Q", j0) + 1]
        clip = ("6702.65 1917.19 m\n7455.85 2712 l\n7989.35 2206.43 l\n7236.15 1411.62 l\n"
                "6702.65 1917.19 l\nh\nW n\n")
        ops += ["q", f"1 0 0 1 {dx:.3f} {dy:.3f} cm",
                "0.84375 0.748047 0.599609 0.996094 k", "q", "10 0 0 10 0 0 cm", txt, "Q",
                "q", clip, img, "Q", "Q"]
    ops += ["Q"]
    return "\n".join(ops) + "\n"


def digit_fonts(pdf):
    """Find, for each digit, an embedded Open Sauce One subset that contains it (CIDs are shared)."""
    found = {}
    for page in pdf.pages:
        fonts = page["/Resources"].get("/Font", {})
        for _, ref in fonts.items():
            f = ref.get_object()
            if "OpenSauceOne" not in f["/BaseFont"]:
                continue
            cmap = f["/ToUnicode"].get_object().get_data().decode("latin1")
            for a, b, u in re.findall(r"<([0-9a-f]{4})><([0-9a-f]{4})><([0-9a-f]{4})>", cmap):
                ch = chr(int(u, 16))
                if ch.isdigit() and ch not in found and a == b:
                    found[ch] = (ref, int(a, 16))
    return found


def swap_year(writer_page, year, dfonts):
    """Replace the 2nd line of the stacked year ("26") with the target year's last two digits."""
    c = content(writer_page)
    blocks = list(re.finditer(r"BT\n/(R\d+) 33\.9975 Tf\n1 0 0 1 ([\d.]+) ([\d.]+) Tm\n(\[.*?\])TJ\nET", c))
    year_line = min(blocks, key=lambda m: float(m.group(3)))  # lowest of the stacked numbers
    d1, d2 = f"{year % 100:02d}"
    res = writer_page["/Resources"]
    fonts = res["/Font"]
    (f1, c1), (f2, c2) = dfonts[d1], dfonts[d2]
    fonts[NameObject("/Fy1")] = f1
    fonts[NameObject("/Fy2")] = f2
    new = (f"BT\n/Fy1 33.9975 Tf\n1 0 0 1 {year_line.group(2)} {year_line.group(3)} Tm\n"
           f"[({chr(0)}{chr(c1)})36.0286]TJ\n/Fy2 33.9975 Tf\n({chr(0)}{chr(c2)})Tj\nET")
    c = c[:year_line.start()] + new + c[year_line.end():]
    set_content(writer_page, c)


def set_content(page, text):
    s = DecodedStreamObject()
    s.set_data(text.encode("latin1"))
    page.replace_contents(s)  # stored as an indirect stream, as the PDF spec requires


def main():
    src, dst = sys.argv[1], sys.argv[2]
    year = int(sys.argv[3]) if len(sys.argv) > 3 else 2027
    reader = PdfReader(src)
    num_right, num_bottom = {}, {}
    for tp, tm in ((BLACK_GRID_TEMPLATE, 1), (RED_GRID_TEMPLATE, 10)):
        _, forms = grid_forms(reader.pages[tp - 1], tm)
        r, b, i, l = numeral_boxes(forms)
        num_right.update(r)
        num_bottom.update(b)
        if tm == 1:
            inset, lift = i, l

    w = PdfWriter()
    w.append(reader)  # keeps all resources; we then rewrite pages in place
    dfonts = digit_fonts(w)
    for m in range(1, 13):
        red = m == 10
        tp = RED_GRID_TEMPLATE if red else BLACK_GRID_TEMPLATE
        tm = 10 if red else 1
        grid = w.pages[GRID_PAGE[m] - 1]
        if GRID_PAGE[m] != tp:
            # point this page at the template's resources (numeral forms, fonts, images)
            grid[NameObject("/Resources")] = w.pages[tp - 1]["/Resources"]
        set_content(grid, build_grid(year, m, reader.pages[tp - 1], tm, inset, lift,
                                     num_right, num_bottom, red=red))
        swap_year(w.pages[TITLE_PAGE[m] - 1], year, dfonts)

    w.add_metadata({"/Title": f"you pretend to see life clearly, yearly - {year}",
                    "/Author": str(reader.metadata.get("/Author", ""))})
    w.compress_identical_objects(remove_duplicates=True, remove_unreferenced=True)
    with open(dst, "wb") as fh:
        w.write(fh)
    print("wrote", dst)


if __name__ == "__main__":
    main()
