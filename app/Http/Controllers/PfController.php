<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Compliance\ComplianceForms;
use App\Support\Activity;
use App\Support\CompanyAccess;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Money › PF: pick the company and the salary month and get its PF sheet from the payslips -
 * the contribution statement (wages, EE, EPS, ER, absent days and the challan accounts) to view,
 * download as Excel or PDF, and the ECR text file to upload on the EPFO portal.
 */
class PfController extends Controller
{
    public function __construct(private ComplianceForms $forms) {}

    public function index(Request $request): View
    {
        $companies = $this->companies();
        $month = $this->forms->month($request);
        $company = $request->filled('company') ? $companies->firstWhere('uuid', (string) $request->query('company')) : null;

        return view('pf.index', [
            'companies' => $companies,
            'company' => $company,
            'month' => $month,
            'sheet' => $company ? $this->forms->providentFund($company, $month) : null,
            'ecr' => $company ? $this->ecr($company, $month) : null,
        ]);
    }

    public function download(Request $request, Company $company, string $format): Response
    {
        abort_unless(CompanyAccess::allows($company->id), 403);
        $month = $this->forms->month($request);
        $name = Str::slug($company->establishment_name).'-pf-'.$month->format('Y-m');

        if ($format === 'ecr') {
            $ecr = $this->ecr($company, $month);
            abort_if($ecr['lines']->isEmpty(), 404);
            Activity::record('exported', description: "{$name}-ecr.txt");

            return response()->streamDownload(fn () => print ($ecr['lines']->implode("\n")."\n"), "{$name}-ecr.txt", ['Content-Type' => 'text/plain']);
        }

        $sheet = $this->forms->providentFund($company, $month);

        return TableExport::download($format, $name, $sheet['export']['headings'], $sheet['export']['rows'],
            'PF Contribution Statement — '.$company->establishment_name.' — '.$month->format('F Y'));
    }

    /**
     * The EPFO ECR file: a line per member whose PF was deducted, the fields joined by #~#:
     * UAN, name, gross, EPF / EPS / EDLI wages, EE, EPS, ER (EPF-EPS difference), NCP days, refund
     * of advances, all in whole rupees. EPS wages are nil for members with no pension share (over 58).
     * Members with no UAN can't go in the file and are listed instead.
     *
     * @return array{lines: Collection<int, string>, missing: Collection<int, mixed>}
     */
    private function ecr(Company $company, CarbonImmutable $month): array
    {
        $rows = collect($this->forms->providentFund($company, $month)['rows'])->filter(fn ($r) => $r['ee'] > 0);
        $uan = fn ($r) => preg_replace('/\D/', '', (string) $r['employee']?->uan_code);
        [$with, $without] = $rows->partition(fn ($r) => strlen($uan($r)) === 12);
        $whole = fn ($v) => (string) (int) round((float) $v);

        return [
            'lines' => $with->map(fn ($r) => implode('#~#', [
                $uan($r),
                strtoupper(trim(preg_replace('/\s+/', ' ', (string) $r['employee']?->full_name))),
                $whole($r['gross']), $whole($r['epf']),
                $r['eps_share'] > 0 ? $whole($r['eps']) : '0',
                $whole($r['edli']), $whole($r['ee']), $whole($r['eps_share']), $whole($r['er']),
                $whole($r['absent']), '0',
            ]))->values(),
            'missing' => $without->map(fn ($r) => $r['employee'])->values(),
        ];
    }

    /** @return Collection<int, Company> */
    private function companies(): Collection
    {
        return Company::query()
            ->when(CompanyAccess::restrictedTo() !== null, fn ($q) => $q->whereIn('id', CompanyAccess::restrictedTo()))
            ->orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name', 'state']);
    }
}
