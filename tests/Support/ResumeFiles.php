<?php

namespace Tests\Support;

use Dompdf\Dompdf;
use ZipArchive;

/**
 * Resume files for the tests, with made-up people only: a Word file built from blocks (a string is a
 * paragraph, "\t" a tab and "\n" a line break; a list of rows a table; ['box' => [...]] a text box,
 * written twice as Word does), and a PDF made from HTML.
 */
final class ResumeFiles
{
    /** A made-up resume laid out the way many are: heading lines, a "label : value" block, an education table. */
    public static function sample(): array
    {
        return [
            ['box' => ['CURRICULUM VITAE']],
            'RAMESH BHIKHABHAI PATEL',
            "Mobile: +91 98765 01234\tE-mail: ramesh.patel@example.com",
            'CAREER OBJECTIVE',
            'To work as a skilled fitter in a growing chemical plant.',
            'WORK EXPERIENCE',
            "Jun 2014 - Mar 2019\tTata Chemicals Ltd, Mithapur",
            'Worked as a Fitter in the soda ash plant.',
            "Apr 2019 - Till Date\tDeepak Nitrite Ltd, Dahej",
            'Senior Fitter',
            'Pump and valve maintenance.',
            'EDUCATIONAL QUALIFICATION',
            [['Exam', 'Board / University', 'Year of Passing', 'Percentage'], ['S.S.C.', 'GSEB', '2011', '61%'], ['I.T.I. (Fitter)', 'NCVT', '2013', '72%']],
            'KEY SKILLS',
            'Pump maintenance, Pipe fitting, Gas welding',
            'PERSONAL DETAILS',
            "Father's Name\t:\tBhikhabhai Patel",
            "Date of Birth\t:\t12/05/1995",
            "Gender\t:\tMale",
            "Marital Status\t:\tMarried",
            "Languages Known\t:\tGujarati, Hindi, English",
            "Address\t:\tAt & Po. Dahej, Ta. Vagra,\nDist. Bharuch, Gujarat - 392130",
            "Aadhaar No\t:\t1234 5678 9012",
            'DECLARATION',
            'I hereby declare that the above details are true.',
        ];
    }

    /** The sample as a web page (for the PDF). */
    public static function sampleHtml(): string
    {
        $rows = fn (array $table) => implode('', array_map(fn ($row) => '<tr>'.implode('', array_map(fn ($c) => '<td style="padding:2px 18px 2px 0">'.e($c).'</td>', $row)).'</tr>', $table));
        $html = '';
        foreach (self::sample() as $block) {
            if (is_string($block)) {
                $cells = explode("\t", str_replace("\n", ' ', $block));
                $html .= count($cells) > 1
                    ? '<table><tr>'.implode('', array_map(fn ($c) => '<td style="padding:0 30px 0 0">'.e($c).'</td>', $cells)).'</tr></table>'
                    : '<p style="margin:4px 0">'.e($block).'</p>';
            } elseif (isset($block['box'])) {
                $html .= '<p style="margin:4px 0">'.e(implode(' ', $block['box'])).'</p>';
            } else {
                $html .= '<table>'.$rows($block).'</table>';
            }
        }

        return '<html><body style="font-family: DejaVu Sans, sans-serif; font-size: 11pt">'.$html.'</body></html>';
    }

    /** @param  list<mixed>  $blocks */
    public static function docx(array $blocks, string $path): string
    {
        $body = implode('', array_map(fn ($block) => self::block($block), $blocks));
        $document = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"'
            .' xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape" xmlns:v="urn:schemas-microsoft-com:vml"'
            .' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" mc:Ignorable="wps">'
            .'<w:body>'.$body.'<w:sectPr/></w:body></w:document>';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', $document);
        $zip->close();

        return $path;
    }

    public static function pdf(string $html, string $path): string
    {
        $pdf = new Dompdf;
        $pdf->loadHtml($html);
        $pdf->render();
        file_put_contents($path, $pdf->output());

        return $path;
    }

    private static function block(mixed $block): string
    {
        if (is_string($block)) {
            return self::paragraph($block);
        }
        if (isset($block['box'])) {
            $inner = implode('', array_map(fn ($b) => self::block($b), $block['box']));

            return '<w:p><w:r><mc:AlternateContent><mc:Choice Requires="wps"><w:drawing><wp:anchor><a:graphic><a:graphicData><wps:wsp><wps:txbx>'
                .'<w:txbxContent>'.$inner.'</w:txbxContent></wps:txbx></wps:wsp></a:graphicData></a:graphic></wp:anchor></w:drawing></mc:Choice>'
                .'<mc:Fallback><w:pict><v:shape><v:textbox><w:txbxContent>'.$inner.'</w:txbxContent></v:textbox></v:shape></w:pict></mc:Fallback>'
                .'</mc:AlternateContent></w:r></w:p>';
        }

        $grid = '<w:tblPr><w:tblBorders>'.implode('', array_map(fn ($side) => "<w:{$side} w:val=\"single\" w:sz=\"4\" w:space=\"0\" w:color=\"auto\"/>", ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']))
            .'</w:tblBorders><w:tblCellMar><w:left w:w="108" w:type="dxa"/><w:right w:w="108" w:type="dxa"/></w:tblCellMar></w:tblPr>';

        return '<w:tbl>'.$grid.implode('', array_map(fn (array $row) => '<w:tr>'.implode('', array_map(fn ($cell) => '<w:tc>'.self::paragraph((string) $cell).'</w:tc>', $row)).'</w:tr>', $block)).'</w:tbl>';
    }

    private static function paragraph(string $text): string
    {
        $runs = [];
        foreach (explode("\n", $text) as $k => $line) {
            $parts = [];
            foreach (explode("\t", $line) as $j => $piece) {
                if ($j > 0) {
                    $parts[] = '<w:tab/>';
                }
                if ($piece !== '') {
                    $parts[] = '<w:t xml:space="preserve">'.htmlspecialchars($piece, ENT_XML1).'</w:t>';
                }
            }
            $runs[] = ($k > 0 ? '<w:br/>' : '').implode('', $parts);
        }

        return '<w:p><w:r>'.implode('', $runs).'</w:r></w:p>';
    }
}
