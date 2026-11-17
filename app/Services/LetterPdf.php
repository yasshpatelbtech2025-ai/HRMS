<?php

namespace App\Services;

use App\Http\Controllers\LetterController;
use App\Models\Employee;
use App\Support\Letters;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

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

    /** Headless Chrome prints the page to PDF (one at a time: they share a profile folder). */
    private function print(string $html): string
    {
        $chrome = (string) config('services.chrome.path');
        if (! is_file($chrome)) {
            throw new RuntimeException("Chrome was not found at {$chrome} (CHROME_PATH), so the letter could not be made into a PDF.");
        }
        $dir = storage_path('app/letter-pdf');
        File::ensureDirectoryExists($dir.'/profile');
        $name = Str::random(20);
        $page = "{$dir}/{$name}.html";
        $pdf = "{$dir}/{$name}.pdf";
        File::put($page, $html);

        try {
            Cache::lock('letter-pdf', 120)->block(110, function () use ($chrome, $dir, $page, $pdf) {
                $command = escapeshellarg($chrome).' --headless=new --disable-gpu --no-sandbox --no-first-run --disable-extensions --no-pdf-header-footer'
                    .' --run-all-compositor-stages-before-draw --virtual-time-budget=10000'
                    .' --user-data-dir='.escapeshellarg($dir.DIRECTORY_SEPARATOR.'profile')
                    .' --print-to-pdf='.escapeshellarg($pdf)
                    .' '.escapeshellarg('file:///'.str_replace('\\', '/', $page)).' 2>&1';
                exec($command, $output, $code);
                if (! is_file($pdf) || filesize($pdf) === 0) {
                    throw new RuntimeException('Chrome could not print the letter (exit '.$code.'): '.Str::limit(implode(' ', $output), 300));
                }
            });

            return File::get($pdf);
        } finally {
            File::delete([$page, $pdf]);
        }
    }

    /** e.g. transfer-letter-SS1720-dodiya-sanjay-sinh.pdf */
    public static function filename(string $letter, ?Employee $employee): string
    {
        return Str::slug(Letters::LETTERS[$letter]['title'] ?? $letter).($employee ? '-'.Str::slug($employee->employee_code.' '.$employee->full_name) : '').'.pdf';
    }
}
