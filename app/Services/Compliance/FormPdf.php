<?php

namespace App\Services\Compliance;

use App\Support\ChromePdf;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * A Compliance › Forms form as a PDF, as its Print button prints it (A4, scaled to fit):
 * by Chrome, or Dompdf when Chrome is not there.
 */
class FormPdf
{
    /** Older forms laid out in landscape, by view; the state sets say so in their definition. */
    private const LANDSCAPE = ['form-29', 'form-32', 'id-card-register', 'bonus-form-a', 'bonus-form-c'];

    /** @param  array<string, mixed>  $definition  the form's entry in config compliance.acts */
    public static function landscape(string $view, array $definition): bool
    {
        return in_array($view, self::LANDSCAPE, true) || ($definition['landscape'] ?? false);
    }

    /** @param  array<string, mixed>  $data  the form's data (ComplianceForms::build plus form, title, view, layout) */
    public function render(array $data, bool $landscape): string
    {
        $html = view('compliance.forms.document', $data + ['printing' => true, 'pdf' => true, 'autoPrint' => false, 'landscape' => $landscape])->render();
        if (ChromePdf::available() && ! app()->runningUnitTests()) {
            try {
                return ChromePdf::fromHtml($html, 'form');
            } catch (\RuntimeException $e) {
                report($e);
            }
        }
        $dompdf = new Dompdf((new Options)->set('isRemoteEnabled', false)->set('defaultFont', 'DejaVu Sans'));
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    public static function filename(string $title, string $who): string
    {
        return Str::slug($title).'-'.Str::slug($who).'.pdf';
    }
}
