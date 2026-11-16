<?php

namespace App\Services\Finance;

use RuntimeException;

/**
 * One Excel worksheet (the first sheet of a template) held in memory so an invoice can be filled in:
 * rows inserted or deleted (formulas, merged cells, links and the print area follow, as in Excel),
 * cells set, every formula worked out (the values are stored with the formulas, so the file shows
 * them even where nothing recalculates), and the file written back with the template's own styles.
 * It also draws the sheet as an HTML table for the on-screen preview.
 */
class Sheet
{
    /** @var array<int, array{attrs: string, cells: array<int, array>}> row => attributes and cells by column number */
    private array $rows = [];

    /** @var list<array{0:int,1:int,2:int,3:int}> merged ranges as [col1, row1, col2, row2] */
    private array $merges = [];

    /** @var list<string> */
    private array $strings = [];

    /** Row insertions and deletions, in order: ['insert', at, n] or ['delete', from, n]. */
    private array $ops = [];

    private array $computed = [];

    private string $xml;

    private ?array $styles = null;

    private function __construct(private string $template)
    {
        $zip = new \ZipArchive;
        if ($zip->open($template) !== true) {
            throw new RuntimeException("Can't open the template $template.");
        }
        $this->xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $shared = $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if ($shared !== false) {
            preg_match_all('#<si>(.*?)</si>#s', $shared, $items);
            foreach ($items[1] as $si) {
                preg_match_all('#<t(?: [^>]*)?>(.*?)</t>#s', $si, $t);
                $this->strings[] = html_entity_decode(implode('', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }
        $this->load();
    }

    public static function open(string $template): self
    {
        return new self($template);
    }

    // ----- Reading ---------------------------------------------------------------------------

    private function load(): void
    {
        preg_match('#<sheetData>(.*)</sheetData>|<sheetData/>#s', $this->xml, $m);
        preg_match_all('#<row ([^>]*?)(?:/>|>(.*?)</row>)#s', $m[1] ?? '', $rows, PREG_SET_ORDER);
        $shared = [];
        foreach ($rows as $row) {
            preg_match('# r="(\d+)"#', ' '.$row[1], $r);
            $attrs = trim(preg_replace('# (r|spans)="[^"]*"#', '', ' '.$row[1]));
            $cells = [];
            preg_match_all('#<c ([^>]*?)(?:/>|>(.*?)</c>)#s', $row[2] ?? '', $cs, PREG_SET_ORDER);
            foreach ($cs as $c) {
                preg_match('# ?r="([A-Z]+)(\d+)"#', ' '.$c[1], $ref);
                $cell = ['s' => $this->attr($c[1], 's'), 't' => $this->attr($c[1], 't'), 'v' => null, 'f' => null];
                $body = $c[2] ?? '';
                if (preg_match('#<v>(.*?)</v>#s', $body, $v)) {
                    $cell['v'] = html_entity_decode($v[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
                if (preg_match('#<is>(.*?)</is>#s', $body, $is)) {
                    preg_match_all('#<t(?: [^>]*)?>(.*?)</t>#s', $is[1], $t);
                    $cell['t'] = 'inlineStr';
                    $cell['v'] = html_entity_decode(implode('', $t[1]), ENT_QUOTES | ENT_XML1, 'UTF-8');
                }
                if (preg_match('#<f([^>]*)(?:/>|>(.*?)</f>)#s', $body, $f)) {
                    $col = self::colIndex($ref[1]);
                    $si = $this->attr($f[1], 'si');
                    $text = html_entity_decode($f[2] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
                    if ($this->attr($f[1], 't') === 'shared' && $si !== null) {
                        if ($text !== '') {
                            $shared[$si] = [$text, (int) $ref[2], $col];
                        } elseif (isset($shared[$si])) {
                            [$base, $br, $bc] = $shared[$si];
                            $text = self::translate($base, (int) $ref[2] - $br, $col - $bc);
                        }
                    }
                    $cell['f'] = $text === '' ? null : $text;
                }
                $cells[self::colIndex($ref[1])] = $cell;
            }
            $this->rows[(int) $r[1]] = ['attrs' => $attrs, 'cells' => $cells];
        }
        ksort($this->rows);

        preg_match_all('#<mergeCell ref="([A-Z]+)(\d+):([A-Z]+)(\d+)"/>#', $this->xml, $ms, PREG_SET_ORDER);
        foreach ($ms as $mc) {
            $this->merges[] = [self::colIndex($mc[1]), (int) $mc[2], self::colIndex($mc[3]), (int) $mc[4]];
        }
    }

    private function attr(string $attrs, string $name): ?string
    {
        return preg_match('# '.$name.'="([^"]*)"#', ' '.$attrs, $m) ? $m[1] : null;
    }

    /** What a cell shows: text, a number, or null when empty. Formulas give their worked-out value. */
    public function value(string $ref): string|float|null
    {
        [$col, $row] = self::split($ref);
        $cell = $this->rows[$row]['cells'][$col] ?? null;
        if (! $cell) {
            return null;
        }
        if ($cell['f'] !== null) {
            return $this->evaluate($col, $row);
        }

        return match ($cell['t']) {
            's' => $this->strings[(int) $cell['v']] ?? '',
            'inlineStr', 'str' => $cell['v'],
            'b', 'e' => $cell['v'],
            default => $cell['v'] === null || $cell['v'] === '' ? null : (float) $cell['v'],
        };
    }

    /** The text a cell holds (numbers as typed), '' when empty. */
    public function text(string $ref): string
    {
        $v = $this->value($ref);

        return is_float($v) ? self::number($v) : (string) $v;
    }

    public function formula(string $ref): ?string
    {
        [$col, $row] = self::split($ref);

        return $this->rows[$row]['cells'][$col]['f'] ?? null;
    }

    public function merges(): array
    {
        return $this->merges;
    }

    // ----- Changing --------------------------------------------------------------------------

    /** Put text (null or '' empties the cell), keeping the cell's style. */
    public function setText(string $ref, ?string $text): void
    {
        $this->put($ref, $text === null || $text === '' ? ['t' => null, 'v' => null, 'f' => null] : ['t' => 'inlineStr', 'v' => $text, 'f' => null]);
    }

    public function setNumber(string $ref, int|float|null $number): void
    {
        $this->put($ref, ['t' => null, 'v' => $number === null ? null : self::number((float) $number), 'f' => null]);
    }

    public function setFormula(string $ref, string $formula): void
    {
        $this->put($ref, ['t' => null, 'v' => null, 'f' => ltrim($formula, '=')]);
    }

    public function setStyle(string $ref, ?string $style): void
    {
        [$col, $row] = self::split($ref);
        $this->rows[$row] ??= ['attrs' => '', 'cells' => []];
        $this->rows[$row]['cells'][$col] = array_merge($this->rows[$row]['cells'][$col] ?? ['t' => null, 'v' => null, 'f' => null], ['s' => $style]);
    }

    private function put(string $ref, array $data): void
    {
        [$col, $row] = self::split($ref);
        $this->rows[$row] ??= ['attrs' => '', 'cells' => []];
        $this->rows[$row]['cells'][$col] = array_merge($this->rows[$row]['cells'][$col] ?? ['s' => null], $data);
        $this->computed = [];
    }

    /** A row's cells (column => cell) and attributes, to copy its look to new rows. */
    public function rowSnapshot(int $row): array
    {
        return $this->rows[$row] ?? ['attrs' => '', 'cells' => []];
    }

    /** Make a row look like a snapshot: same height, same cell styles, nothing in it. */
    public function resetRow(int $row, array $snapshot): void
    {
        $cells = [];
        foreach ($snapshot['cells'] as $col => $cell) {
            $cells[$col] = ['s' => $cell['s'], 't' => null, 'v' => null, 'f' => null];
        }
        $this->rows[$row] = ['attrs' => $snapshot['attrs'], 'cells' => $cells];
        $this->computed = [];
    }

    /** Insert $n empty rows before $at (rows from $at move down), as Excel does. */
    public function insertRows(int $at, int $n): void
    {
        if ($n <= 0) {
            return;
        }
        $this->ops[] = ['insert', $at, $n];
        $map = fn (int $r) => $r >= $at ? $r + $n : $r;
        $this->remap($map, fn (int $r) => true);
        $this->merges = array_map(fn ($m) => [$m[0], $map($m[1]), $m[2], $map($m[3])], $this->merges);
    }

    /** Delete rows $from .. $from+$n-1 (rows below move up). */
    public function deleteRows(int $from, int $n): void
    {
        if ($n <= 0) {
            return;
        }
        $this->ops[] = ['delete', $from, $n];
        $end = $from + $n - 1;
        $map = fn (int $r) => $r > $end ? $r - $n : ($r >= $from ? $from : $r);
        $this->remap($map, fn (int $r) => $r < $from || $r > $end);
        $merges = [];
        foreach ($this->merges as $m) {
            if ($m[1] >= $from && $m[3] <= $end) {
                continue;
            }
            $r2 = $m[3] > $end ? $m[3] - $n : ($m[3] >= $from ? $from - 1 : $m[3]);
            $m = [$m[0], $map($m[1]), $m[2], $r2];
            if ($m[3] >= $m[1] && ($m[3] > $m[1] || $m[2] > $m[0])) {
                $merges[] = $m;
            }
        }
        $this->merges = $merges;
    }

    private function remap(callable $map, callable $keep): void
    {
        $rows = [];
        foreach ($this->rows as $r => $row) {
            if (! $keep($r)) {
                continue;
            }
            foreach ($row['cells'] as $col => $cell) {
                if ($cell['f'] !== null) {
                    $row['cells'][$col]['f'] = self::shiftRows($cell['f'], $map);
                }
            }
            $rows[$map($r)] = $row;
        }
        ksort($rows);
        $this->rows = $rows;
        $this->computed = [];
    }

    /** Remove every merge that touches rows $from..$to; returns them. */
    public function unmergeRows(int $from, int $to): array
    {
        $gone = array_values(array_filter($this->merges, fn ($m) => $m[1] <= $to && $m[3] >= $from));
        $this->merges = array_values(array_filter($this->merges, fn ($m) => ! ($m[1] <= $to && $m[3] >= $from)));

        return $gone;
    }

    public function merge(int $col1, int $row1, int $col2, int $row2): void
    {
        $this->merges[] = [$col1, $row1, $col2, $row2];
    }

    // ----- Formulas --------------------------------------------------------------------------

    /** Every formula's value, keyed by "A1" ref. */
    public function calculate(): array
    {
        foreach ($this->rows as $r => $row) {
            foreach ($row['cells'] as $c => $cell) {
                if ($cell['f'] !== null) {
                    $this->evaluate($c, $r);
                }
            }
        }

        return $this->computed;
    }

    private array $busy = [];

    private function evaluate(int $col, int $row): float
    {
        $key = self::colName($col).$row;
        if (array_key_exists($key, $this->computed)) {
            return $this->computed[$key];
        }
        if (isset($this->busy[$key])) {
            return 0.0; // a circular reference counts as 0
        }
        $this->busy[$key] = true;
        try {
            $value = (new Formula($this->rows[$row]['cells'][$col]['f'], fn (int $c, int $r) => $this->numberAt($c, $r)))->value();
        } catch (\Throwable) {
            $value = 0.0;
        }
        unset($this->busy[$key]);

        return $this->computed[$key] = round($value, 10);
    }

    private function numberAt(int $col, int $row): float
    {
        $cell = $this->rows[$row]['cells'][$col] ?? null;
        if (! $cell) {
            return 0.0;
        }
        if ($cell['f'] !== null) {
            return $this->evaluate($col, $row);
        }
        if (in_array($cell['t'], ['s', 'inlineStr', 'str', 'e'], true)) {
            $text = $cell['t'] === 's' ? ($this->strings[(int) $cell['v']] ?? '') : (string) $cell['v'];

            return is_numeric(trim($text)) ? (float) trim($text) : 0.0;
        }

        return is_numeric($cell['v']) ? (float) $cell['v'] : 0.0;
    }

    // ----- Writing ---------------------------------------------------------------------------

    public function save(string $path): void
    {
        $values = $this->calculate();
        ksort($this->rows);
        if (! copy($this->template, $path)) {
            throw new RuntimeException('Could not copy the invoice template.');
        }

        $esc = fn ($x) => htmlspecialchars((string) $x, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $data = '';
        $maxRow = 1;
        $maxCol = 1;
        foreach ($this->rows as $r => $row) {
            $cells = $row['cells'];
            ksort($cells);
            $xml = '';
            foreach ($cells as $c => $cell) {
                $ref = self::colName($c).$r;
                $open = '<c r="'.$ref.'"'.($cell['s'] !== null ? ' s="'.$cell['s'].'"' : '');
                if ($cell['f'] !== null) {
                    $xml .= $open.'><f>'.$esc($cell['f']).'</f><v>'.self::number($values[$ref] ?? 0).'</v></c>';
                } elseif ($cell['v'] === null || $cell['v'] === '') {
                    $xml .= $open.'/>';
                } elseif ($cell['t'] === 'inlineStr') {
                    $xml .= $open.' t="inlineStr"><is><t xml:space="preserve">'.$esc($cell['v']).'</t></is></c>';
                } else {
                    $xml .= $open.($cell['t'] ? ' t="'.$cell['t'].'"' : '').'><v>'.$esc($cell['v']).'</v></c>';
                }
                if ($cell['v'] !== null || $cell['f'] !== null) {
                    $maxRow = max($maxRow, $r);
                    $maxCol = max($maxCol, $c);
                }
            }
            $attrs = $row['attrs'] === '' ? '' : ' '.$row['attrs'];
            $data .= $xml === '' ? '<row r="'.$r.'"'.$attrs.'/>' : '<row r="'.$r.'"'.$attrs.'>'.$xml.'</row>';
        }

        $sheet = preg_replace('#<sheetData>.*</sheetData>|<sheetData/>#s', '<sheetData>'.str_replace(['\\', '$'], ['\\\\', '\\$'], $data).'</sheetData>', $this->xml, 1);
        $merges = implode('', array_map(fn ($m) => '<mergeCell ref="'.self::colName($m[0]).$m[1].':'.self::colName($m[2]).$m[3].'"/>', $this->merges));
        $sheet = preg_replace('#<mergeCells[^>]*>.*?</mergeCells>#s', $merges === '' ? '' : '<mergeCells count="'.count($this->merges).'">'.$merges.'</mergeCells>', $sheet);
        // Links, the used range: move with the rows. The view opens at the top with nothing selected.
        $sheet = preg_replace_callback('#(<hyperlink [^>]*ref=")([^"]+)#', fn ($m) => $m[1].$this->shiftOutside($m[2]), $sheet);
        $sheet = preg_replace('#<dimension ref="[^"]*"/>#', '<dimension ref="A1:'.self::colName($maxCol).$maxRow.'"/>', $sheet);
        $sheet = preg_replace('# topLeftCell="[^"]*"#', '', $sheet);
        $sheet = preg_replace('#<selection [^>]*/>#', '', $sheet);

        $zip = new \ZipArchive;
        $zip->open($path);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        // Excel works the formulas out again on opening; the stale calculation chain goes.
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $workbook = preg_replace_callback('#(<definedName [^>]*>)(.*?)(</definedName>)#s', fn ($m) => $m[1].preg_replace_callback('#!(.+)$#', fn ($x) => '!'.$this->shiftOutside($x[1]), $m[2]).$m[3], $workbook);
        $workbook = preg_match('#<calcPr[^>]*/>#', $workbook)
            ? preg_replace_callback('#<calcPr([^>]*)/>#', fn ($m) => '<calcPr'.preg_replace('# fullCalcOnLoad="[^"]*"#', '', $m[1]).' fullCalcOnLoad="1"/>', $workbook)
            : str_replace('</workbook>', '<calcPr fullCalcOnLoad="1"/></workbook>', $workbook);
        $zip->addFromString('xl/workbook.xml', $workbook);
        if ($zip->locateName('xl/calcChain.xml') !== false) {
            $zip->deleteName('xl/calcChain.xml');
            $zip->addFromString('xl/_rels/workbook.xml.rels', preg_replace('#<Relationship [^>]*calcChain[^>]*/>#', '', (string) $zip->getFromName('xl/_rels/workbook.xml.rels')));
            $zip->addFromString('[Content_Types].xml', preg_replace('#<Override [^>]*calcChain[^>]*/>#', '', (string) $zip->getFromName('[Content_Types].xml')));
        }
        $zip->close();
    }

    /** A ref outside the cells (print area, link) through every row insertion/deletion so far. */
    private function shiftOutside(string $refs): string
    {
        foreach ($this->ops as [$op, $at, $n]) {
            $end = $at + $n - 1;
            $refs = self::shiftRows($refs, $op === 'insert'
                ? fn (int $r) => $r >= $at ? $r + $n : $r
                : fn (int $r) => $r > $end ? $r - $n : ($r >= $at ? $at : $r));
        }

        return $refs;
    }

    // ----- Preview ---------------------------------------------------------------------------

    /** The sheet as an HTML table, from the print area (or the used range), roughly as printed. */
    public function html(array $dates = []): string
    {
        $values = $this->calculate();
        ksort($this->rows);
        $styles = $this->styles();
        [$c1, $r1, $c2, $r2] = $this->area();

        $widths = [];
        preg_match_all('#<col min="(\d+)" max="(\d+)"[^>]*? width="([\d.]+)"#', $this->xml, $cols, PREG_SET_ORDER);
        foreach ($cols as $col) {
            for ($i = (int) $col[1]; $i <= min((int) $col[2], $c2); $i++) {
                $widths[$i] = (float) $col[3];
            }
        }
        $covered = [];
        $spans = [];
        foreach ($this->merges as [$mc1, $mr1, $mc2, $mr2]) {
            $spans["$mc1:$mr1"] = [$mc2 - $mc1 + 1, $mr2 - $mr1 + 1];
            for ($r = $mr1; $r <= $mr2; $r++) {
                for ($c = $mc1; $c <= $mc2; $c++) {
                    if ($r !== $mr1 || $c !== $mc1) {
                        $covered["$c:$r"] = true;
                    }
                }
            }
        }

        $e = fn ($x) => htmlspecialchars((string) $x, ENT_QUOTES, 'UTF-8');
        $html = '<table class="xl-sheet"><colgroup>';
        for ($c = $c1; $c <= $c2; $c++) {
            $html .= '<col style="width:'.round(($widths[$c] ?? 9) * 7.5).'px">';
        }
        $html .= '</colgroup><tbody>';
        for ($r = $r1; $r <= $r2; $r++) {
            $row = $this->rows[$r] ?? ['attrs' => '', 'cells' => []];
            if (str_contains($row['attrs'], 'hidden="1"')) {
                continue;
            }
            $height = preg_match('#ht="([\d.]+)"#', $row['attrs'], $h) ? round((float) $h[1] * 1.33) : 20;
            $html .= '<tr style="height:'.$height.'px">';
            for ($c = $c1; $c <= $c2; $c++) {
                if (isset($covered["$c:$r"])) {
                    continue;
                }
                $cell = $row['cells'][$c] ?? null;
                $ref = self::colName($c).$r;
                $style = $styles[$cell['s'] ?? 0] ?? $styles[0] ?? [];
                $css = [];
                if ($style['bold'] ?? false) {
                    $css[] = 'font-weight:700';
                }
                if ($align = $style['align'] ?? null) {
                    $css[] = 'text-align:'.$align;
                }
                if ($style['wrap'] ?? false) {
                    $css[] = 'white-space:pre-wrap';
                }
                $span = $spans["$c:$r"] ?? null;
                // A merged cell takes the borders of its last cells too.
                $borders = $style['border'] ?? [];
                if ($span) {
                    $last = $styles[$this->rows[$r + $span[1] - 1]['cells'][$c + $span[0] - 1]['s'] ?? 0] ?? [];
                    $borders['right'] = ($borders['right'] ?? false) || ($last['border']['right'] ?? false);
                    $borders['bottom'] = ($borders['bottom'] ?? false) || ($last['border']['bottom'] ?? false);
                }
                foreach (['top', 'right', 'bottom', 'left'] as $side) {
                    if ($borders[$side] ?? false) {
                        $css[] = "border-$side:1px solid #374151";
                    }
                }
                $value = $cell ? ($cell['f'] !== null ? ($values[$ref] ?? 0.0) : $this->value($ref)) : null;
                if (is_float($value)) {
                    $isDate = in_array($ref, $dates, true) || ($style['date'] ?? null);
                    $text = $isDate ? self::dateText($value, $style['date'] ?? 'd-m-Y') : self::numberText($value, $style['decimals'] ?? null, $style['grouping'] ?? false);
                    if (! ($style['align'] ?? null)) {
                        $css[] = 'text-align:right';
                    }
                } else {
                    $text = (string) $value;
                }
                $attrs = ($span && $span[0] > 1 ? ' colspan="'.$span[0].'"' : '').($span && $span[1] > 1 ? ' rowspan="'.$span[1].'"' : '');
                $html .= '<td'.$attrs.($css ? ' style="'.implode(';', $css).'"' : '').'>'.nl2br($e($text)).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    /** [col1, row1, col2, row2] of the print area, or of the used range. */
    private function area(): array
    {
        $zip = new \ZipArchive;
        $zip->open($this->template);
        $workbook = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        if (preg_match('#_xlnm\.Print_Area[^>]*>[^<]*!\$?([A-Z]+)\$?(\d+):\$?([A-Z]+)\$?(\d+)<#', $workbook, $m)) {
            $area = $this->shiftOutside("$m[1]$m[2]:$m[3]$m[4]");
            preg_match('#([A-Z]+)(\d+):([A-Z]+)(\d+)#', $area, $a);

            return [self::colIndex($a[1]), (int) $a[2], self::colIndex($a[3]), (int) $a[4]];
        }
        $maxRow = 1;
        $maxCol = 1;
        $minRow = PHP_INT_MAX;
        foreach ($this->rows as $r => $row) {
            foreach ($row['cells'] as $c => $cell) {
                if ($cell['v'] !== null || $cell['f'] !== null) {
                    $maxRow = max($maxRow, $r);
                    $maxCol = max($maxCol, $c);
                    $minRow = min($minRow, $r);
                }
            }
        }
        $minCol = PHP_INT_MAX;
        foreach ($this->rows as $row) {
            foreach ($row['cells'] as $c => $cell) {
                if ($cell['v'] !== null || $cell['f'] !== null) {
                    $minCol = min($minCol, $c);
                }
            }
        }

        return [$minCol === PHP_INT_MAX ? 1 : $minCol, $minRow === PHP_INT_MAX ? 1 : $minRow, $maxCol, $maxRow];
    }

    /** Per cell style (xf index): bold, alignment, borders, number format. */
    private function styles(): array
    {
        if ($this->styles !== null) {
            return $this->styles;
        }
        $zip = new \ZipArchive;
        $zip->open($this->template);
        $xml = (string) $zip->getFromName('xl/styles.xml');
        $zip->close();

        $formats = [];
        preg_match_all('#<numFmt numFmtId="(\d+)" formatCode="([^"]*)"#', $xml, $nf, PREG_SET_ORDER);
        foreach ($nf as $f) {
            $formats[(int) $f[1]] = html_entity_decode($f[2], ENT_QUOTES | ENT_XML1);
        }
        $fonts = [];
        if (preg_match('#<fonts[^>]*>(.*?)</fonts>#s', $xml, $fs)) {
            preg_match_all('#<font>(.*?)</font>|<font/>#s', $fs[1], $each);
            foreach ($each[0] as $font) {
                $fonts[] = str_contains($font, '<b/>') || str_contains($font, '<b val="1"/>');
            }
        }
        $borders = [];
        if (preg_match('#<borders[^>]*>(.*?)</borders>#s', $xml, $bs)) {
            preg_match_all('#<border(?: [^>]*)?(?:/>|>(.*?)</border>)#s', $bs[1], $each);
            foreach ($each[1] as $border) {
                $side = fn ($s) => (bool) preg_match('#<'.$s.' style="#', $border);
                $borders[] = ['top' => $side('top'), 'right' => $side('right'), 'bottom' => $side('bottom'), 'left' => $side('left')];
            }
        }
        $this->styles = [];
        if (preg_match('#<cellXfs[^>]*>(.*?)</cellXfs>#s', $xml, $xs)) {
            preg_match_all('#<xf ([^>]*?)(?:/>|>(.*?)</xf>)#s', $xs[1], $each, PREG_SET_ORDER);
            foreach ($each as $xf) {
                $id = (int) ($this->attr($xf[1], 'numFmtId') ?? 0);
                $code = $formats[$id] ?? null;
                $date = null;
                if (($id >= 14 && $id <= 22) || ($code && preg_match('#[dmy]#i', preg_replace('#"[^"]*"|\[[^\]]*\]#', '', $code)) && ! str_contains($code, '0'))) {
                    $plain = strtolower(preg_replace('#"[^"]*"|\[[^\]]*\]#', '', (string) $code));
                    $date = ($id === 17 || (str_contains($plain, 'mmm') && ! str_contains($plain, 'd'))) ? 'M-y' : (str_contains($plain, 'mmm') ? 'd-M-y' : 'd-m-Y');
                }
                $decimals = null;
                if ($code && preg_match('#0\.(0+)#', explode(';', $code)[0], $d)) {
                    $decimals = strlen($d[1]);
                } elseif (in_array($id, [2, 4, 10, 40, 43, 44], true)) {
                    $decimals = 2;
                } elseif (in_array($id, [1, 3, 9, 37, 38, 41, 42], true) || ($code && preg_match('#^[^.;]*0[^.;]*(;|$)#', $code))) {
                    $decimals = 0;
                }
                $this->styles[] = [
                    'bold' => $fonts[(int) ($this->attr($xf[1], 'fontId') ?? 0)] ?? false,
                    'border' => $borders[(int) ($this->attr($xf[1], 'borderId') ?? 0)] ?? [],
                    'align' => preg_match('#horizontal="(left|center|right|centerContinuous)"#', $xf[2] ?? '', $al) ? ($al[1] === 'centerContinuous' ? 'center' : $al[1]) : null,
                    'wrap' => str_contains($xf[2] ?? '', 'wrapText="1"'),
                    'date' => $date,
                    'decimals' => $decimals,
                    'grouping' => in_array($id, [3, 4, 37, 38, 39, 40, 41, 42, 43, 44], true) || ($code !== null && str_contains($code, '#,##')),
                ];
            }
        }

        return $this->styles;
    }

    // ----- Helpers ---------------------------------------------------------------------------

    public static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }

    public static function colName(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    /** "G17" => [7, 17] */
    public static function split(string $ref): array
    {
        if (! preg_match('#^\$?([A-Z]+)\$?(\d+)$#', $ref, $m)) {
            throw new RuntimeException("Not a cell: $ref");
        }

        return [self::colIndex($m[1]), (int) $m[2]];
    }

    private const REF = '#(?<![A-Za-z0-9_.$"])(\$?)([A-Z]{1,3})(\$?)(\d+)(?![\d(A-Za-z_])#';

    /** Move every row number in a formula (absolute or not) through $map, as inserting rows does. */
    public static function shiftRows(string $formula, callable $map): string
    {
        return preg_replace_callback(self::REF, fn ($m) => $m[1].$m[2].$m[3].$map((int) $m[4]), $formula);
    }

    /** A shared formula copied $dr rows and $dc columns away: relative refs move, $-fixed ones don't. */
    public static function translate(string $formula, int $dr, int $dc): string
    {
        return preg_replace_callback(self::REF, fn ($m) => $m[1].($m[1] === '' ? self::colName(self::colIndex($m[2]) + $dc) : $m[2]).$m[3].($m[3] === '' ? (int) $m[4] + $dr : $m[4]), $formula);
    }

    /** A number as Excel stores it. */
    public static function number(float $n): string
    {
        if (floor($n) == $n && abs($n) < 1e15) {
            return (string) (int) $n;
        }

        return rtrim(rtrim(sprintf('%.10F', $n), '0'), '.');
    }

    /** Excel day number of a Y-m-d date. */
    public static function serial(string $date): int
    {
        return (int) ((new \DateTimeImmutable($date.' 00:00:00', new \DateTimeZone('UTC')))->getTimestamp() / 86400) + 25569;
    }

    public static function fromSerial(float $serial): string
    {
        return gmdate('Y-m-d', (int) round(($serial - 25569) * 86400));
    }

    private static function dateText(float $serial, string $format): string
    {
        return gmdate($format, (int) round(($serial - 25569) * 86400));
    }

    /** Indian digit grouping (12,40,426.26) where the sheet groups digits. */
    private static function numberText(float $n, ?int $decimals, bool $grouping): string
    {
        $decimals ??= abs($n - round($n)) < 0.005 ? 0 : 2;
        $s = number_format(abs($n), $decimals, '.', '');
        if ($grouping) {
            [$int, $frac] = array_pad(explode('.', $s), 2, null);
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $int = ($rest !== '' && $rest !== false ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).',' : '').$last3;
            $s = $int.($frac !== null ? '.'.$frac : '');
        }

        return ($n < 0 && (float) $s != 0 ? '-' : '').$s;
    }
}
