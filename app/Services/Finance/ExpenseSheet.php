<?php

namespace App\Services\Finance;

use App\Http\Controllers\FinanceStatusController;
use App\Models\BonusEntry;
use App\Models\Company;
use App\Models\FinanceAnnexure;
use App\Models\FinanceExpenseSheet;
use App\Models\FinanceInvoice;
use App\Models\Payslip;
use App\Models\SalarySheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Finance › Expense Sheet: each client's sales and costs for a month, and the office expenses (the firm's "EXP Sheet").
 *
 * From the HRMS: Sales — the month's invoices before GST (a WWSS site: its annexures' totals, as its invoice goes to
 * Thermax); Credit notes — their credit notes; Salary — net pay; PF — the employee's and employer's PF (with admin
 * charges); ESIC — the employee's and employer's ESIC; PT; Bonus — bonus paid that month. Typed: WC, medical, PV,
 * canteen, PPE / uniforms, room rent, anything added to bonus (leave, Diwali gift), and the office expenses. A
 * figure from the HRMS can be changed on the sheet; cleared, it is the HRMS's again.
 */
class ExpenseSheet
{
    /** The cost columns, in the sheet's order: key => [heading, from the HRMS]. */
    public const COSTS = [
        'salary' => ['Salary', true], 'bonus' => ['Bonus / Leave/ Diwali Gift', true], 'wc' => ['WC', false], 'esic' => ['ESIC', true],
        'pf' => ['PF', true], 'pt' => ['PT', true], 'medical' => ['Medical', false], 'pv' => ['PV', false], 'canteen' => ['Canteen', false],
        'ppe' => ['PPES/Uniforms/OTHER', false], 'rent' => ['Room rent', false],
    ];

    /** Every amount on a row: sales, credit notes, then the costs. */
    public const FIELDS = ['sales', 'credit', 'salary', 'bonus', 'wc', 'esic', 'pf', 'pt', 'medical', 'pv', 'canteen', 'ppe', 'rent'];

    /** Filled from the HRMS (the rest are typed). */
    public const FETCHED = ['sales', 'credit', 'salary', 'bonus', 'esic', 'pf', 'pt'];

    public const GROUPS = ['Contract', 'Toesl', 'WWSS'];

    /** Cost columns added on the sheet (Add a column): their keys, and how many a sheet may have. */
    public const COLUMN_KEY = '/^x[a-z0-9]{1,15}$/';

    public const MAX_COLUMNS = 15;

    /** The office expenses on a new sheet (the firm's list); a later month starts from the month before's. */
    public const OFFICE = ['Office Salary', 'Courier', 'Electricity bill office', 'Office Mobile Bill', 'Office Rent', 'Water bill', 'Fuel exp', 'OD Interest', 'Srympex Guest House'];

    /** A client's group: WWSS or TOESL in its name, else its contract type (Toesl, WWSS), else Contract. */
    public static function group(Company $company): string
    {
        $name = mb_strtolower($company->establishment_name);
        $contract = mb_strtolower(trim((string) $company->contract));

        return match (true) {
            str_contains($name, 'wwss') || str_contains($name, '- wws') || $contract === 'wwss' && ! str_contains($name, 'toesl') && ! str_contains($name, 'direct') => 'WWSS',
            str_contains($name, 'toesl') || in_array($contract, ['toesl', 'tosel'], true) && ! str_contains($name, 'direct') => 'Toesl',
            default => 'Contract',
        };
    }

