<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Support\SheetImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Employees › Upload emails: a sheet of employees with their email filled in (the list of employees
 * without an email, or Reports › Missing details downloaded as Excel) saves each email on its employee.
 * An employee is found by EMP code, and by company too when the sheet has a Company column.
 * Only an employee with no email gets one; a different email already saved is left as it is.
 */
class EmployeeEmailImportController extends Controller
{
    /** The columns read; the first of each list is its name here, the rest other headings for it. */
    private const HEADINGS = [
        ['EMP Code', 'Employee id', 'Employee code', 'Emp code', 'Code', 'Card No', 'ID'],
        ['Email', 'Email id', 'Email address', 'E-mail', 'Mail id'],
        ['Company', 'Company name', 'Establishment'],
        ['Employee Name', 'Name', 'Employee'],
    ];

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $file = $request->file('file');
        $sheet = SheetImport::sheets($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', self::HEADINGS, firstOnly: true)[0] ?? null;
        if (! $sheet || ! in_array('Email', $sheet['found'], true)) {
            return back()->with('error', __('No EMP Code and Email columns were found in the file. Use the list of employees without an email, or Reports › Missing details downloaded as Excel.'));
        }

        $saved = 0;
        $unchanged = 0;
        $blank = 0;
        $problems = [];
        foreach ($sheet['rows'] as $number => $row) {
            $code = trim($row['EMP Code']);
            $email = trim($row['Email']);
            $who = trim($code.' '.$row['Employee Name']);
            if ($email === '') {
                $blank++;

                continue;
            }
            $problem = function (string $text) use (&$problems, $number, $who) { $problems[] = __('Row :row (:who): :problem', ['row' => $number, 'who' => $who ?: '—', 'problem' => $text]); };
            if ($code === '') {
                $problem(__('no EMP code.'));

                continue;
            }
            if (Validator::make(['email' => $email], ['email' => ['email:rfc', 'max:255']])->fails()) {
                $problem(__(':email is not an email address.', ['email' => $email]));

                continue;
            }

            // Employees of the companies this user can see (Employee's company scope).
            $matches = Employee::where('employee_code', $code)
                ->when(trim($row['Company']) !== '', fn ($q) => $q->whereHas('company', fn ($c) => $c->whereRaw('lower(trim(establishment_name)) = ?', [mb_strtolower(trim($row['Company']))])))
                ->get();
            if ($matches->count() > 1) {
                // The same code in more than one company: the current employee, if only one is.
                $current = $matches->filter(fn (Employee $e) => ! $e->separation_date || $e->separation_date->isFuture());
                $matches = $current->count() === 1 ? $current : $matches;
            }
            if ($matches->isEmpty()) {
                $problem(__('no such employee.'));

                continue;
            }
            if ($matches->count() > 1) {
                $problem(__('this EMP code is in more than one company: add a Company column.'));

                continue;
            }

            $employee = $matches->first();
            $current = trim((string) $employee->email);
            if (strcasecmp($current, $email) === 0) {
                $unchanged++;

                continue;
            }
            if ($current !== '') {
                $problem(__('already has the email :email; change it on the employee if it is wrong.', ['email' => $current]));

                continue;
            }
            // As on the employee form: one current employee per email.
            $taken = Employee::withoutGlobalScopes()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->whereKeyNot($employee->id)->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>', today()))
                ->first(['employee_code', 'first_name', 'middle_name', 'last_name']);
            if ($taken) {
                $problem(__(':email is already the email of :code :name.', ['email' => $email, 'code' => $taken->employee_code, 'name' => $taken->full_name]));

                continue;
            }

            $employee->update(['email' => $email]);
            $saved++;
        }

        $message = trans_choice('{0} No email saved.|{1} 1 email saved.|[2,*] :count emails saved.', $saved, ['count' => $saved]);
        if ($unchanged) {
            $message .= ' '.trans_choice('{1} 1 was already saved.|[2,*] :count were already saved.', $unchanged, ['count' => $unchanged]);
        }
        if ($blank) {
            $message .= ' '.trans_choice('{1} 1 row has no email yet.|[2,*] :count rows have no email yet.', $blank, ['count' => $blank]);
        }

        return back()->with($saved || ! $problems ? 'status' : 'error', $message)->with('emailUploadProblems', $problems);
    }
}
