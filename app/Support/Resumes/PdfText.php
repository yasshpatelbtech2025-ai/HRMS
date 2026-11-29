<?php

namespace App\Support\Resumes;

/**
 * The text of a PDF, read in PHP (no outside program parses the candidates' files), as lines of cells:
 * text on one baseline is one line, a wide gap between two pieces of it starts a new cell (a table
 * column, a label and its value). Handles the PDFs Word, Google Docs, Chrome, LibreOffice and most
 * resume sites make: compressed streams and object streams, Type0 (Identity-H) and simple fonts with
 * their ToUnicode maps, encodings and widths, and form XObjects. A scan without a text layer has no
 * text to read; a PDF locked with a password is refused.
 *
 * Limits keep a crafted file from tying up the server: pages, decoded bytes and time.
 */
final class PdfText
{
    private const MAX_PAGES = 25;

    private const MAX_STREAM_BYTES = 16 * 1024 * 1024;

    private const MAX_TOTAL_BYTES = 64 * 1024 * 1024;

    private const MAX_SECONDS = 12;

    private const IDENTITY = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    private const NO_FONT = ['bytes' => 1, 'map' => [], 'widths' => [], 'dw' => 500.0, 'scale' => 0.001, 'simple' => true];

    /** @var array<int, int> object number => where its value starts (after "N G obj") */
    private array $offsets = [];

    /** @var array<int, array{0: mixed, 1: ?int}> object number => [value, where its stream starts] */
    private array $parsed = [];

    /** @var array<int, mixed>|null objects kept inside object streams */
    private ?array $packed = null;

    /** @var array<string, array<string, mixed>> */
    private array $fonts = [];

    private int $decoded = 0;

    private float $deadline;

    /** @var list<array{x: float, endX: float, y: float, size: float, text: string}> the page's latest lines, still open */
    private array $open = [];

    /** @var list<list<string>> */
    private array $lines = [];

    private function __construct(private readonly string $data)
    {
        $this->deadline = microtime(true) + self::MAX_SECONDS;
        preg_match_all('/(?<![\d.])(\d{1,7})\s+\d{1,5}\s+obj\b/', $data, $found, PREG_OFFSET_CAPTURE);
        foreach ($found[1] as $k => [$number]) {
            $this->offsets[(int) $number] = $found[0][$k][1] + strlen($found[0][$k][0]);
        }
    }

    /**
     * @return list<list<string>>
     *
     * @throws UnreadableResume
     */
    public static function lines(string $path): array
    {
        $data = (string) file_get_contents($path);
        $start = strpos(substr($data, 0, 1024), '%PDF-');
        if ($start === false) {
            throw new UnreadableResume(__('This is not a PDF file.'));
        }
        if (preg_match('/\/Encrypt\s*(?:\d+\s+\d+\s+R|<<)/', $data)) {
            throw new UnreadableResume(__('The PDF is locked with a password, so its text cannot be read.'));
        }

        return (new self($start > 0 ? substr($data, $start) : $data))->read();
    }

    /** @return list<list<string>> */
    private function read(): array
    {
        foreach ($this->pages() as $page) {
            if (microtime(true) > $this->deadline) {
                break;
            }
            $this->interpret($this->contents($page['contents']), $page['resources'], self::IDENTITY, 0);
            $this->flush();
        }

        return self::unwrap($this->lines);
    }

    // ---- The page tree --------------------------------------------------------------------------------

    /** @return list<array{contents: mixed, resources: array<string, mixed>}> */
    private function pages(): array
    {
        $pages = [];
        $seen = [];
        if (preg_match_all('/\/Root\s+(\d+)\s+\d+\s+R/', $this->data, $roots)) {
            $catalog = $this->object((int) end($roots[1]));
            if (is_array($catalog) && isset($catalog['/Pages'])) {
                $this->collect($catalog['/Pages'], [], $pages, 0, $seen);
            }
        }
        if (! $pages) {
            // No usable page tree: every page object, in file order.
            foreach (array_keys($this->offsets) as $number) {
                $page = $this->object($number);
                if (is_array($page) && ($page['/Type'] ?? null) === '/Page' && count($pages) < self::MAX_PAGES) {
                    $pages[] = ['contents' => $page['/Contents'] ?? null, 'resources' => (array) $this->deref($page['/Resources'] ?? [])];
                }
            }
        }

        return $pages;
    }

    /**
     * @param  array<string, mixed>  $resources  inherited from the parent nodes
     * @param  list<array{contents: mixed, resources: array<string, mixed>}>  $pages
     * @param  array<int, true>  $seen
     */
    private function collect(mixed $node, array $resources, array &$pages, int $depth, array &$seen): void
    {
        if ($depth > 30 || count($pages) >= self::MAX_PAGES) {
            return;
        }
        if (self::isRef($node)) {
            if (isset($seen[$node['ref']])) {
                return;
            }
            $seen[$node['ref']] = true;
        }
        $node = $this->deref($node);
        if (! is_array($node)) {
            return;
        }
        if (isset($node['/Resources'])) {
            $resources = (array) $this->deref($node['/Resources']);
        }
        if (isset($node['/Kids'])) {
            foreach ((array) $this->deref($node['/Kids']) as $kid) {
                $this->collect($kid, $resources, $pages, $depth + 1, $seen);
            }

            return;
        }
        $pages[] = ['contents' => $node['/Contents'] ?? null, 'resources' => $resources];
    }

