<?php

namespace App\Support\Resumes;

use DOMDocument;
use DOMElement;
use DOMNode;
use ZipArchive;

/**
 * The text of a Word file (.docx) in reading order, as lines of cells: a paragraph is one line (split at its
 * tabs), a table row one line of its cells. Text boxes are read as paragraphs of their own, and only once
 * (Word keeps a second, older copy of each for old versions of Word).
 */
final class DocxText
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** No Word part is this big; a larger one is not read (a crafted file could expand to gigabytes). */
    private const MAX_PART_BYTES = 20 * 1024 * 1024;

    /**
     * @return list<list<string>>
     *
     * @throws UnreadableResume
     */
    public static function lines(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new UnreadableResume(__('The Word file could not be opened.'));
        }

        try {
            if ($zip->locateName('word/document.xml') === false) {
                throw new UnreadableResume(__('This is not a Word document.'));
            }
            $names = [];
            for ($i = 0; $i < min($zip->numFiles, 2000); $i++) {
                $names[] = (string) $zip->getNameIndex($i);
            }
            $headers = array_values(array_filter($names, fn ($n) => preg_match('~^word/header\d*\.xml$~', $n)));
            $footers = array_values(array_filter($names, fn ($n) => preg_match('~^word/footer\d*\.xml$~', $n)));
            natsort($headers);
            natsort($footers);

            $lines = [];
            foreach ([...$headers, 'word/document.xml', ...$footers] as $part) {
                $stat = $zip->statName($part);
                if ($stat === false || $stat['size'] > self::MAX_PART_BYTES) {
                    continue;
                }
                $xml = $zip->getFromName($part);
                // Word never writes a DOCTYPE; one is only there to play entity tricks.
                if ($xml === false || $xml === '' || stripos($xml, '<!DOCTYPE') !== false) {
                    continue;
                }
                $dom = new DOMDocument;
                if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
                    continue;
                }
                self::walk($dom->documentElement, $lines);
            }

            return self::withoutRepeats($lines);
        } finally {
            $zip->close();
        }
    }

    /** @param  list<list<string>>  $lines */
    private static function walk(DOMNode $node, array &$lines): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName === 'Fallback') {
                continue;
            }
            if ($child->namespaceURI === self::W) {
                if ($child->localName === 'p') {
                    self::paragraph($child, $lines);

                    continue;
                }
                if ($child->localName === 'tbl') {
                    self::table($child, $lines);

                    continue;
                }
                if (in_array($child->localName, ['del', 'moveFrom'], true)) {
                    continue;
                }
            }
            self::walk($child, $lines);
        }
    }

    /** @param  list<list<string>>  $lines */
    private static function paragraph(DOMElement $paragraph, array &$lines): void
    {
        $text = '';
        $boxes = [];
        self::runs($paragraph, $text, $boxes);
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            self::push($lines, $line);
        }
        foreach ($boxes as $box) {
            self::walk($box, $lines);
        }
    }

    /** @param  list<DOMElement>  $boxes  text boxes met in the paragraph, read after it */
    private static function runs(DOMElement $node, string &$text, array &$boxes): void
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->localName === 'Fallback') {
                continue;
            }
            if ($child->localName === 'txbxContent') {
                $boxes[] = $child;

                continue;
            }
            if ($child->namespaceURI !== self::W) {
                self::runs($child, $text, $boxes);

                continue;
            }
            switch ($child->localName) {
                case 't':
                    $text .= $child->textContent;
                    break;
                case 'tab':
                case 'ptab':
                    $text .= "\t";
                    break;
                case 'br':
                case 'cr':
                    $text .= "\n";
                    break;
                case 'noBreakHyphen':
                    $text .= '-';
                    break;
                case 'del':
                case 'delText':
                case 'instrText':
                case 'moveFrom':
                case 'softHyphen':
                case 'pPr':
                case 'rPr':
                    break;
                default:
                    self::runs($child, $text, $boxes);
            }
        }
    }

    /**
     * A row of short cells is one line of cells. A layout table (a whole column of the resume in a cell)
     * is read as its cells' lines instead.
     *
     * @param  list<list<string>>  $lines
     */
    private static function table(DOMElement $table, array &$lines): void
    {
        foreach (self::children($table, 'tr') as $row) {
            $cells = [];
            foreach (self::children($row, 'tc') as $cell) {
                $cellLines = [];
                self::walk($cell, $cellLines);
                $cells[] = $cellLines;
            }
            $flat = array_map(fn (array $cellLines) => trim(preg_replace('/\s+/u', ' ', implode(' ', array_map(fn ($l) => implode(' ', $l), $cellLines)))), $cells);
            $layout = collect($cells)->contains(fn (array $cellLines, int $i) => count($cellLines) > 4 || mb_strlen($flat[$i]) > 250);
            if ($layout) {
                foreach ($cells as $cellLines) {
                    array_push($lines, ...$cellLines);
                }
            } elseif (array_filter($flat, fn ($c) => $c !== '')) {
                $lines[] = array_values(array_filter($flat, fn ($c) => $c !== ''));
            }
        }
    }

    /**
     * Rows and cells, also when Word wrapped them in a content control.
     *
     * @return list<DOMElement>
     */
    private static function children(DOMElement $parent, string $name): array
    {
        $found = [];
        foreach ($parent->childNodes as $child) {
            if (! $child instanceof DOMElement || $child->namespaceURI !== self::W) {
                continue;
            }
            if ($child->localName === $name) {
                $found[] = $child;
            } elseif (in_array($child->localName, ['sdt', 'sdtContent', 'customXml'], true)) {
                array_push($found, ...self::children($child, $name));
            }
        }

        return $found;
    }

    /** @param  list<list<string>>  $lines */
    private static function push(array &$lines, string $text): void
    {
        $cells = array_values(array_filter(array_map(fn ($c) => ResumeLines::clean($c), explode("\t", $text)), fn ($c) => $c !== ''));
        if ($cells) {
            $lines[] = $cells;
        }
    }

    /**
     * Some templates put the same text box on every page (or in the header and the body); keep the first.
     *
     * @param  list<list<string>>  $lines
     * @return list<list<string>>
     */
    private static function withoutRepeats(array $lines): array
    {
        $seen = [];
        $kept = [];
        foreach ($lines as $line) {
            $key = mb_strtolower(implode("\t", $line));
            // Short lines (a heading, "Male") repeat for real; only long ones are dropped.
            if (mb_strlen($key) > 40 && isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $kept[] = $line;
        }

        return $kept;
    }
}
