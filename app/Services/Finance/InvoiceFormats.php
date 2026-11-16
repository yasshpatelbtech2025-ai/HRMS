<?php

namespace App\Services\Finance;

use Illuminate\Support\Str;

/**
 * The client invoice formats of config/finance_invoices.php: what each one's form asks for,
 * the starting values (the template's own), and the filled-in sheet.
 *
 * Values are ['fields' => [cell => value], 'blocks' => [[row, ...], ...]], a row being
 * [column => value] plus 'kind' and its params; numbers stay text as typed, months are Y-m,
 * dates Y-m-d. Cells are always the template's: they are moved to where they end up here.
 */
class InvoiceFormats
{
    public static function all(): array
    {
        return config('finance_invoices.formats');
    }

    public static function find(string $key): ?array
    {
        $format = self::all()[$key] ?? null;

        return $format ? self::normalize($key, $format) : null;
    }

    /** Fields and columns as [label, type, suggest], formula columns with type 'formula'. */
    private static function normalize(string $key, array $format): array
    {
        $field = fn ($spec) => is_array($spec) ? ['label' => $spec[0], 'type' => $spec[1] ?? 'text'] : ['label' => $spec, 'type' => 'text'];
        $format['key'] = $key;
        $format['annexure'] ??= false;
        $format['fields'] = array_map($field, $format['fields'] ?? []);
        $format['blocks'] = array_map(function (array $block) {
            $block['serial'] ??= null;
            $block['kinds'] ??= [];
            $block['params'] ??= [];
            $block['columns'] = collect($block['columns'])->map(function ($spec) {
                $spec = is_array($spec) ? $spec : [$spec];
                $type = $spec[1] ?? 'text';
                if (str_starts_with($type, '=')) {
                    return ['label' => $spec[0], 'type' => 'formula', 'formula' => substr($type, 1), 'suggest' => false];
                }

                return ['label' => $spec[0], 'type' => $type, 'suggest' => ($spec[2] ?? null) === 'suggest'];
            })->all();

            return $block;
        }, $format['blocks'] ?? []);

        return $format;
    }

    public static function template(array $format): string
    {
        return resource_path('templates/invoices/'.$format['file']);
    }

    /** The template's own values: its header, and its item rows (empty ones left out). */
    public static function defaults(array $format): array
    {
        $sheet = Sheet::open(self::template($format));
        $fields = [];
        foreach ($format['fields'] as $cell => $field) {
            $fields[$cell] = self::read($sheet, $cell, $field['type']);
        }
        if ($format['no']) {
            $fields[$format['no']] = $sheet->text($format['no']);
        }
        if ($format['date']) {
            $fields[$format['date']] = now()->toDateString();
        }

        $blocks = [];
        foreach ($format['blocks'] as $block) {
            $rows = [];
            for ($r = $block['rows'][0]; $r <= $block['rows'][1]; $r++) {
                $row = [];
                foreach ($block['columns'] as $col => $column) {
                    if ($column['type'] !== 'formula') {
                        $row[$col] = self::read($sheet, $col.$r, $column['type']);
                    }
                }
                if (collect($row)->every(fn ($v) => $v === '' || $v === '0')) {
                    continue;
                }
                foreach ($block['params'] as $param => $label) {
                    $row[$param] = self::param($block, $sheet, $r, $param);
                }
                if ($block['kinds']) {
                    $row['kind'] = self::guessKind($block, $row);
                }
                $rows[] = $row;
            }
            $blocks[] = $rows;
        }

        return ['fields' => $fields, 'blocks' => $blocks];
    }

    private static function read(Sheet $sheet, string $cell, string $type): string
    {
        $value = $sheet->value($cell);

        return match (true) {
            $value === null => '',
            $type === 'month' && is_float($value) => substr(Sheet::fromSerial($value), 0, 7),
            $type === 'date' && is_float($value) => Sheet::fromSerial($value),
            is_float($value) => Sheet::number(round($value, 2)),
            default => trim((string) $value),
        };
    }