    private function contents(mixed $contents): string
    {
        $parts = [$contents];
        if (self::isRef($contents)) {
            $value = $this->object($contents['ref']);
            if (($this->parsed[$contents['ref']][1] ?? null) === null && is_array($value) && array_is_list($value)) {
                $parts = $value; // a reference to an array of streams
            }
        } elseif (is_array($contents) && array_is_list($contents)) {
            $parts = $contents;
        }
        $data = '';
        foreach ($parts as $part) {
            if (self::isRef($part)) {
                $data .= ($this->stream($part['ref']) ?? '')."\n";
            }
        }

        return $data;
    }

    // ---- Objects and streams ----------------------------------------------------------------------------

    private function object(int $number): mixed
    {
        if (array_key_exists($number, $this->parsed)) {
            return $this->parsed[$number][0];
        }
        $this->parsed[$number] = [null, null]; // a reference back to itself reads as null
        if (isset($this->offsets[$number])) {
            $at = $this->offsets[$number];
            $value = self::value($this->data, $at);
            $streamAt = null;
            $at += strspn($this->data, " \t\r\n\f\0", $at);
            if (substr($this->data, $at, 6) === 'stream') {
                $at += 6;
                if (($this->data[$at] ?? '') === "\r") {
                    $at++;
                }
                if (($this->data[$at] ?? '') === "\n") {
                    $at++;
                }
                $streamAt = $at;
            }

            return ($this->parsed[$number] = [$value, $streamAt])[0];
        }

        return ($this->parsed[$number] = [$this->packed()[$number] ?? null, null])[0];
    }

    private function deref(mixed $value): mixed
    {
        for ($depth = 0; self::isRef($value) && $depth < 10; $depth++) {
            $value = $this->object($value['ref']);
        }

        return $value;
    }

    private static function isRef(mixed $value): bool
    {
        return is_array($value) && count($value) === 1 && isset($value['ref']);
    }

    /** The decoded data of a stream object. */
    private function stream(int $number): ?string
    {
        $dict = $this->object($number);
        $at = $this->parsed[$number][1] ?? null;
        if ($at === null || ! is_array($dict)) {
            return null;
        }
        $raw = null;
        $length = $this->deref($dict['/Length'] ?? null);
        if (is_int($length) && $length >= 0 && $at + $length <= strlen($this->data)
            && preg_match('/^\s*endstream/', substr($this->data, $at + $length, 24))) {
            $raw = substr($this->data, $at, $length);
        }
        if ($raw === null) {
            $end = strpos($this->data, 'endstream', $at);
            if ($end === false) {
                return null;
            }
            $raw = substr($this->data, $at, $end - $at);
            $raw = str_ends_with($raw, "\r\n") ? substr($raw, 0, -2) : (str_ends_with($raw, "\n") || str_ends_with($raw, "\r") ? substr($raw, 0, -1) : $raw);
        }

        return $this->decode($raw, $dict);
    }

    /** @param  array<string, mixed>  $dict */
    private function decode(string $data, array $dict): ?string
    {
        $filters = $this->deref($dict['/Filter'] ?? ($dict['/F'] ?? null));
        $filters = $filters === null ? [] : (is_array($filters) ? array_map(fn ($f) => $this->deref($f), $filters) : [$filters]);
        $params = $this->deref($dict['/DecodeParms'] ?? ($dict['/DP'] ?? null));
        foreach (array_values($filters) as $k => $filter) {
            $data = match ($filter) {
                '/FlateDecode', '/Fl' => $this->inflate($data),
                '/ASCIIHexDecode', '/AHx' => self::asciiHex($data),
                '/ASCII85Decode', '/A85' => self::ascii85($data),
                default => null, // LZW (very old files) and image data
            };
            if ($data === null) {
                return null;
            }
            $param = is_array($params) && array_is_list($params) ? $this->deref($params[$k] ?? null) : $params;
            if (is_array($param) && (int) $this->deref($param['/Predictor'] ?? 1) >= 10) {
                $data = self::unpredict($data, max(1, (int) $this->deref($param['/Columns'] ?? 1)) * max(1, (int) $this->deref($param['/Colors'] ?? 1)));
            }
        }

        return $data;
    }

    /** Inflates in small steps, so a file that expands to gigabytes stops at the limit instead of filling memory. */
    private function inflate(string $data): ?string
    {
        foreach ([ZLIB_ENCODING_DEFLATE, ZLIB_ENCODING_RAW] as $encoding) {
            $context = @inflate_init($encoding);
            if ($context === false) {
                continue;
            }
            $out = '';
            for ($at = 0, $length = strlen($data); $at < $length; $at += 4096) {
                $part = @inflate_add($context, substr($data, $at, 4096), ZLIB_SYNC_FLUSH);
                if ($part === false) {
                    break;
                }
                $out .= $part;
                if (strlen($out) > self::MAX_STREAM_BYTES || $this->decoded + strlen($out) > self::MAX_TOTAL_BYTES) {
                    break;
                }
            }
            if ($out !== '') {
                $this->decoded += strlen($out);

                return $out;
            }
        }

        return null;
    }

