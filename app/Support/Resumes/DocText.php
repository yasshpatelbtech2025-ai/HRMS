<?php

namespace App\Support\Resumes;

/**
 * The text of an old Word file (.doc, Word 97–2003), read in PHP: the file is a compound file holding
 * the WordDocument stream, whose piece table (in the table stream) says where each run of text is.
 * Only the main text is read (not footnotes or headers). Table cells come out as cells of a line.
 */
final class DocText
{
    private const SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    private const END_OF_CHAIN = 0xFFFFFFFE;

    private string $data;

    private int $sectorSize;

    /** @var list<int> */
    private array $fat = [];

    /** @var list<int> */
    private array $miniFat = [];

    private string $miniStream = '';

    /** @var array<string, array{start: int, size: int}> stream name => where it is */
    private array $streams = [];

    /**
     * @return list<list<string>>
     *
     * @throws UnreadableResume
     */
    public static function lines(string $path): array
    {
        $reader = new self((string) file_get_contents($path));
        $lines = [];
        foreach (preg_split('/\r|\n|\x0B|\x0C/u', $reader->text()) ?: [] as $line) {
            $cells = array_values(array_filter(array_map(fn ($c) => ResumeLines::clean($c), explode("\t", $line)), fn ($c) => $c !== ''));
            if ($cells) {
                $lines[] = $cells;
            }
        }

        return $lines;
    }

    private function __construct(string $data)
    {
        if (! str_starts_with($data, self::SIGNATURE) || strlen($data) < 1024) {
            throw new UnreadableResume(__('This is not a Word (.doc) file.'));
        }
        $this->data = $data;
        $shift = self::u16($data, 0x1E);
        if ($shift !== 9 && $shift !== 12) {
            throw new UnreadableResume(__('The Word file is damaged.'));
        }
        $this->sectorSize = 1 << $shift;

        // The FAT: its sectors are listed in the header (109) and in chained DIFAT sectors.
        $fatSectors = [];
        for ($k = 0; $k < 109; $k++) {
            $sector = self::u32($data, 0x4C + 4 * $k);
            if ($sector < 0xFFFFFFFA) {
                $fatSectors[] = $sector;
            }
        }
        $difat = self::u32($data, 0x44);
        for ($guard = 0; $difat < 0xFFFFFFFA && $guard < 1000; $guard++) {
            $block = $this->sector($difat);
            $perSector = intdiv($this->sectorSize, 4) - 1;
            for ($k = 0; $k < $perSector; $k++) {
                $sector = self::u32($block, 4 * $k);
                if ($sector < 0xFFFFFFFA) {
                    $fatSectors[] = $sector;
                }
            }
            $difat = self::u32($block, 4 * $perSector);
        }
        foreach (array_slice($fatSectors, 0, 50000) as $sector) {
            array_push($this->fat, ...array_values(unpack('V*', $this->sector($sector)) ?: []));
        }

        // The directory: stream names and where they start.
        $directory = $this->chain(self::u32($data, 0x30), PHP_INT_MAX);
        $root = null;
        for ($at = 0; $at + 128 <= strlen($directory); $at += 128) {
            $nameLength = self::u16($directory, $at + 0x40);
            $type = ord($directory[$at + 0x42]);
            if ($nameLength < 2 || $nameLength > 64 || ! in_array($type, [1, 2, 5], true)) {
                continue;
            }
            $name = (string) mb_convert_encoding(substr($directory, $at, $nameLength - 2), 'UTF-8', 'UTF-16LE');
            $entry = ['start' => self::u32($directory, $at + 0x74), 'size' => self::u32($directory, $at + 0x78)];
            if ($type === 5) {
                $root = $entry;
            } elseif ($type === 2) {
                $this->streams[$name] ??= $entry;
            }
        }
        if ($root !== null) {
            $this->miniStream = $this->chain($root['start'], $root['size']);
            $miniFat = $this->chain(self::u32($data, 0x3C), PHP_INT_MAX);
            $this->miniFat = array_values(unpack('V*', $miniFat) ?: []);
        }
    }