    /** A param out of the template's formula, e.g. the 153.01 of "G14*153.01". */
    private static function param(array $block, Sheet $sheet, int $r, string $param): string
    {
        foreach ($block['columns'] as $col => $column) {
            if ($column['type'] === 'formula' && str_contains($column['formula'], '{'.$param.'}') && ($f = $sheet->formula($col.$r))) {
                $pattern = '#^'.str_replace(['\{r\}', '\{'.$param.'\}'], [(string) $r, '([\d.]+)'], preg_quote($column['formula'], '#')).'$#';
                if (preg_match($pattern, str_replace(' ', '', ltrim($f, '=+')), $m)) {
                    return $m[1];
                }
            }
        }

        return '';
    }

    private static function guessKind(array $block, array $row): string
    {
        $text = implode(' ', array_filter($row, 'is_string'));
        $kinds = array_keys($block['kinds']);

        return preg_match('#\bOT\b|over\s*time#i', $text) && in_array('ot', $kinds, true) ? 'ot' : $kinds[0];
    }

    /** The template filled in with the values. */
    public static function build(array $format, array $values): Sheet
    {
        $sheet = Sheet::open(self::template($format));

        // Item rows: as many as there are items (at least one), bottom block first so the
        // template rows above stay where they are.
        $counts = [];
        foreach ($format['blocks'] as $i => $block) {
            $counts[$i] = max(1, count($values['blocks'][$i] ?? []));
        }
        $delta = fn (int $i) => $counts[$i] - ($format['blocks'][$i]['rows'][1] - $format['blocks'][$i]['rows'][0] + 1);
        $final = function (int $row) use ($format, $delta) {
            $moved = $row;
            foreach ($format['blocks'] as $i => $block) {
                if ($block['rows'][1] < $row) {
                    $moved += $delta($i);
                }
            }

            return $moved;
        };
        $finalRef = function (string $ref) use ($final) {
            [$col, $row] = Sheet::split($ref);

            return Sheet::colName($col).$final($row);
        };

        $order = array_keys($format['blocks']);
        usort($order, fn ($a, $b) => $format['blocks'][$b]['rows'][0] <=> $format['blocks'][$a]['rows'][0]);
        foreach ($order as $i) {
            [$first, $last] = $format['blocks'][$i]['rows'];
            $look = $sheet->rowSnapshot($first);
            $pattern = array_filter($sheet->merges(), fn ($m) => $m[1] === $first && $m[3] === $first);
            $sheet->unmergeRows($first, $last);
            $d = $delta($i);
            if ($d > 0) {
                $sheet->insertRows($last, $d);
            } elseif ($d < 0) {
                $sheet->deleteRows($first + $counts[$i], -$d);
            }
            for ($k = 0; $k < $counts[$i]; $k++) {
                $sheet->resetRow($first + $k, $look);
                foreach ($pattern as $m) {
                    $sheet->merge($m[0], $first + $k, $m[2], $first + $k);
                }
            }
        }

        // The items, numbered on from block to block.
        $serial = 0;
        $rowsOf = [];
        foreach ($format['blocks'] as $i => $block) {
            $start = $final($block['rows'][0]);
            $items = array_values($values['blocks'][$i] ?? []);
            $rowsOf[$i] = ['first' => $start, 'last' => $start + $counts[$i] - 1, 'kinds' => []];
            foreach ($items as $k => $item) {
                $r = $start + $k;
                if ($block['serial']) {
                    $sheet->setNumber($block['serial'].$r, ++$serial);
                }
                if ($block['kinds']) {
                    $rowsOf[$i]['kinds'][$item['kind'] ?? array_key_first($block['kinds'])][] = $r;
                }
                foreach ($block['columns'] as $col => $column) {
                    $value = trim((string) ($item[$col] ?? ''));
                    if ($column['type'] === 'formula') {
                        $formula = str_replace('{r}', (string) $r, $column['formula']);
                        foreach ($block['params'] as $param => $label) {
                            $formula = str_replace('{'.$param.'}', Sheet::number(self::toNumber($item[$param] ?? '') ?? 0), $formula);
                        }
                        $sheet->setFormula($col.$r, $formula);
                    } else {
                        self::write($sheet, $col.$r, $column['type'], $value);
                    }
                }
            }
        }

        foreach ($format['fields'] as $cell => $field) {
            self::write($sheet, $finalRef($cell), $field['type'], trim((string) ($values['fields'][$cell] ?? '')));
        }
        if ($format['no']) {
            $sheet->setText($finalRef($format['no']), trim((string) ($values['fields'][$format['no']] ?? '')));
        }
        if ($format['date']) {
            self::write($sheet, $finalRef($format['date']), 'date', (string) ($values['fields'][$format['date']] ?? ''));
        }

        foreach ($format['formulas'] ?? [] as $cell => $formula) {
            $formula = preg_replace_callback('#\{(first|last)(?::(\d+))?\}#', fn ($m) => (string) $rowsOf[(int) ($m[2] ?? 1) - 1][$m[1]], $formula);
            $formula = preg_replace_callback('#\{r:(\d+)\}#', fn ($m) => (string) $final((int) $m[1]), $formula);
            $formula = preg_replace_callback('#\{sum:([A-Z]+):(\w+)(?::(\d+))?\}#', function ($m) use ($rowsOf) {
                $rows = $rowsOf[(int) ($m[3] ?? 1) - 1]['kinds'][$m[2]] ?? [];

                return $rows ? implode('+', array_map(fn ($r) => $m[1].$r, $rows)) : '0';
            }, $formula);
            $sheet->setFormula($finalRef($cell), $formula);
        }

        return $sheet;
    }