    /**
     * The month's sheet: a row per client (with its HRMS figures, what was typed and the amounts shown), the office
     * expenses and the totals.
     *
     * @return array{month: CarbonImmutable, rows: list<array>, office: list<array{label: string, amount: string}>, totals: array<string, float>, office_total: float, net: float, saved: ?FinanceExpenseSheet, office_from: ?string}
     */
    public static function build(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $saved = FinanceExpenseSheet::whereDate('month', $month)->first();
        $typed = $saved?->values ?? [];
        $fetched = self::fetched($month);

        // Cost columns added on the sheet: as saved, else the month before's (headings only), else none.
        $columns = $typed['columns'] ?? null;
        if ($columns === null) {
            $columns = FinanceExpenseSheet::whereDate('month', '<', $month)->orderByDesc('month')->first()?->values['columns'] ?? [];
        }
        $columns = self::columns($columns);
        $extra = array_column($columns, 'key');

        $rows = [];
        foreach ($fetched as $key => $f) {
            $t = $typed['rows'][$key] ?? [];
            $rows[] = self::row($key, $t['name'] ?? $f['name'], $t['group'] ?? $f['group'], $f['values'], $t, $extra);
        }
        // Clients typed in (not in the HRMS, or no longer with figures this month).
        foreach ($typed['rows'] ?? [] as $key => $t) {
            if (! isset($fetched[$key]) && filled($t['name'] ?? null)) {
                $rows[] = self::row((string) $key, $t['name'], $t['group'] ?? 'Contract', [], $t, $extra);
            }
        }
        $order = array_flip(self::GROUPS);
        usort($rows, fn ($a, $b) => [$order[$a['group']] ?? 9, $a['position'], mb_strtolower($a['name'])] <=> [$order[$b['group']] ?? 9, $b['position'], mb_strtolower($b['name'])]);

        // Office expenses: as saved, else the month before's (amounts and all, to change), else the firm's list.
        $officeFrom = null;
        $office = $typed['office'] ?? null;
        if ($office === null) {
            $before = FinanceExpenseSheet::whereDate('month', '<', $month)->orderByDesc('month')->first();
            $office = $before?->values['office'] ?? array_map(fn ($label) => ['label' => $label, 'amount' => ''], self::OFFICE);
            $officeFrom = $before?->month?->format('F Y');
        }
        $office = array_values(array_map(fn ($o) => ['label' => (string) ($o['label'] ?? ''), 'amount' => (string) ($o['amount'] ?? '')], $office));

        $totals = [];
        foreach ([...self::FIELDS, ...$extra, 'net_sales', 'total', 'profit'] as $field) {
            $totals[$field] = round(collect($rows)->sum(fn ($r) => $r['amounts'][$field]), 2);
        }
        $officeTotal = round(collect($office)->sum(fn ($o) => self::number($o['amount'])), 2);

        return ['month' => $month, 'rows' => $rows, 'columns' => $columns, 'office' => $office, 'totals' => $totals, 'office_total' => $officeTotal,
            'net' => round($totals['profit'] - $officeTotal, 2), 'saved' => $saved, 'office_from' => $officeFrom];
    }

    /** One client's row: the HRMS figure, or what was typed instead; net sales, total expense and gross profit. */
    private static function row(string $key, string $name, string $group, array $fetched, array $typed, array $extra = []): array
    {
        $amounts = [];
        foreach ([...self::FIELDS, ...$extra] as $field) {
            $value = $typed[$field] ?? '';
            $amounts[$field] = $value !== '' && self::number($value) !== null ? self::number($value) : (float) ($fetched[$field] ?? 0);
        }
        $amounts['net_sales'] = round($amounts['sales'] - $amounts['credit'], 2);
        $amounts['total'] = round(collect([...array_keys(self::COSTS), ...$extra])->sum(fn ($k) => $amounts[$k]), 2);
        $amounts['profit'] = round($amounts['net_sales'] - $amounts['total'], 2);

        return [
            'key' => $key, 'name' => $name, 'group' => in_array($group, self::GROUPS, true) ? $group : 'Contract',
            'position' => (int) ($typed['position'] ?? 0),
            'fetched' => array_map(fn ($v) => round((float) $v, 2), array_intersect_key($fetched, array_flip(self::FETCHED))),
            'typed' => array_map('strval', array_intersect_key($typed, array_flip([...self::FIELDS, ...$extra]))),
            'amounts' => $amounts,
        ];
    }

