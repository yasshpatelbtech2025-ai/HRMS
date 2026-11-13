<?php

namespace App\Services\Payroll;

use App\Models\Payslip;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;

/**
 * A payslip as a PDF file, for download (one or a month's ZIP) and for
 * emailing to the employee.
 */
class PayslipPdf
{
    public function render(Payslip $payslip): string
    {
        $payslip->loadMissing(['employee.position', 'employee.subDepartment', 'employee.department', 'company', 'sheet']);

        $dompdf = new Dompdf((new Options)->set('isRemoteEnabled', false)->set('defaultFont', 'DejaVu Sans'));
        $dompdf->loadHtml(view('payroll.payslip-pdf', ['payslip' => $payslip])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }

    /** e.g. payslip-2026-10-SS1883-nagendra-kumar.pdf */
    public function filename(Payslip $payslip): string
    {
        return 'payslip-'.$payslip->month->format('Y-m').'-'.Str::slug(trim($payslip->employee->employee_code.' '.$payslip->employee->full_name)).'.pdf';
    }
}
