<?php

namespace App\Services;

use App\Http\Controllers\LetterController;
use App\Models\Employee;
use App\Support\Letters;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * A letter from Employee › Letters as a PDF, for emailing. Made by headless Chrome from the
 * same page that prints (dompdf cannot lay out Hindi or Gujarati), with the letterhead and
 * images inline so Chrome reads nothing but the page itself.
 */
class LetterPdf
{
    /**
     * @param  array{letter: string, language: string, values: array, employee_id: ?int, blank: bool, letterhead: bool, stamp: bool, edits?: list<string>}  $letter
     */
    public function render(array $letter): string
    {
        return $this->print($this->html($letter));
    }

    /** The page Chrome prints: the letter without the toolbar, with what was changed on the page. */
    public function html(array $letter): string
    {
        $employee = $letter['employee_id'] ? Employee::withoutGlobalScopes()->find($letter['employee_id']) : null;
        $data = LetterController::viewData([
            'letter' => $letter['letter'], 'language' => $letter['language'], 'values' => $letter['values'], 'employee' => $employee,
            'blank' => (bool) $letter['blank'], 'letterhead' => (bool) $letter['letterhead'], 'stamp' => (bool) $letter['stamp'],
        ]);
        $letterhead = public_path('images/srympex-letterhead.png');
        $html = view('employees.letters.print', [
            'pdf' => true,
            'letterheadSrc' => is_file($letterhead) ? 'data:image/png;base64,'.base64_encode(File::get($letterhead)) : null,
        ] + $data)->render();

        return self::withEdits($html, $letter['edits'] ?? []);
    }

    /**
     * Put the text typed on the page back into the letter: the n-th highlighted value (.fill) gets
     * the n-th text, as plain text. When the count differs (the letter changed), nothing is replaced.
     *
     * @param  list<string>  $edits
     */
    public static function withEdits(string $html, array $edits): string
    {
        $pattern = '#(<(span|p)\b[^>]*\bclass="fill\b[^"]*"[^>]*>)(.*?)(</\2>)#s';
        if ($edits === [] || preg_match_all($pattern, $html) !== count($edits)) {
            return $html;
        }
        $i = 0;

        return preg_replace_callback($pattern, function (array $m) use ($edits, &$i) {
            $text = str_replace("\r", '', (string) $edits[$i++]);
            $content = $m[2] === 'p' ? nl2br(e(trim($text)), false) : e(preg_replace('/\s+/u', ' ', trim($text)));

            return $m[1].$content.$m[4];
        }, $html);
    }

    /** Headless Chrome prints the page to PDF (App\Support\ChromePdf). */
    private function print(string $html): string
    {
        return \App\Support\ChromePdf::fromHtml($html, 'letter');
    }

    /** e.g. transfer-letter-SS1720-dodiya-sanjay-sinh.pdf */
    public static function filename(string $letter, ?Employee $employee): string
    {
        return Str::slug(Letters::LETTERS[$letter]['title'] ?? $letter).($employee ? '-'.Str::slug($employee->employee_code.' '.$employee->full_name) : '').'.pdf';
    }
}
