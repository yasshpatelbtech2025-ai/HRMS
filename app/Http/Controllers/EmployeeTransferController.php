<?php

namespace App\Http\Controllers;

use App\Actions\TransferEmployee;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Shift;
use App\Models\SubDepartment;
use App\Rules\AccessibleCompany;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Employee › Transfer: move an employee to another company from a date (TransferEmployee).
 */
class EmployeeTransferController extends Controller
{
    public function create(Employee $employee): View
    {
        abort_if((bool) $employee->transferred_to_id, 404);

        return view('employees.transfer', [
            'employee' => $employee->load('company'),
            'companies' => Company::whereKeyNot($employee->company_id)->orderBy('establishment_name')->get(['id', 'establishment_name', 'parent_id']),
            'departments' => Department::orderBy('name')->get(['id', 'company_id', 'name']),
            'subDepartments' => SubDepartment::where('is_active', true)->orderBy('name')->get(['id', 'department_id', 'name']),
            'positions' => Position::where('is_active', true)->orderBy('name')->get(['id', 'company_id', 'name']),
            'shifts' => Shift::orderBy('type')->orderBy('slot')->get(['id', 'company_id', 'name']),
        ]);
    }

    public function store(Request $request, Employee $employee, TransferEmployee $transfer): RedirectResponse
    {
        $companyId = $request->integer('company_id');
        $inCompany = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $companyId);
        $data = $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'transfer_date' => ['required', 'date'],
            'department_id' => ['nullable', 'integer', $inCompany('departments')],
            'sub_department_id' => ['nullable', 'integer', Rule::exists('sub_departments', 'id')->where('department_id', $request->integer('department_id'))],
            'position_id' => ['nullable', 'integer', $inCompany('positions')],
            'shift_id' => ['nullable', 'integer', $inCompany('shifts')],
        ], [], ['company_id' => 'new company', 'transfer_date' => 'transfer date']);

        $new = $transfer($employee, Company::findOrFail($data['company_id']), CarbonImmutable::parse($data['transfer_date']), $data);

        return redirect()->route('employees.show', $new)->with('status', __(':name transferred to :company from :date (employee ID :code). Their record at :old ends on :end. A transfer letter can be made in Employee › Letters.', [
            'name' => $new->full_name, 'company' => $new->company->establishment_name, 'date' => $new->date_of_joining->format('d M Y'),
            'code' => $new->employee_code, 'old' => $employee->company->establishment_name, 'end' => $employee->fresh()->separation_date->format('d M Y'),
        ]));
    }
}
