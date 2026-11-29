<?php

namespace App\Support\Resumes;

/**
 * Tidying the text read from a resume: each line is a list of cells (table cells, or the parts of a
 * line between its tabs or wide gaps).
 */
final class ResumeLines
{
    /** One cell: ordinary spaces, no bullets, symbols, invisible or control characters. */
    public static function clean(string $text): string
    {
        $text = str_replace(["\u{00A0}", "\u{2007}", "\u{202F}", "\u{3000}"], ' ', $text);
        // Invisible characters, and the private-use symbols fonts use for bullets and icons.
        $text = (string) preg_replace('/[\x{200B}-\x{200F}\x{2060}-\x{2064}\x{FEFF}\x{E000}-\x{F8FF}\x{FFFD}]|[\x00-\x08\x0B-\x1F\x7F]/u', '', $text);
        // Bullets and arrows in front of a line, and a cell that is nothing but one (a bullet of its own, "i.").
        $bullets = '\s\x{2022}\x{2023}\x{2043}\x{2219}\x{25A0}-\x{25FF}\x{2600}-\x{27BF}\x{2190}-\x{21FF}\x{27A4}\x{2794}-\x{27BE}\x{1F300}-\x{1FAFF}*·•\-–—>»';
        $text = (string) preg_replace('/^['.$bullets.']+(?=\S)/u', '', $text);
        if (preg_match('/^(?:['.$bullets.']+|(?:[ivx]{1,4}|\d{1,2}|[a-z])[.)])$/iu', trim($text))) {
            return '';
        }

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * @param  list<list<string>>  $lines
     */
    public static function text(array $lines): string
    {
        return implode("\n", array_map(fn (array $cells) => implode("\t", $cells), $lines));
    }

    /**
     * Lines back from the stored text.
     *
     * @return list<list<string>>
     */
    public static function fromText(string $text): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $cells = array_values(array_filter(array_map(fn ($c) => self::clean($c), explode("\t", $line)), fn ($c) => $c !== ''));
            if ($cells) {
                $lines[] = $cells;
            }
        }

        return $lines;
    }
}