    private function text(): string
    {
        $word = $this->stream('WordDocument');
        if ($word === null || strlen($word) < 0x200 || self::u16($word, 0) !== 0xA5EC) {
            throw new UnreadableResume(__('The Word file is damaged.'));
        }
        $flags = self::u16($word, 0x0A);
        if ($flags & 0x0100) {
            throw new UnreadableResume(__('The Word file is locked with a password, so its text cannot be read.'));
        }
        $table = $this->stream(($flags & 0x0200) ? '1Table' : '0Table');
        if ($table === null) {
            throw new UnreadableResume(__('The Word file is damaged.'));
        }

        // Where the FIB's lists start: FibBase (32 bytes), then the 16-bit, 32-bit and offset/length parts.
        $csw = self::u16($word, 32);
        $longs = 34 + 2 * $csw;
        $cslw = self::u16($word, $longs);
        // The stories' lengths, in the order they follow each other: main text, footnotes, headers, (unused),
        // comments, endnotes, text boxes, text boxes of the headers.
        $counts = [];
        for ($k = 3; $k <= 10; $k++) {
            $counts[$k] = min(self::u32($word, $longs + 2 + 4 * $k), 4 * 1024 * 1024);
        }
        $mainLength = array_sum($counts);
        $pairs = $longs + 2 + 4 * $cslw + 2;
        $clxAt = self::u32($word, $pairs + 8 * 33);
        $clxLength = self::u32($word, $pairs + 8 * 33 + 4);
        if ($clxAt + $clxLength > strlen($table) || $clxLength < 5) {
            throw new UnreadableResume(__('The Word file is damaged.'));
        }

        // The piece table (skipping any property blocks before it).
        $clx = substr($table, $clxAt, $clxLength);
        $at = 0;
        while ($at < strlen($clx) && ord($clx[$at]) === 0x01) {
            $at += 3 + self::u16($clx, $at + 1);
        }
        if (($clx[$at] ?? '') !== "\x02") {
            throw new UnreadableResume(__('The Word file is damaged.'));
        }
        $length = self::u32($clx, $at + 1);
        $plc = substr($clx, $at + 5, $length);
        $pieces = intdiv(strlen($plc) - 4, 12);
        $text = '';
        $read = 0;
        for ($k = 0; $k < $pieces && $read < $mainLength && $k < 100000; $k++) {
            $from = self::u32($plc, 4 * $k);
            $to = self::u32($plc, 4 * ($k + 1));
            $count = min($to - $from, $mainLength - $read);
            if ($count <= 0) {
                continue;
            }
            $fc = self::u32($plc, 4 * ($pieces + 1) + 8 * $k + 2);
            if ($fc & 0x40000000) {
                $piece = substr($word, intdiv($fc & 0x3FFFFFFF, 2), $count);
                $text .= (string) mb_convert_encoding($piece, 'UTF-8', 'Windows-1252');
            } else {
                $piece = substr($word, $fc, 2 * $count);
                $text .= (string) mb_convert_encoding($piece, 'UTF-8', 'UTF-16LE');
            }
            $read += $count;
            if (strlen($text) > 4 * 1024 * 1024) {
                break;
            }
        }

        // The headers first (as in a .docx), the main text, then the text boxes (a name and phone number are
        // often in one). Footnotes, comments and endnotes are left out.
        $story = fn (int $from, int $length) => $length > 0 ? self::plain(mb_substr($text, $from, $length))."\r" : '';
        $headers = $counts[3] + $counts[4];
        $boxes = $headers + $counts[5] + $counts[6] + $counts[7] + $counts[8];

        return $story($headers, $counts[5]).$story(0, $counts[3]).$story($boxes, $counts[9]).$story($boxes + $counts[9], $counts[10]);
    }

    /**
     * Word's special characters: fields keep their result; a table row (cells ending in a cell mark, the row in
     * one more) becomes one line of cells, paragraphs inside a cell running on.
     */
    private static function plain(string $text): string
    {
        for ($k = 0; $k < 5 && str_contains($text, "\x13"); $k++) {
            $text = (string) preg_replace(['/\x13[^\x13\x14\x15]*\x14([^\x13\x15]*)\x15/u', '/\x13[^\x13\x14\x15]*\x15/u'], ['$1', ''], $text);
        }
        $out = '';
        foreach (preg_split('/(?<=\x07\x07)(?!\x07)/u', $text) ?: [] as $chunk) {
            $first = strpos($chunk, "\x07");
            if ($first === false) {
                $out .= $chunk;

                continue;
            }
            // The row starts after the last paragraph mark before its first cell mark; before that is ordinary text.
            $start = strrpos(substr($chunk, 0, $first), "\r");
            $start = $start === false ? 0 : $start + 1;
            $row = str_replace(["\r", "\x07"], [' ', "\t"], rtrim(substr($chunk, $start), "\x07"));
            $out .= substr($chunk, 0, $start).$row."\r";
        }

        return str_replace(["\x1E", "\x1F", "\x01", "\x08", "\x13", "\x14", "\x15", "\x02", "\x05"], ['-', '', '', '', '', '', '', '', ''], $out);
    }

    private function stream(string $name): ?string
    {
        $entry = $this->streams[$name] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($entry['size'] < 4096 && $this->miniStream !== '') {
            $out = '';
            $sector = $entry['start'];
            for ($guard = 0; $sector < 0xFFFFFFFA && strlen($out) < $entry['size'] && $guard < 100000; $guard++) {
                $out .= substr($this->miniStream, $sector * 64, 64);
                $sector = $this->miniFat[$sector] ?? self::END_OF_CHAIN;
            }

            return substr($out, 0, $entry['size']);
        }

        return $this->chain($entry['start'], $entry['size']);
    }

    /** The sectors of a chain, from the FAT, up to $size bytes. */
    private function chain(int $start, int $size): string
    {
        $out = '';
        $seen = [];
        for ($sector = $start; $sector < 0xFFFFFFFA && strlen($out) < $size && ! isset($seen[$sector]); $sector = $this->fat[$sector] ?? self::END_OF_CHAIN) {
            $seen[$sector] = true;
            $out .= $this->sector($sector);
            if (strlen($out) > 64 * 1024 * 1024) {
                break;
            }
        }

        return $size === PHP_INT_MAX ? $out : substr($out, 0, $size);
    }

    private function sector(int $sector): string
    {
        return (string) substr($this->data, ($sector + 1) * $this->sectorSize, $this->sectorSize);
    }

    private static function u16(string $data, int $at): int
    {
        return $at + 2 <= strlen($data) ? (unpack('v', $data, $at)[1] ?? 0) : 0;
    }

    private static function u32(string $data, int $at): int
    {
        return $at + 4 <= strlen($data) ? (unpack('V', $data, $at)[1] ?? 0) : 0;
    }
}
