<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Employee;
use App\Models\FullFinalSettlement;
use App\Support\FullAndFinal;
use App\Support\TempFile;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Employee › Full & Final: pick a company and an employee (those who have left come
 * first); the settlement sheet opens filled in from the employee's record and last two
 * payslips, every figure can be changed, and it saves and downloads as the firm's Excel sheet.
 */
class FullAndFinalController extends Controller
{
    public function index(Request $request): View
    {
        $companies = Company::whereHas('employees')->orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        $employee = $request->query('employee') ? Employee::where('uuid', $request->query('employee'))->first() : null;
        $company = $companies->firstWhere('uuid', $request->query('company')) ?? ($employee ? $companies->firstWhere('id', $employee->company_id) : null);
        $employees = $company
            ? Employee::where('company_id', $company->id)->orderByRaw('separation_date is null')->orderByDesc('separation_date')->orderBy('employee_code')
                ->get(['id', 'uuid', 'employee_code', 'first_name', 'middle_name', 'last_name', 'separation_date'])
            : collect();

        $saved = $employee ? FullFinalSettlement::with('editor')->where('employee_id', $employee->id)->first() : null;
        $fresh = $request->boolean('fresh');

        return view('employees.full-final.index', [
            'companies' => $companies,
            'company' => $company,
            'employees' => $employees,
            'employee' => $employee,
            'saved' => $fresh ? null : $saved,
            'hasSaved' => (bool) $saved,
            'values' => $employee ? ($saved && ! $fresh ? $saved->values : FullAndFinal::defaults($employee)) : [],
        ]);
    }

    public function save(Request $request, Employee $employee): Response
    {
        $values = $this->values($request);
        FullFinalSettlement::updateOrCreate(['employee_id' => $employee->id], [
            'values' => $values,
            'net_payable' => FullAndFinal::totals($values)['net'],
            'updated_by' => $request->user()->id,
        ]);

        if ($request->input('action') !== 'download') {
            return redirect()->route('employees.full-final', ['employee' => $employee->uuid])
                ->with('status', __('Full & Final sheet for :name saved.', ['name' => $employee->full_name]));
        }

        $path = TempFile::path('fnf', '.xlsx');
        FullAndFinal::xlsx($values, $path);
        $name = 'FnF-'.Str::slug($employee->employee_code.' '.$employee->full_name).'.xlsx';

        return response()->download($path, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend();
    }

    /** The sheet's values from the form, checked. */
    private function values(Request $request): array
    {
        $amount = ['nullable', 'numeric', 'between:-99999999,99999999'];
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50'],
            'designation' => ['nullable', 'string', 'max:200'],
            'joining' => ['nullable', 'date'],
            'relieving' => ['nullable', 'date'],
            'resignation' => ['nullable', 'date'],
            'paid_days' => ['nullable', 'numeric', 'between:0,31'],
            'arrears' => $amount,
            'notice_days' => ['nullable', 'numeric', 'between:0,365'],
            'previous_month' => ['nullable', 'date_format:Y-m'],
            'last_month' => ['nullable', 'date_format:Y-m'],
            'basic' => $amount,
            'basic_da' => $amount,
            'earnings' => ['array', 'max:'.FullAndFinal::EARNING_ROWS],
            'earnings.*.label' => ['nullable', 'string', 'max:60'],
            'earnings.*.standard' => $amount,
            'earnings.*.previous' => $amount,
            'earnings.*.last' => $amount,
            'deductions' => ['array', 'max:'.FullAndFinal::DEDUCTION_ROWS],
            'deductions.*.label' => ['nullable', 'string', 'max:60'],
            'deductions.*.amount' => $amount,
            'pl_days' => ['nullable', 'numeric', 'between:0,1000'],
            'coff_hours' => ['nullable', 'numeric', 'between:0,10000'],
            'pf' => ['nullable', 'string', 'max:150'],
            'payslips' => ['array'],
            'payslips.*' => ['string', 'max:20'],
        ]);

        // Rows left completely empty are dropped.
        foreach (['earnings' => ['standard', 'previous', 'last'], 'deductions' => ['amount']] as $list => $numbers) {
            $data[$list] = array_values(array_filter($data[$list] ?? [], fn ($row) => trim((string) ($row['label'] ?? '')) !== ''
                || collect($numbers)->contains(fn ($k) => (float) ($row[$k] ?? 0) != 0)));
            foreach ($data[$list] as &$row) {
                $row['label'] = trim((string) ($row['label'] ?? ''));
                foreach ($numbers as $k) {
                    $row[$k] = (float) ($row[$k] ?? 0);
                }
            }
            unset($row);
        }
        foreach (['paid_days', 'arrears', 'notice_days', 'basic', 'basic_da', 'pl_days', 'coff_hours'] as $k) {
            $data[$k] = (float) ($data[$k] ?? 0);
        }

        return $data;
    }
}