    /** Where the template's cell is in the built sheet (rows added or taken away above it). */
    public static function cellAfter(array $format, array $values, string $ref): string
    {
        [$col, $row] = Sheet::split($ref);
        $moved = $row;
        foreach ($format['blocks'] as $i => $block) {
            if ($block['rows'][1] < $row) {
                $moved += max(1, count($values['blocks'][$i] ?? [])) - ($block['rows'][1] - $block['rows'][0] + 1);
            }
        }

        return Sheet::colName($col).$moved;
    }

    private static function write(Sheet $sheet, string $ref, string $type, string $value): void
    {
        match ($type) {
            'number' => $sheet->setNumber($ref, self::toNumber($value)),
            'date' => preg_match('#^\d{4}-\d{2}-\d{2}$#', $value) ? $sheet->setNumber($ref, Sheet::serial($value)) : $sheet->setText($ref, $value),
            'month' => preg_match('#^\d{4}-\d{2}$#', $value) ? $sheet->setNumber($ref, Sheet::serial($value.'-01')) : $sheet->setText($ref, $value),
            default => $sheet->setText($ref, $value),
        };
    }

    public static function toNumber(mixed $value): ?float
    {
        $value = str_replace([',', ' '], '', trim((string) $value));

        return is_numeric($value) ? (float) $value : null;
    }

    /** The grand total of the built sheet. */
    public static function total(array $format, array $values, ?Sheet $sheet = null): float
    {
        $sheet ??= self::build($format, $values);
        $value = $sheet->value(self::cellAfter($format, $values, $format['total']));

        return round(is_float($value) ? $value : (float) $value, 2);
    }

    /** The next invoice number in the financial year of $date, e.g. 26/27-365. */
    public static function nextNumber(string $date, iterable $taken): string
    {
        $d = \Carbon\CarbonImmutable::parse($date);
        $start = $d->month >= 4 ? $d->year : $d->year - 1;
        $prefix = sprintf('%02d/%02d-', $start % 100, ($start + 1) % 100);
        $max = 0;
        foreach ($taken as $no) {
            if (Str::startsWith((string) $no, $prefix) && preg_match('#(\d+)\s*$#', (string) $no, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return $prefix.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    /** The invoice numbers in the templates (the last ones issued on each format). */
    public static function templateNumbers(): array
    {
        return collect(self::all())->keys()->map(fn ($key) => self::find($key))->filter(fn ($f) => $f['no'])
            ->map(fn ($f) => Sheet::open(self::template($f))->text($f['no']))->values()->all();
    }
}
