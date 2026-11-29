<?php

namespace App\Http\Controllers;

use App\Models\BankDetailChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Employees › Bank account changes: new bank accounts entered by anyone but the director, held until the
 * director approves them (App\Models\BankDetailChange). Everyone sees the ones for their companies; only the
 * director approves or rejects (config access.director_strict).
 */
class BankDetailChangeController extends Controller
{
    public function index(Request $request): View
    {
        $changes = BankDetailChange::visible()->with(['employee.company' => fn ($q) => $q->withoutGlobalScopes(), 'requester', 'decider'])
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest()->limit(200)->get();

        return view('employees.bank-changes', ['changes' => $changes, 'full' => $request->user()->isAdmin()]);
    }

    public function approve(Request $request, BankDetailChange $change): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director can approve a bank account change.'));
        abort_unless($change->status === 'pending', 422, __('This bank account change was already decided.'));
        if (! $change->stillApplies()) {
            throw ValidationException::withMessages(['change' => __(':name\'s bank account has changed since this was asked; reject this one and ask again.', ['name' => $change->employee?->full_name])]);
        }
        $change->approve($request->user());

        return back()->with('status', __('Approved: :name\'s salary now goes to account :account.', [
            'name' => $change->employee->full_name, 'account' => BankDetailChange::shown($change->new['account_number'] ?? null, false),
        ]));
    }

    public function reject(Request $request, BankDetailChange $change): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director can reject a bank account change.'));
        abort_unless($change->status === 'pending', 422, __('This bank account change was already decided.'));
        $change->reject($request->user());

        return back()->with('status', __('Rejected: :name keeps account :account.', [
            'name' => $change->employee?->full_name, 'account' => BankDetailChange::shown($change->old['account_number'] ?? null, false),
        ]));
    }
}