    /**
     * The month's figures from the HRMS, by row key: "c{company id}", or "i" and a hash of the customer for invoices tied to no company.
     *
     * @return array<string, array{name: string, group: string, values: array<string, float>}>
     */
    public static function fetched(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $companies = Company::orderBy('establishment_name')->get();
        $firm = mb_strtolower(trim((string) \App\Models\Firm::first()?->establishment_name));
        $out = [];
        $add = function (string $key, string $name, string $group, string $field, float $amount) use (&$out) {
            $out[$key] ??= ['name' => $name, 'group' => $group, 'values' => array_fill_keys(self::FETCHED, 0.0)];
            $out[$key]['values'][$field] += $amount;
        };

        // Sales and credit notes: the month's invoices before GST.
        $invoices = FinanceInvoice::with('company')->where('status', '!=', 'Cancelled')
            ->whereBetween('invoice_date', [$month->subMonths(4), $month->addMonths(4)->endOfMonth()])->get()
            ->filter(fn (FinanceInvoice $i) => $i->serviceMonth()?->equalTo($month));
        foreach ($invoices as $invoice) {
            if ($invoice->company_id && ! $companies->contains('id', $invoice->company_id)) {
                continue; // a company this user can't see
            }
            $row = FinanceStatusController::row($invoice);
            $key = $invoice->company_id ? 'c'.$invoice->company_id : 'i'.substr(md5(mb_strtolower(trim((string) $invoice->customer))), 0, 12);
            $name = $invoice->company?->establishment_name ?? trim((string) $invoice->customer);
            $group = $invoice->company ? self::group($invoice->company) : 'Contract';
            $add($key, $name, $group, 'sales', (float) $row['base']);
            $add($key, $name, $group, 'credit', (float) $row['credit_note']);
        }
        // A WWSS site is billed to Thermax with an annexure: its sales are the annexures' totals.
        $annexures = FinanceAnnexure::whereDate('month', $month)->whereIn('company_id', $companies->pluck('id'))->get()->groupBy('company_id');
        foreach ($companies as $company) {
            if (self::group($company) === 'WWSS' && isset($annexures[$company->id])) {
                $key = 'c'.$company->id;
                $out[$key] ??= ['name' => $company->establishment_name, 'group' => 'WWSS', 'values' => array_fill_keys(self::FETCHED, 0.0)];
                $out[$key]['values']['sales'] = round((float) $annexures[$company->id]->sum('total'), 2);
            }
        }

        // Salary and the PF, ESIC and PT on it.
        $sheets = SalarySheet::whereDate('month', $month)->whereIn('company_id', $companies->pluck('id'))->get()->keyBy('company_id');
        $payslips = Payslip::whereIn('salary_sheet_id', $sheets->pluck('id'))->get(['company_id', 'net_pay', 'deductions', 'employer'])->groupBy('company_id');
        $sum = fn ($slips, string $list, array $keys) => (float) $slips->sum(fn ($p) => collect($p->{$list} ?? [])->whereIn('key', $keys)->sum('amount'));
        // Bonus paid this month.
        $bonus = BonusEntry::query()->join('bonus_sheets', 'bonus_sheets.id', '=', 'bonus_entries.bonus_sheet_id')
            ->whereBetween('bonus_sheets.paid_on', [$month, $month->endOfMonth()])->whereIn('bonus_sheets.company_id', $companies->pluck('id'))
            ->groupBy('bonus_sheets.company_id')->selectRaw('bonus_sheets.company_id, sum(bonus_entries.amount) as amount')->pluck('amount', 'company_id');

        foreach ($companies as $company) {
            if (mb_strtolower(trim($company->establishment_name)) === $firm) {
                continue; // the firm itself is no client
            }
            $slips = $payslips[$company->id] ?? collect();
            if ($slips->isEmpty() && ! isset($bonus[$company->id])) {
                continue;
            }
            $key = 'c'.$company->id;
            $group = self::group($company);
            $add($key, $company->establishment_name, $group, 'salary', (float) $slips->sum('net_pay'));
            $add($key, $company->establishment_name, $group, 'pf', $sum($slips, 'deductions', ['pf']) + $sum($slips, 'employer', ['employer_eps', 'employer_epf', 'employer_pf_admin']));
            $add($key, $company->establishment_name, $group, 'esic', $sum($slips, 'deductions', ['esi']) + $sum($slips, 'employer', ['employer_esi']));
            $add($key, $company->establishment_name, $group, 'pt', $sum($slips, 'deductions', ['pt']));
            $add($key, $company->establishment_name, $group, 'bonus', (float) ($bonus[$company->id] ?? 0));
        }

        foreach ($out as &$row) {
            $row['values'] = array_map(fn ($v) => round($v, 2), $row['values']);
        }

        return $out;
    }

    /**
     * The cost columns added on a sheet, checked: a key ("x" and a few letters) and a heading each, at most MAX_COLUMNS.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function columns(mixed $columns): array
    {
        return collect(is_array($columns) ? $columns : [])
            ->filter(fn ($c) => is_array($c) && preg_match(self::COLUMN_KEY, (string) ($c['key'] ?? '')) && trim((string) ($c['label'] ?? '')) !== '')
            ->map(fn ($c) => ['key' => (string) $c['key'], 'label' => mb_substr(trim((string) $c['label']), 0, 60)])
            ->unique('key')->take(self::MAX_COLUMNS)->values()->all();
    }

    /** A typed amount as a number ("1,20,000" too), null when it is not one. */
    public static function number(mixed $value): ?float
    {
        $value = str_replace([',', '₹', ' '], '', trim((string) $value));
        if ($value === '') {
            return null;
        }
        // A sum as typed in Excel: "166581+23674+11200".
        if (preg_match('/^=?-?\d+(\.\d+)?([+\-]\d+(\.\d+)?)*$/', $value)) {
            preg_match_all('/[+\-]?\d+(\.\d+)?/', ltrim($value, '='), $m);

            return round(array_sum(array_map('floatval', $m[0])), 2);
        }

        return null;
    }
}
