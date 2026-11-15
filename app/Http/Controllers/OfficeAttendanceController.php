<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Firm;
use App\Models\User;
use App\Support\Activity;
use App\Support\OfficeComputer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Company › Firm › Office attendance (admins): the office computers staff may sign in from,
 * which HRMS user each office staff member is, and the month's in and out times
 * (first sign-in and sign-out on the office computer).
 */
class OfficeAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : CarbonImmutable::today()->startOfMonth();
        $company = self::officeCompany();
        $staff = $company ? Employee::where('company_id', $company->id)->current()->orderBy('employee_code')->get() : collect();
        $users = User::whereIn('employee_id', $staff->pluck('id'))->get()->keyBy('employee_id');

        $punches = $company ? Attendance::where('company_id', $company->id)->whereBetween('work_date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->orderBy('punched_at')->get(['employee_id', 'work_date', 'type', 'punched_at', 'source'])
            ->groupBy(fn ($p) => $p->employee_id.'|'.$p->work_date->toDateString()) : collect();

        return view('companies.office-attendance', [
            'month' => $month,
            'company' => $company,
            'companies' => Company::orderBy('establishment_name')->get(['id', 'establishment_name']),
            'staff' => $staff,
            'linked' => $users,
            'users' => User::where('role', '!=', 'site')->orderBy('name')->get(['id', 'name', 'email', 'role', 'employee_id']),
            'computers' => DB::table('office_computers')->leftJoin('users', 'users.id', '=', 'office_computers.registered_by')
                ->orderBy('office_computers.name')->get(['office_computers.*', 'users.name as registered_by_name']),
            'thisComputer' => OfficeComputer::current($request),
            'punches' => $punches,
        ]);
    }

    /** Which company's employees are the office staff. */
    public function company(Request $request): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer', Rule::exists('companies', 'id')->whereNull('deleted_at')]]);
        Firm::firstOrFail()->forceFill(['office_company_id' => $data['company_id']])->save();

        return back()->with('status', __('Office staff company saved.'));
    }

    /** Makes the browser this request comes from an office computer. */
    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']], ['name.required' => __('Give this computer a name, e.g. "Reception PC".')]);
        if (OfficeComputer::current($request)) {
            return back()->with('error', __('This computer is already an office computer.'));
        }
        OfficeComputer::register($data['name'], $request->user());
        Activity::record('created', description: 'Office computer registered: '.$data['name']);

        return back()->with('status', __(':name is now an office computer. Office staff can sign in from this browser.', ['name' => $data['name']]));
    }

    public function forget(int $computer): RedirectResponse
    {
        $row = DB::table('office_computers')->where('id', $computer)->first();
        abort_unless($row, 404);
        DB::table('office_computers')->where('id', $computer)->delete();
        Activity::record('deleted', description: 'Office computer removed: '.$row->name);

        return back()->with('status', __(':name is no longer an office computer; office staff cannot sign in from it.', ['name' => $row->name]));
    }

    /** Links (or unlinks) an office staff member and their HRMS user account. */
    public function link(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless(self::officeCompany()?->id === $employee->company_id, 404);
        $data = $request->validate(['user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', '!=', 'site')]]);

        DB::transaction(function () use ($employee, $data) {
            User::where('employee_id', $employee->id)->update(['employee_id' => null]);
            if ($data['user_id']) {
                User::whereKey($data['user_id'])->update(['employee_id' => $employee->id]);
            }
        });
        $user = $data['user_id'] ? User::find($data['user_id']) : null;
        Activity::record('updated', $employee, $user ? 'Office staff linked to user '.$user->email : 'Office staff unlinked from user');

        return back()->with('status', $user
            ? __(':name now signs in as :user, only from an office computer:admin.', ['name' => $employee->full_name, 'user' => $user->email, 'admin' => $user->isAdmin() ? __(' (admins are not limited, but their sign-ins on an office computer still punch)') : ''])
            : __(':name is no longer linked to a user account.', ['name' => $employee->full_name]));
    }

    /** The firm's office company: the one chosen, or the company named like the firm. */
    public static function officeCompany(): ?Company
    {
        $firm = Firm::first();
        if ($firm?->office_company_id && ($company = Company::find($firm->office_company_id))) {
            return $company;
        }
        $name = Str::lower(trim((string) $firm?->establishment_name));

        return $name === '' ? null : Company::all()->first(fn ($c) => Str::lower(trim($c->establishment_name)) === $name);
    }
}
