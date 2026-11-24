<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A page printed to PDF by headless Chrome (CHROME_PATH), exactly as the browser prints it: its @page size and
 * margins, its scripts (a compliance register scaling itself to fit A4) and fonts. One at a time, as the runs share
 * a profile folder. Used for letters (Hindi / Gujarati, which dompdf can't lay out) and compliance forms.
 */
class ChromePdf
{
    public static function available(): bool
    {
        return is_file((string) config('services.chrome.path'));
    }

    public static function fromHtml(string $html, string $what = 'page'): string
    {
        $chrome = (string) config('services.chrome.path');
        if (! is_file($chrome)) {
            throw new RuntimeException("Chrome was not found at {$chrome} (CHROME_PATH), so the {$what} could not be made into a PDF.");
        }
        $dir = storage_path('app/letter-pdf');
        File::ensureDirectoryExists($dir.'/profile');
        $name = Str::random(20);
        $page = "{$dir}/{$name}.html";
        $pdf = "{$dir}/{$name}.pdf";
        File::put($page, $html);

        try {
            Cache::lock('letter-pdf', 120)->block(110, function () use ($chrome, $dir, $page, $pdf, $what) {
                $command = escapeshellarg($chrome).' --headless=new --disable-gpu --no-sandbox --no-first-run --disable-extensions --no-pdf-header-footer'
                    .' --run-all-compositor-stages-before-draw --virtual-time-budget=10000'
                    .' --user-data-dir='.escapeshellarg($dir.DIRECTORY_SEPARATOR.'profile')
                    .' --print-to-pdf='.escapeshellarg($pdf)
                    .' '.escapeshellarg('file:///'.str_replace('\\', '/', $page)).' 2>&1';
                exec($command, $output, $code);
                if (! is_file($pdf) || filesize($pdf) === 0) {
                    throw new RuntimeException("Chrome could not print the {$what} (exit {$code}): ".Str::limit(implode(' ', $output), 300));
                }
            });

            return File::get($pdf);
        } finally {
            File::delete([$page, $pdf]);
        }
    }
}
