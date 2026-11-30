<?php

namespace App\Http\Controllers;

use App\Models\FinanceExpenseSheet;
use App\Services\Finance\ExpenseSheet;
use App\Support\ExpenseSheetExcel;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance › Expense Sheet: each client's sales, costs and gross profit for a month, and the office expenses
 * (App\Services\Finance\ExpenseSheet). Sales, salary, PF, ESIC and PT come from the HRMS; the rest is typed and
 * saved; download it as the firm's Excel sheet.
 */
class FinanceExpenseController extends Controller
{
    public function index(Request $request): View
    {
        return view('finance.expenses', ExpenseSheet::build($this->month($request)));
    }

    public function save(Request $request): RedirectResponse
    {
        $month = $this->month($request);
        $data = $request->validate([
            'rows' => ['array', 'max:300'],
            'rows.*' => ['array'],
            'rows.*.name' => ['nullable', 'string', 'max:255'],
            'rows.*.group' => ['nullable', 'in:'.implode(',', ExpenseSheet::GROUPS)],
            'rows.*.*' => ['nullable', 'string', 'max:100'],
            'columns' => ['array', 'max:'.ExpenseSheet::MAX_COLUMNS],
            'columns.*.key' => ['required', 'string', 'regex:'.ExpenseSheet::COLUMN_KEY],
            'columns.*.label' => ['nullable', 'string', 'max:60'],
            'office' => ['array', 'max:50'],
            'office.*.label' => ['nullable', 'string', 'max:100'],
            'office.*.amount' => ['nullable', 'string', 'max:100'],
        ]);

        $fetched = ExpenseSheet::fetched($month);
        // Added cost columns: a heading left empty drops the column (and what was typed in it).
        $columns = ExpenseSheet::columns($data['columns'] ?? []);
        $fields = [...ExpenseSheet::FIELDS, ...array_column($columns, 'key')];
        $rows = [];
        $errors = [];
        foreach ($data['rows'] ?? [] as $key => $row) {
            $key = (string) $key;
            $keep = [];
            foreach ($fields as $field) {
                $value = trim((string) ($row[$field] ?? ''));
                if ($value === '') {
                    continue;
                }
                if (ExpenseSheet::number($value) === null) {
                    $errors["rows.{$key}.{$field}"] = __(':name: :value is not an amount.', ['name' => $row['name'] ?? $fetched[$key]['name'] ?? $key, 'value' => $value]);

                    continue;
                }
                // The HRMS's own figure typed back is not a change.
                if (in_array($field, ExpenseSheet::FETCHED, true) && isset($fetched[$key]) && abs(ExpenseSheet::number($value) - $fetched[$key]['values'][$field]) < 0.005) {
                    continue;
                }
                $keep[$field] = $value;
            }
            $isFetched = isset($fetched[$key]);
            $name = trim((string) ($row['name'] ?? ''));
            if (! $isFetched && $name === '') {
                continue; // a blank added row
            }
            if (! $isFetched) {
                $keep['name'] = $name;
                $keep['group'] = $row['group'] ?? 'Contract';
            } elseif (($row['group'] ?? null) && $row['group'] !== $fetched[$key]['group']) {
                $keep['group'] = $row['group'];
            }
            if ($keep) {
                $rows[$key] = $keep;
            }
        }
        foreach ($data['office'] ?? [] as $i => $o) {
            if (filled($o['amount'] ?? null) && ExpenseSheet::number($o['amount']) === null) {
                $errors["office.{$i}.amount"] = __(':label: :value is not an amount.', ['label' => $o['label'] ?? '', 'value' => $o['amount']]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $office = collect($data['office'] ?? [])->map(fn ($o) => ['label' => trim((string) ($o['label'] ?? '')), 'amount' => trim((string) ($o['amount'] ?? ''))])
            ->filter(fn ($o) => $o['label'] !== '' || $o['amount'] !== '')->values()->all();

        FinanceExpenseSheet::updateOrCreate(['month' => $month->toDateString()], ['values' => ['rows' => $rows, 'columns' => $columns, 'office' => $office], 'updated_by' => $request->user()->id]);

        return redirect()->route('finance.expenses', ['month' => $month->format('Y-m')])->with('status', __('Expense sheet for :month saved.', ['month' => $month->format('F Y')]));
    }

    public function download(Request $request): StreamedResponse
    {
        $sheet = ExpenseSheet::build($this->month($request));

        return ExpenseSheetExcel::download($sheet, 'exp-sheet-'.strtolower($sheet['month']->format('M-y')).'.xlsx');
    }

    /** The month asked for (?month=2026-10), else last month. */
    private function month(Request $request): CarbonImmutable
    {
        $month = (string) $request->input('month');

        return preg_match('/^\d{4}-\d{2}$/', $month) ? CarbonImmutable::parse($month.'-01') : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
    }
}