    private static function asciiHex(string $data): string
    {
        $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', strstr($data, '>', true) ?: $data);

        return (string) hex2bin(strlen($hex) % 2 ? $hex.'0' : $hex);
    }

    private static function ascii85(string $data): string
    {
        $data = (string) preg_replace('/\s+/', '', str_starts_with($data, '<~') ? substr($data, 2) : $data);
        $data = strstr($data, '~>', true) ?: $data;
        $out = '';
        $group = [];
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            if ($data[$i] === 'z' && ! $group) {
                $out .= "\0\0\0\0";

                continue;
            }
            $c = ord($data[$i]) - 33;
            if ($c < 0 || $c > 84) {
                continue;
            }
            $group[] = $c;
            if (count($group) === 5) {
                $value = (((($group[0] * 85 + $group[1]) * 85 + $group[2]) * 85 + $group[3]) * 85 + $group[4]);
                $out .= pack('N', $value & 0xFFFFFFFF);
                $group = [];
            }
        }
        if ($group) {
            $missing = 5 - count($group);
            $group = array_pad($group, 5, 84);
            $value = (((($group[0] * 85 + $group[1]) * 85 + $group[2]) * 85 + $group[3]) * 85 + $group[4]);
            $out .= substr(pack('N', $value & 0xFFFFFFFF), 0, 4 - $missing);
        }

