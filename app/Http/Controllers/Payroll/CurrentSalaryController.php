<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Controllers\Concerns\PicksCompany;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\Payroll\SalaryRevisions;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll › Current Salary: each current employee's salary type, rates and
 * main salary elements for a company.
 */
class CurrentSalaryController extends Controller
{
    use ListsRecords, PicksCompany;

    public function export(Request $request, string $format, SalaryRevisions $revisions): StreamedResponse
    {
        [, $company, $all, $ids] = $this->pickCompany($request);
        abort_unless($ids, 404);
        $types = config('employee.pay_frequencies');

        return TableExport::download($format, 'current-salary',
            [...($all ? ['Company'] : []), 'Card No', 'Employee Name', 'Designation', 'Salary Type', 'Daily Rate', 'Basic', 'HRA', 'Conveyance', 'Bonus %', 'CTC'],
            Employee::current()->whereIn('company_id', $ids)->with(['position', 'salaryElements', 'company'])->orderBy('company_id')->orderBy('employee_code')->get()
                ->map(function (Employee $e) use ($types, $revisions, $all) {
                    $el = $e->salaryElements->keyBy('element');

                    return [
                        ...($all ? [$e->company?->establishment_name] : []), $e->employee_code, $e->full_name, $e->position?->name, $types[$e->pay_frequency] ?? '',
                        $e->daily_rate ?? ($e->hourly_rate ? $e->hourly_rate * ($e->daily_hour ?: 8) : null),
                        $el['basic']->monthly ?? null, $el['hra']->monthly ?? null, $el['conveyance']->monthly ?? null, $el['bonus']->monthly ?? null,
                        $revisions->yearlyGross($el->map(fn ($x) => ['yearly' => $x->yearly])->all()),
                    ];
                }),
            'Current Salary — '.($all ? __('All companies') : $company->establishment_name),
        );
    }

    public function index(Request $request, SalaryRevisions $revisions): View
    {
        $revisions->applyDue();

        [$companies, $company, $all, $ids] = $this->pickCompany($request);

        $employees = $ids
            ? Employee::current()->whereIn('company_id', $ids)->with(['position', 'salaryElements', 'company'])
                ->tap(fn (Builder $q) => $this->search($q, $request, ['employee_code', 'first_name', 'last_name']))
                ->tap(fn (Builder $q) => $this->sort($q, $request, ['code' => 'employee_code', 'name' => 'first_name'], fn (Builder $q) => $q->orderBy('employee_code')))
                ->paginate($perPage = $this->perPage($request, allowAll: true))->withQueryString()
            : null;

        $stats = $ids ? [
            'all' => Employee::current()->whereIn('company_id', $ids)->count(),
            'set' => Employee::current()->whereIn('company_id', $ids)->whereHas('salaryElements')->count(),
        ] : ['all' => 0, 'set' => 0];

        return view('payroll.current', ['stats' => $stats, 'companies' => $companies, 'company' => $company, 'all' => $all, 'employees' => $employees, 'perPage' => $perPage ?? 10, 'revisions' => $revisions]);
    }
}
