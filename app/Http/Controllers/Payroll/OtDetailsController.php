<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Services\Payroll\OtDetails;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll › OT details: the TOESL sites' monthly sheets (App\Services\Payroll\OtDetails) to download for a month.
 */
class OtDetailsController extends Controller
{
    public function index(Request $request): View
    {
        $month = $this->month($request);

        return view('payroll.ot-details', ['month' => $month, 'reports' => OtDetails::REPORTS, 'sites' => OtDetails::sites()]);
    }

    public function download(Request $request, string $report): StreamedResponse
    {
        abort_unless(isset(OtDetails::REPORTS[$report]), 404);
        $month = $this->month($request);
        $xlsx = (new OtDetails($month))->make($report);
        $file = OtDetails::filename($report, $month);
        Activity::record('exported', null, $file);

        return response()->streamDownload(fn () => print ($xlsx), $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** The month asked for (?month=2026-10), else last month. */
    private function month(Request $request): CarbonImmutable
    {
        $month = (string) $request->query('month');

        return preg_match('/^\d{4}-\d{2}$/', $month) ? CarbonImmutable::parse($month.'-01') : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
    }
}
