<?php

namespace App\Jobs;

use App\Mail\ComplianceFormsMail;
use App\Models\Company;
use App\Models\Employee;
use App\Services\Compliance\ComplianceForms;
use App\Services\Compliance\FormPdf;
use App\Support\Activity;
use App\Support\FirmMail;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Print forms › Email: one employee's own wage slip and forms (only theirs, never anyone else's) as PDFs in
 * one email to their address, from the payslips mail account for wage slips, the letters one otherwise.
 */
class SendComplianceForms implements ShouldQueue
{
    use Queueable;

    /** A mail server hiccup gets two more tries, a minute apart. */
    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 300;

    /** @param  list<string>  $forms  form keys (config compliance.acts) */
    public function __construct(public int $companyId, public int $employeeId, public array $forms, public string $month, public int $year, public ?int $userId) {}

    public function handle(ComplianceForms $builder, FormPdf $pdf): void
    {
        $company = Company::withoutGlobalScopes()->find($this->companyId);
        $employee = Employee::withoutGlobalScopes()->find($this->employeeId);
        $email = trim((string) $employee?->email);
        if (! $company || ! $employee || $email === '' || $employee->company_id !== $company->id) {
            return;
        }

        $request = Request::create('/', 'GET', ['month' => $this->month, 'year' => $this->year]);
        $files = [];
        $slips = false;
        foreach ($this->forms as $key) {
            [$act, $definition] = $this->definition($key);
            $mode = ComplianceForms::EMAILABLE[$definition['view'] ?? ''] ?? null;
            $data = $mode ? $builder->forEmployee($definition['view'], $company, $employee, $request) : null;
            if ($data === null) {
                continue; // nothing of theirs on it (no wage slip that month)
            }
            $slips = $slips || $mode === 'slip';
            $files[] = [
                'name' => FormPdf::filename($definition['title'], $employee->full_name),
                'pdf' => $pdf->render(['form' => $key, 'act' => $act, 'title' => $definition['title'], 'view' => $definition['view'], 'noPdf' => false, 'layout' => $definition] + $data,
                    FormPdf::landscape($definition['view'], $definition)),
                'title' => $definition['title'],
            ];
        }
        if (! $files) {
            return;
        }

        $month = CarbonImmutable::createFromFormat('!Y-m', $this->month)->format('F Y');
        $subject = (count($files) === 1 ? $files[0]['title'] : __('Your forms')).' — '.$month.' — '.$company->establishment_name;
        Mail::mailer(FirmMail::mailer($slips ? 'payslips' : 'letters'))->to($email, $employee->full_name)->send(new ComplianceFormsMail($subject, $files));

        Activity::record('emailed', $employee, 'Emailed '.collect($files)->pluck('title')->implode(', ')." ({$month}) to {$email}", companyId: $company->id, userId: $this->userId);
    }

    /** @return array{string, array} */
    private function definition(string $key): array
    {
        foreach (config('compliance.acts') as $act => $definition) {
            if (isset($definition['forms'][$key])) {
                return [$act, $definition['forms'][$key]];
            }
        }

        return ['', []];
    }
}