        return $out;
    }

    /** PNG row filters (8 bits per sample). */
    private static function unpredict(string $data, int $columns): string
    {
        $out = '';
        $previous = str_repeat("\0", $columns);
        for ($at = 0, $length = strlen($data); $at + $columns < $length + 1 && $at < $length; $at += $columns + 1) {
            $type = ord($data[$at]);
            $row = substr($data, $at + 1, $columns);
            $row = str_pad($row, $columns, "\0");
            $decoded = '';
            for ($i = 0; $i < $columns; $i++) {
                $left = $i > 0 ? ord($decoded[$i - 1]) : 0;
                $up = ord($previous[$i]);
                $upLeft = $i > 0 ? ord($previous[$i - 1]) : 0;
                $value = ord($row[$i]);
                $value = match ($type) {
                    1 => $value + $left,
                    2 => $value + $up,
                    3 => $value + intdiv($left + $up, 2),
                    4 => $value + self::paeth($left, $up, $upLeft),
                    default => $value,
                };
                $decoded .= chr($value & 0xFF);
            }
            $out .= $decoded;
            $previous = $decoded;
        }

        return $out;
    }

    private static function paeth(int $a, int $b, int $c): int
    {
        $p = $a + $b - $c;
        [$pa, $pb, $pc] = [abs($p - $a), abs($p - $b), abs($p - $c)];

        return $pa <= $pb && $pa <= $pc ? $a : ($pb <= $pc ? $b : $c);
    }

    /** @return array<int, mixed> */
    private function packed(): array
    {
        if ($this->packed !== null) {
            return $this->packed;
        }
        $this->packed = [];
        foreach ($this->offsets as $number => $at) {
            if (! str_contains(substr($this->data, $at, 400), '/ObjStm')) {
                continue;
            }
            $dict = $this->object($number);
            if (! is_array($dict) || ($dict['/Type'] ?? null) !== '/ObjStm' || ($data = $this->stream($number)) === null) {
                continue;
            }
            $count = min(100000, (int) $this->deref($dict['/N'] ?? 0));
            $first = (int) $this->deref($dict['/First'] ?? 0);
            $i = 0;
            $pairs = [];
            for ($k = 0; $k < $count; $k++) {
                $objectNumber = self::value($data, $i);
                $offset = self::value($data, $i);
                if (! is_int($objectNumber) || ! is_int($offset)) {
                    break;
                }
                $pairs[] = [$objectNumber, $offset];
            }
            foreach ($pairs as [$objectNumber, $offset]) {
                $j = $first + $offset;
                $this->packed[$objectNumber] = self::value($data, $j);
            }
        }

        return $this->packed;
    }

    // ---- Reading values -------------------------------------------------------------------------------

    /**
     * One value at $i: a dictionary (array keyed by "/Name"), an array (list), a name ("/Name"), a string
     * (['str' => bytes]), a reference (['ref' => number]), a number, true/false/null, or an operator
     * (['op' => name]) in a content stream.
     */
    private static function value(string $s, int &$i, int $depth = 0): mixed
    {
        $n = strlen($s);
        self::skip($s, $i);
        if ($i >= $n) {
            return null;
        }
        $c = $s[$i];
        if ($c === '<' && ($s[$i + 1] ?? '') === '<') {
            $i += 2;
            $dict = [];
            while ($depth < 64) {
                self::skip($s, $i);
                if ($i >= $n) {
                    break;
                }
                if ($s[$i] === '>' && ($s[$i + 1] ?? '') === '>') {
                    $i += 2;
                    break;
                }
                $before = $i;
                $key = self::value($s, $i, $depth + 1);
                if (! is_string($key)) {
                    $i = max($i, $before + 1);

                    continue;
                }
                $dict[$key] = self::value($s, $i, $depth + 1);
            }

            return $dict;
        }
        if ($c === '<') {
            $end = strpos($s, '>', $i);
            $end = $end === false ? $n : $end;
            $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', substr($s, $i + 1, $end - $i - 1));
            $i = $end + 1;

            return ['str' => (string) hex2bin(strlen($hex) % 2 ? $hex.'0' : $hex)];
        }
        if ($c === '[') {
            $i++;
            $list = [];
            while ($depth < 64) {
                self::skip($s, $i);
                if ($i >= $n) {
                    break;
                }
                if ($s[$i] === ']') {
                    $i++;
                    break;
                }
                $before = $i;
                $list[] = self::value($s, $i, $depth + 1);
                if ($i === $before) {
                    $i++;
                }
            }

            return $list;
        }
        if ($c === '(') {
            return ['str' => self::literal($s, $i)];
        }
        if ($c === '/') {
            $i++;
            $length = strcspn($s, " \t\r\n\f\0()<>[]{}/%", $i);
            $name = substr($s, $i, $length);
            $i += $length;

            return '/'.preg_replace_callback('/#([0-9A-Fa-f]{2})/', fn ($m) => chr((int) hexdec($m[1])), $name);
        }
        $length = strcspn($s, " \t\r\n\f\0()<>[]{}/%", $i);
        if ($length === 0) {
            $i++; // a stray ")", ">", "]", "{" or "}"

            return null;
        }
        $token = substr($s, $i, $length);
        $i += $length;
        if (is_numeric($token)) {
            if (ctype_digit($token)) {
                // "12 0 R" is a reference.
                $j = $i;
                self::skip($s, $j);
                $digits = strspn($s, '0123456789', $j);
                if ($digits > 0) {
                    $k = $j + $digits;
                    self::skip($s, $k);
                    if (($s[$k] ?? '') === 'R' && ! ctype_alnum($s[$k + 1] ?? ' ')) {
                        $i = $k + 1;

                        return ['ref' => (int) $token];
                    }
                }

                return (int) $token;
            }

            return (float) $token;
        }

        return match ($token) {
            'true' => true,
            'false' => false,
            'null' => null,
            default => ['op' => $token],
        };
    }

    private static function skip(string $s, int &$i): void
    {
        $n = strlen($s);
        while ($i < $n) {
            $i += strspn($s, " \t\r\n\f\0", $i);
            if ($i < $n && $s[$i] === '%') {
                $i += strcspn($s, "\r\n", $i);

                continue;
            }
            break;
        }
    }

    private static function literal(string $s, int &$i): string
    {
        $n = strlen($s);
        $i++;
        $depth = 1;
        $out = '';
        while ($i < $n) {
            // Copy plain runs at once.
            $plain = strcspn($s, '()\\', $i);
            if ($plain > 0) {
                $out .= substr($s, $i, $plain);
                $i += $plain;
                if ($i >= $n) {
                    break;
                }
            }
            $c = $s[$i++];
            if ($c === '\\') {
                $e = $s[$i++] ?? '';
                if ($e >= '0' && $e <= '7') {
                    $octal = $e;
                    while (strlen($octal) < 3 && ($s[$i] ?? '') >= '0' && ($s[$i] ?? '') <= '7') {
                        $octal .= $s[$i++];
                    }
                    $out .= chr(octdec($octal) & 0xFF);
                } elseif ($e === "\r") {
                    if (($s[$i] ?? '') === "\n") {
                        $i++;
                    }
                } elseif ($e !== "\n") {
                    $out .= match ($e) {
                        'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f",
                        default => $e,
                    };
                }

                continue;
            }
            if ($c === '(') {
                $depth++;
            } elseif (--$depth === 0) {
                break;
            }
            $out .= $c;
        }

        return $out;
    }

    // ---- Fonts --------------------------------------------------------------------------------------------

    /** @return array{bytes: int, map: array<int, string>, widths: array<int, float>, dw: float, scale: float, simple: bool} */
    private function font(mixed $reference): array
    {
        $key = self::isRef($reference) ? 'r'.$reference['ref'] : null;
        if ($key !== null && isset($this->fonts[$key])) {
            return $this->fonts[$key];
        }
        $dict = $this->deref($reference);
        $font = self::NO_FONT;
        if (is_array($dict)) {
            $subtype = $this->deref($dict['/Subtype'] ?? null);
            if ($subtype === '/Type0') {
                $font = ['bytes' => 2, 'map' => [], 'widths' => [], 'dw' => 1000.0, 'scale' => 0.001, 'simple' => false];
                $descendants = $this->deref($dict['/DescendantFonts'] ?? null);
                $descendant = is_array($descendants) ? $this->deref($descendants[0] ?? null) : null;
                if (is_array($descendant)) {
                    $dw = $this->deref($descendant['/DW'] ?? null);
                    $font['dw'] = is_numeric($dw) ? (float) $dw : 1000.0;
                    $font['widths'] = $this->cidWidths($this->deref($descendant['/W'] ?? null));
                }
            } else {
                $font['map'] = $this->simpleEncoding($dict);
                $first = $this->deref($dict['/FirstChar'] ?? 0);
                $first = is_numeric($first) ? (int) $first : 0;
                foreach ((array) $this->deref($dict['/Widths'] ?? []) as $k => $width) {
                    $width = $this->deref($width);
                    if (is_numeric($width) && is_int($k)) {
                        $font['widths'][$first + $k] = (float) $width;
                    }
                }
                $descriptor = $this->deref($dict['/FontDescriptor'] ?? null);
                $missing = is_array($descriptor) ? $this->deref($descriptor['/MissingWidth'] ?? null) : null;
                if (is_numeric($missing) && $missing > 0) {
                    $font['dw'] = (float) $missing;
                }
                if ($subtype === '/Type3') {
                    $matrix = (array) $this->deref($dict['/FontMatrix'] ?? []);
                    $scale = $this->deref($matrix[0] ?? null);
                    $font['scale'] = is_numeric($scale) && $scale > 0 ? (float) $scale : 0.001;
                }
            }
            $toUnicode = $dict['/ToUnicode'] ?? null;
            if (self::isRef($toUnicode) && ($cmap = $this->stream($toUnicode['ref'])) !== null) {
                [$bytes, $map] = self::cmap($cmap);
                $font['map'] = $map + $font['map'];
                if (! $font['simple'] && $bytes > 0) {
                    $font['bytes'] = $bytes;
                }
            }
        }

        return $key !== null ? $this->fonts[$key] = $font : $font;
    }

    /** @return array<int, float> */
    private function cidWidths(mixed $widths): array
    {
        $out = [];
        if (! is_array($widths)) {
            return $out;
        }
        $widths = array_values($widths);
        $count = 0;
        for ($i = 0, $n = count($widths); $i < $n && $count < 70000;) {
            $first = $this->deref($widths[$i]);
            $next = $this->deref($widths[$i + 1] ?? null);
            if (! is_numeric($first)) {
                $i++;

                continue;
            }
            if (is_array($next)) {
                foreach (array_values($next) as $k => $width) {
                    $width = $this->deref($width);
                    if (is_numeric($width)) {
                        $out[(int) $first + $k] = (float) $width;
                        $count++;
                    }
                }
                $i += 2;

                continue;
            }
            $width = $this->deref($widths[$i + 2] ?? null);
            if (is_numeric($next) && is_numeric($width)) {
                for ($code = (int) $first; $code <= (int) $next && $count < 70000; $code++, $count++) {
                    $out[$code] = (float) $width;
                }
            }
            $i += 3;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $dict
     * @return array<int, string>
     */
    private function simpleEncoding(array $dict): array
    {
        $encoding = $this->deref($dict['/Encoding'] ?? null);
        $base = is_string($encoding) ? $encoding : null;
        $differences = [];
        if (is_array($encoding)) {
            $named = $this->deref($encoding['/BaseEncoding'] ?? null);
            $base = is_string($named) ? $named : null;
            $differences = (array) $this->deref($encoding['/Differences'] ?? []);
        }
        $map = self::baseEncoding($base);
        $code = 0;
        foreach ($differences as $entry) {
            $entry = $this->deref($entry);
            if (is_int($entry) || is_float($entry)) {
                $code = (int) $entry;
            } elseif (is_string($entry) && str_starts_with($entry, '/')) {
                $char = self::glyph(substr($entry, 1));
                if ($char === null) {
                    unset($map[$code]);
                } else {
                    $map[$code] = $char;
                }
                $code++;
            }
        }

        return $map;
    }

    /** @return array<int, string> */
    private static function baseEncoding(?string $name): array
    {
        static $tables = [];
        $key = $name === '/WinAnsiEncoding' ? 'win' : 'standard';
        if (! isset($tables[$key])) {
            $table = [];
            for ($code = 32; $code < 256; $code++) {
                if ($key === 'standard' && $code > 126) {
                    break;
                }
                $char = mb_convert_encoding(chr($code), 'UTF-8', 'Windows-1252');
                if ($char !== '' && $char !== '?' || $code === 63) {
                    $table[$code] = $char;
                }
            }
            if ($key === 'standard') {
                $table[0x27] = '’';
                $table[0x60] = '‘';
            }
            $tables[$key] = $table;
        }

        return $tables[$key];
    }

    /** A glyph name's character (the common names; "uniXXXX" and "uXXXX" for the rest). */
    private static function glyph(string $name): ?string
    {
        static $names = [
            'space' => ' ', 'exclam' => '!', 'quotedbl' => '"', 'numbersign' => '#', 'dollar' => '$', 'percent' => '%',
            'ampersand' => '&', 'quotesingle' => "'", 'quoteright' => '’', 'quoteleft' => '‘', 'parenleft' => '(',
            'parenright' => ')', 'asterisk' => '*', 'plus' => '+', 'comma' => ',', 'hyphen' => '-', 'minus' => '-',
            'period' => '.', 'slash' => '/', 'zero' => '0', 'one' => '1', 'two' => '2', 'three' => '3', 'four' => '4',
            'five' => '5', 'six' => '6', 'seven' => '7', 'eight' => '8', 'nine' => '9', 'colon' => ':', 'semicolon' => ';',
            'less' => '<', 'equal' => '=', 'greater' => '>', 'question' => '?', 'at' => '@', 'bracketleft' => '[',
            'backslash' => '\\', 'bracketright' => ']', 'asciicircum' => '^', 'underscore' => '_', 'grave' => '`',
            'braceleft' => '{', 'bar' => '|', 'braceright' => '}', 'asciitilde' => '~', 'bullet' => '•', 'endash' => '–',
            'emdash' => '—', 'quotedblleft' => '“', 'quotedblright' => '”', 'quotesinglbase' => '‚', 'quotedblbase' => '„',
            'ellipsis' => '…', 'fi' => 'fi', 'fl' => 'fl', 'ff' => 'ff', 'ffi' => 'ffi', 'ffl' => 'ffl', 'nbspace' => ' ',
            'nonbreakingspace' => ' ', 'periodcentered' => '·', 'section' => '§', 'degree' => '°', 'copyright' => '©',
            'registered' => '®', 'trademark' => '™', 'rupee' => '₹', 'Euro' => '€', 'sterling' => '£', 'multiply' => '×',
            'divide' => '÷', 'plusminus' => '±', 'dagger' => '†', 'paragraph' => '¶', 'exclamdown' => '¡',
            'questiondown' => '¿', 'guillemotleft' => '«', 'guillemotright' => '»',
        ];
        $base = strstr($name, '.', true) ?: $name;
        if (preg_match('/^[A-Za-z]$/', $base)) {
            return $base;
        }
        if (isset($names[$base])) {
            return $names[$base];
        }
        if (preg_match('/^uni((?:[0-9A-Fa-f]{4})+)$/', $base, $m)) {
            return implode('', array_map(fn ($hex) => mb_chr((int) hexdec($hex), 'UTF-8') ?: '', str_split($m[1], 4)));
        }
        if (preg_match('/^u([0-9A-Fa-f]{4,6})$/', $base, $m)) {
            return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: null;
        }

        return null;
    }

    /**
     * A ToUnicode CMap: the code width in bytes (0 if not said) and code => text.
     *
     * @return array{0: int, 1: array<int, string>}
     */
    private static function cmap(string $cmap): array
    {
        $bytes = 0;
        $map = [];
        if (preg_match_all('/begincodespacerange(.*?)endcodespacerange/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<[0-9A-Fa-f]+>/', $block, $ranges)) {
                    foreach ($ranges[1] as $low) {
                        $bytes = max($bytes, intdiv(strlen($low) + 1, 2));
                    }
                }
            }
        }
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]*)>/', $block, $pairs, PREG_SET_ORDER);
                foreach ($pairs as [, $source, $target]) {
                    $map[(int) hexdec($source)] = self::utf16($target);
                }
            }
        }
        $count = 0;
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocks)) {
            foreach ($blocks[1] as $block) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(<[0-9A-Fa-f]*>|\[[^\]]*\])/', $block, $ranges, PREG_SET_ORDER);
                foreach ($ranges as [, $low, $high, $target]) {
                    [$low, $high] = [(int) hexdec($low), (int) hexdec($high)];
                    if ($high < $low || $high - $low > 65535) {
                        continue;
                    }
                    if ($target[0] === '[') {
                        preg_match_all('/<([0-9A-Fa-f]*)>/', $target, $items);
                        foreach ($items[1] as $k => $hex) {
                            if ($low + $k > $high) {
                                break;
                            }
                            $map[$low + $k] = self::utf16($hex);
                        }

                        continue;
                    }
                    $hex = substr($target, 1, -1);
                    $start = (string) hex2bin(str_pad(strlen($hex) % 4 ? str_repeat('0', 4 - strlen($hex) % 4).$hex : $hex, 4, '0', STR_PAD_LEFT));
                    $last = (ord($start[-2]) << 8) | ord($start[-1]);
                    for ($code = $low; $code <= $high; $code++) {
                        if (++$count > 200000) {
                            break 3;
                        }
                        $map[$code] = self::utf16Bytes(substr($start, 0, -2).pack('n', ($last + $code - $low) & 0xFFFF));
                    }
                }
            }
        }

        return [$bytes, $map];
    }

    private static function utf16(string $hex): string
    {
        if ($hex === '') {
            return '';
        }
        $hex = strlen($hex) % 4 ? str_repeat('0', 4 - strlen($hex) % 4).$hex : $hex;

        return self::utf16Bytes((string) hex2bin($hex));
    }

    private static function utf16Bytes(string $bytes): string
    {
        $text = @mb_convert_encoding($bytes, 'UTF-8', 'UTF-16BE');

        return is_string($text) ? str_replace("\0", '', $text) : '';
    }

    // ---- Content streams -----------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $resources
     * @param  array<int, float>  $ctm
     */
    private function interpret(string $data, array $resources, array $ctm, int $depth): void
    {
        $fonts = (array) $this->deref($resources['/Font'] ?? []);
        $objects = (array) $this->deref($resources['/XObject'] ?? []);
        $saved = [];
        $tm = $tlm = self::IDENTITY;
        $font = self::NO_FONT;
        $size = 0.0;
        [$tc, $tw, $th, $tl, $rise] = [0.0, 0.0, 1.0, 0.0, 0.0];
        $operands = [];
        $count = 0;
        for ($i = 0, $n = strlen($data); $i < $n;) {
            if (++$count % 4000 === 0 && microtime(true) > $this->deadline) {
                return;
            }
            $value = self::value($data, $i);
            if (! is_array($value) || ! isset($value['op'])) {
                $operands[] = $value;
                if (count($operands) > 64) {
                    array_shift($operands);
                }

                continue;
            }
            switch ($value['op']) {
                case 'q':
                    if (count($saved) < 64) {
                        $saved[] = [$ctm, $font, $size, $tc, $tw, $th, $tl, $rise];
                    }
                    break;
                case 'Q':
                    if ($saved) {
                        [$ctm, $font, $size, $tc, $tw, $th, $tl, $rise] = array_pop($saved);
                    }
                    break;
                case 'cm':
                    $ctm = self::multiply(self::numbers($operands, 6), $ctm);
                    break;
                case 'BT':
                    $tm = $tlm = self::IDENTITY;
                    break;
                case 'Tf':
                    $name = $operands[count($operands) - 2] ?? null;
                    $size = self::number(end($operands));
                    $font = is_string($name) && isset($fonts[$name]) ? $this->font($fonts[$name]) : self::NO_FONT;
                    break;
                case 'Tc':
                    $tc = self::number(end($operands));
                    break;
                case 'Tw':
                    $tw = self::number(end($operands));
                    break;
                case 'Tz':
                    $th = self::number(end($operands)) / 100;
                    break;
                case 'TL':
                    $tl = self::number(end($operands));
                    break;
                case 'Ts':
                    $rise = self::number(end($operands));
                    break;
                case 'Td':
                case 'TD':
                    [$tx, $ty] = self::numbers($operands, 2);
                    if ($value['op'] === 'TD') {
                        $tl = -$ty;
                    }
                    $tm = $tlm = self::multiply([1.0, 0.0, 0.0, 1.0, $tx, $ty], $tlm);
                    break;
                case 'Tm':
                    $tm = $tlm = self::numbers($operands, 6);
                    break;
                case 'T*':
                    $tm = $tlm = self::multiply([1.0, 0.0, 0.0, 1.0, 0.0, -$tl], $tlm);
                    break;
                case "'":
                case '"':
                    if ($value['op'] === '"') {
                        [$tw, $tc] = [self::number($operands[count($operands) - 3] ?? 0), self::number($operands[count($operands) - 2] ?? 0)];
                    }
                    $tm = $tlm = self::multiply([1.0, 0.0, 0.0, 1.0, 0.0, -$tl], $tlm);
                    // no break: show the string
                case 'Tj':
                    $string = end($operands);
                    if (is_array($string) && isset($string['str'])) {
                        $this->show([$string], $font, $size, $tc, $tw, $th, $rise, $tm, $ctm);
                    }
                    break;
                case 'TJ':
                    $items = end($operands);
                    if (is_array($items) && ! isset($items['str'])) {
                        $this->show($items, $font, $size, $tc, $tw, $th, $rise, $tm, $ctm);
                    }
                    break;
                case 'Do':
                    $name = end($operands);
                    $reference = is_string($name) ? ($objects[$name] ?? null) : null;
                    if ($depth < 4 && self::isRef($reference)) {
                        $form = $this->object($reference['ref']);
                        if (is_array($form) && $this->deref($form['/Subtype'] ?? null) === '/Form' && ($inner = $this->stream($reference['ref'])) !== null) {
                            $matrix = isset($form['/Matrix']) ? self::numbers((array) $this->deref($form['/Matrix']), 6) : self::IDENTITY;
                            $innerResources = isset($form['/Resources']) ? (array) $this->deref($form['/Resources']) : $resources;
                            $this->interpret($inner, $innerResources, self::multiply($matrix, $ctm), $depth + 1);
                        }
                    }
                    break;
                case 'BI':
                    // An inline image: skip its data.
                    if (preg_match('/\sID\s/', $data, $id, PREG_OFFSET_CAPTURE, $i) && preg_match('/\sEI(?=\s|$)/', $data, $ei, PREG_OFFSET_CAPTURE, $id[0][1] + 3)) {
                        $i = $ei[0][1] + 3;
                    } else {
                        $i = $n;
                    }
                    break;
            }
            $operands = [];
        }
    }

    /**
     * Shows strings (with TJ's spacing numbers between them) and moves the text matrix past them.
     *
     * @param  list<mixed>  $items
     * @param  array{bytes: int, map: array<int, string>, widths: array<int, float>, dw: float, scale: float, simple: bool}  $font
     * @param  array<int, float>  $tm
     * @param  array<int, float>  $ctm
     */
    private function show(array $items, array $font, float $size, float $tc, float $tw, float $th, float $rise, array &$tm, array $ctm): void
    {
        $scale = [$size * $th, 0.0, 0.0, $size, 0.0, $rise];
        $start = self::multiply($scale, self::multiply($tm, $ctm));
        $text = '';
        $advance = 0.0;
        $step = $font['bytes'] === 2 ? 2 : 1;
        foreach ($items as $item) {
            if (is_int($item) || is_float($item)) {
                $advance -= $item / 1000 * $size * $th;
                // Word spaces written as spacing rather than as a space.
                if ($item < -180 && $text !== '' && ! str_ends_with($text, ' ') && ! str_ends_with($text, "\t")) {
                    $text .= $item < -2500 ? "\t" : ' ';
                }

                continue;
            }
            if (! is_array($item) || ! isset($item['str'])) {
                continue;
            }
            $bytes = $item['str'];
            for ($k = 0, $length = strlen($bytes); $k + $step <= $length; $k += $step) {
                $code = $step === 2 ? (ord($bytes[$k]) << 8) | ord($bytes[$k + 1]) : ord($bytes[$k]);
                $text .= $font['map'][$code] ?? ($font['simple'] && $code > 31 && $code < 127 ? chr($code) : '');
                $width = ($font['widths'][$code] ?? $font['dw']) * $font['scale'];
                $advance += ($width * $size + $tc + ($step === 1 && $code === 32 ? $tw : 0)) * $th;
            }
        }
        $tm = self::multiply([1.0, 0.0, 0.0, 1.0, $advance, 0.0], $tm);
        $end = self::multiply($scale, self::multiply($tm, $ctm));
        $height = hypot($start[2], $start[3]);
        $this->add($start[4], $start[5], $end[4], $text, $height > 0 ? $height : abs($size));
    }

    /**
     * Puts a piece of text on its line: the current one, or one just above it on the same baseline (Word writes a
     * table cell by cell, so a cell that wraps puts its next lines between the row's first line and its other
     * cells); otherwise it starts a new line.
     */
    private function add(float $x, float $y, float $endX, string $text, float $size): void
    {
        $size = max($size, 1.0);
        for ($k = count($this->open) - 1; $k >= 0; $k--) {
            $line = $this->open[$k];
            if (abs($y - $line['y']) >= 0.5 * max($size, $line['size']) || $x <= $line['endX'] - 2 * $size) {
                continue;
            }
            if (trim($text) === '') {
                $this->open[$k]['text'] .= $text === '' ? '' : ' ';
            } else {
                $gap = $x - $line['endX'];
                $separator = '';
                // More than about half a letter's width is a new column (table cells: Word leaves 0.9 between them,
                // "label   value"); less is a word space (about a quarter).
                if ($gap > 0.6 * $size) {
                    $separator = "\t";
                } elseif ($gap > 0.18 * $size && ! str_ends_with($line['text'], ' ') && ! str_starts_with($text, ' ')) {
                    $separator = ' ';
                }
                $this->open[$k]['text'] .= $separator.$text;
            }
            $this->open[$k]['endX'] = max($endX, $x);

            return;
        }
        if (trim($text) === '') {
            return;
        }
        $this->open[] = ['x' => $x, 'endX' => max($endX, $x), 'y' => $y, 'size' => $size, 'text' => $text];
        if (count($this->open) > 8) {
            $this->emit(array_shift($this->open));
        }
    }

    /** The page's last lines. */
    private function flush(): void
    {
        foreach ($this->open as $line) {
            $this->emit($line);
        }
        $this->open = [];
    }

    /** @param  array{text: string}  $line */
    private function emit(array $line): void
    {
        $cells = array_values(array_filter(array_map(fn ($c) => ResumeLines::clean($c), explode("\t", $line['text'])), fn ($c) => $c !== ''));
        if ($cells) {
            $this->lines[] = $cells;
        }
    }

    /**
     * A paragraph a PDF wrapped onto several lines is one line again: a long line that does not end a sentence
     * goes on with the next one, unless that one starts something of its own (a heading, a label, a list item).
     *
     * @param  list<list<string>>  $lines
     * @return list<list<string>>
     */
    private static function unwrap(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $last = count($out) - 1;
            $previous = $last >= 0 ? $out[$last] : null;
            if ($previous !== null && count($previous) === 1 && count($line) === 1) {
                $before = $previous[0];
                $next = $line[0];
                $continues = ! preg_match('/[.:;!?]$/u', $before) && ! preg_match('/^[^:]{1,30}:/u', $next)
                    && mb_strtoupper($next) !== $next && mb_strtoupper($before) !== $before
                    && (mb_strlen($before) >= 60 || preg_match('/^\p{Ll}/u', $next));
                if ($continues) {
                    $out[$last][0] = (str_ends_with($before, '-') ? $before : $before.' ').$next;

                    continue;
                }
            }
            $out[] = $line;
        }

        return $out;
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     * @return array<int, float>
     */
    private static function multiply(array $a, array $b): array
    {
        return [
            $a[0] * $b[0] + $a[1] * $b[2],
            $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2],
            $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4],
            $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    }

    /**
     * The last $count operands as numbers.
     *
     * @param  list<mixed>  $operands
     * @return array<int, float>
     */
    private static function numbers(array $operands, int $count): array
    {
        $values = array_map(fn ($v) => self::number($v), array_slice(array_values($operands), -$count));
        if (count($values) < $count) {
            // A broken operator: leave the position as it was (a matrix of zeros would put every later text at 0,0).
            return $count === 6 ? self::IDENTITY : array_pad($values, $count, 0.0);
        }

        return $values;
    }

    private static function number(mixed $value): float
    {
        return is_int($value) || is_float($value) ? (float) $value : 0.0;
    }
}
