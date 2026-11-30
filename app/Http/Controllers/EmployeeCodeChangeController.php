<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeCodeChange;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Employees › Employee code changes. An admin asks for an employee's code to change (on the
 * employee's page); the director approves it and only then is the new code used everywhere.
 * The director's own changes apply at once. A code another employee has (at any client) is refused.
 */
class EmployeeCodeChangeController extends Controller
{
    public function index(): View
    {
        $changes = EmployeeCodeChange::with(['employee.company' => fn ($q) => $q->withoutGlobalScopes(), 'requester', 'decider'])
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest()->limit(200)->get();

        return view('employees.code-changes', ['changes' => $changes]);
    }

    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate([
            'new_code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\/\-]+$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], ['new_code.regex' => __('The employee code can only have letters, digits, "/" and "-".')]);
        $code = trim($data['new_code']);
        if (mb_strtolower($code) === mb_strtolower(trim($employee->employee_code))) {
            throw ValidationException::withMessages(['new_code' => __('That is already :name\'s code.', ['name' => $employee->full_name])]);
        }
        if (EmployeeCodeChange::where('employee_id', $employee->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['new_code' => __('A code change for :name is already waiting for the director\'s approval.', ['name' => $employee->full_name])]);
        }
        $this->assertFree($employee, $code);

        $change = EmployeeCodeChange::create([
            'employee_id' => $employee->id, 'old_code' => $employee->employee_code, 'new_code' => $code,
            'reason' => $data['reason'] ?? null, 'requested_by' => $request->user()->id,
        ]);
        if ($request->user()->isDirector()) {
            $this->apply($change, $request);

            return back()->with('status', __('Employee code changed from :old to :new.', ['old' => $change->old_code, 'new' => $code]));
        }

        \App\Support\Intimate::approvers(
            __('Employee code change for approval: :name', ['name' => $employee->full_name]),
            [
                __(':user asked to change the employee code of :name (:company) from :old to :new.', ['user' => $request->user()->name, 'name' => $employee->full_name, 'company' => $employee->company?->establishment_name, 'old' => $change->old_code, 'new' => $code]),
                $change->reason ? __('Reason: :reason', ['reason' => $change->reason]) : null,
                __('It is waiting for the director\'s approval.'),
            ],
            route('employees.code-changes'), __('Review code changes'),
        );

        return back()->with('status', __('Code change :old → :new sent to the director for approval.', ['old' => $change->old_code, 'new' => $code]));
    }

    public function approve(Request $request, EmployeeCodeChange $change): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director can approve an employee code change.'));
        abort_unless($change->status === 'pending', 422, __('This code change was already decided.'));
        $employee = $change->employee;
        if ($employee->employee_code !== $change->old_code) {
            throw ValidationException::withMessages(['change' => __(':name\'s code is now :code, not :old; reject this request and ask again.', ['name' => $employee->full_name, 'code' => $employee->employee_code, 'old' => $change->old_code])]);
        }
        $this->assertFree($employee, $change->new_code, 'change');
        $this->apply($change, $request);

        return back()->with('status', __('Approved: :name is now :new.', ['name' => $employee->full_name, 'new' => $change->new_code]));
    }

    public function reject(Request $request, EmployeeCodeChange $change): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director can reject an employee code change.'));
        abort_unless($change->status === 'pending', 422, __('This code change was already decided.'));
        $change->update(['status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        Activity::record('rejected', $change->employee, "Employee code change {$change->old_code} → {$change->new_code} rejected");

        return back()->with('status', __('Rejected: :name keeps :old.', ['name' => $change->employee->full_name, 'old' => $change->old_code]));
    }

    private function apply(EmployeeCodeChange $change, Request $request): void
    {
        DB::transaction(function () use ($change, $request) {
            $employee = $change->employee;
            $employee->employee_code = $change->new_code;
            $employee->save();
            $change->update(['status' => 'approved', 'decided_by' => $request->user()->id, 'decided_at' => now()]);
        });
        Activity::record('updated', $change->employee, "Employee code changed {$change->old_code} → {$change->new_code}");
    }

    /** No other employee at any client (nor a deleted one at the same company), and no other request, has the code. */
    private function assertFree(Employee $employee, string $code, string $field = 'new_code'): void
    {
        $key = mb_strtolower(trim($code));
        $other = Employee::withoutGlobalScopes()->with(['company' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('id', '!=', $employee->id)
            ->whereRaw('lower(trim(employee_code)) = ?', [$key])
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('company_id', $employee->company_id))
            ->first();
        if ($other) {
            throw ValidationException::withMessages([$field => __('EMP code :code is already used for :name at :company.', ['code' => $other->employee_code, 'name' => $other->full_name, 'company' => $other->company?->establishment_name])]);
        }
        $asked = EmployeeCodeChange::with('employee')->where('status', 'pending')->where('employee_id', '!=', $employee->id)->whereRaw('lower(new_code) = ?', [$key])->first();
        if ($asked) {
            throw ValidationException::withMessages([$field => __(':code is already asked for :name, waiting for approval.', ['code' => $asked->new_code, 'name' => $asked->employee?->full_name])]);
        }
    }
}
