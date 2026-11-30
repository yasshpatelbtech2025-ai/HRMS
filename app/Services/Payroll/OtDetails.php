<?php

namespace App\Services\Payroll;

use App\Http\Controllers\FinanceStatusController;
use App\Models\Company;
use App\Models\Employee;
use App\Models\FinanceInvoice;
use App\Models\Firm;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Services\Finance\ExpenseSheet;
use App\Support\PayCycle;
use App\Support\XlsxTemplate as X;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Payroll › OT details: the five sheets the TOESL sites are sent each month (resources/templates/ot-details, made from
 * the firm's own 26-27 workbooks), from the HRMS: headcount, attendance, OT and PH from the generated salary, and the
 * invoices from Finance › Invoice. A site is a client whose group is TOESL (as on Finance › Expense Sheet).
 */
class OtDetails
{
    public const REPORTS = [
        'invoice-count' => ['1. Invoice count and amt Details TOESL', '1-invoice-count.xlsx', 'Each invoice for the month: number, date, site, amount with GST and type.'],
        'headcount' => ['2. Headcount and OT data', '2-headcount.xlsx', 'Per site: headcount, joined, left, present days, weekly offs, absent days, OT hours and amount. A tab per month.'],
        'wages-summary' => ['3. Wages Summary', '3-wages-summary.xlsx', 'Per site and month: headcount, Basic + DA, OT, gross, PF, ESIC, PT, LWF, net, employer share and CTC.'],
        'worker-ot' => ['4. Worker wise OT', '4-worker-ot.xlsx', 'A tab per site: each worker\'s OT hours and amount, month by month, with the quarter totals.'],
        'invoice-ot' => ['5. Invoice and OT details', '5-invoice-ot.xlsx', 'Per site: headcount, migrant headcount, invoice amount, PH amount, OT hours and amount.'],
    ];

    /** Rows the firm's sheets keep numbered and ruled below the sites (Headcount: 42, Wages Summary: 39). */
    private const RULED_ROWS = ['headcount' => 42, 'wages-summary' => 39];

    public function __construct(private CarbonImmutable $month)
    {
        $this->month = $month->startOfMonth();
    }

    public static function filename(string $report, CarbonImmutable $month): string
    {
        return self::REPORTS[$report][0].' '.$month->format('M y').'.xlsx';
    }

    public function make(string $report): string
    {
        return match ($report) {
            'invoice-count' => $this->invoiceCount(),
            'headcount' => $this->headcount(),
            'wages-summary' => $this->wagesSummary(),
            'worker-ot' => $this->workerOt(),
            'invoice-ot' => $this->invoiceOt(),
        };
    }

    /** @return Collection<int, Company> */
    public static function sites(): Collection
    {
        return Company::orderBy('establishment_name')->get()->filter(fn (Company $c) => ExpenseSheet::group($c) === 'Toesl')->values();
    }

    /** The site's name without the " - TOESL" the HRMS adds. */
    public static function siteName(Company $company): string
    {
        return trim(preg_replace('/\s*[-–(]\s*TOESL\)?\s*$/i', '', $company->establishment_name) ?? $company->establishment_name);
    }

    /** A tab's month name as on the firm's sheets ("Oct 26", "Sept 26"). */
    public static function tab(CarbonImmutable $month): string
    {
        return ($month->month === 9 ? 'Sept' : $month->format('M')).' '.$month->format('y');
    }

    /** The months of the financial year (April–March) up to this one. */
    private function yearSoFar(): Collection
    {
        $start = $this->month->month >= 4 ? $this->month->setMonth(4) : $this->month->subYear()->setMonth(4);

        return collect(range(0, (int) $start->diffInMonths($this->month)))->map(fn ($i) => $start->addMonths($i));
    }

    /** @return Collection<int, Payslip> a site's payslips for a month, with their employees */
    private function payslips(Company $company, CarbonImmutable $month): Collection
    {
        $sheet = SalarySheet::where('company_id', $company->id)->whereDate('month', $month)->first();

        return $sheet ? $sheet->payslips()->with(['employee.position', 'employee.addresses'])->get()->sortBy(fn (Payslip $p) => $p->employee?->employee_code)->values() : collect();
    }

    private static function earned(Payslip $p, string ...$keys): float
    {
        return (float) collect($p->earnings)->filter(fn ($l) => in_array(explode(':', $l['key'])[0], $keys, true))->sum('amount');
    }

    private static function deducted(Payslip $p, string ...$keys): float
    {
        return (float) collect($p->deductions)->filter(fn ($l) => in_array(explode(':', $l['key'])[0], $keys, true))->sum('amount');
    }

    private static function employer(Payslip $p, string ...$keys): float
    {
        return (float) collect($p->employer)->whereIn('key', $keys)->sum('amount');
    }

    /** A site's month in figures. */
    private function figures(Company $company, CarbonImmutable $month): array
    {
        $slips = $this->payslips($company, $month);
        [$first, $last] = PayCycle::range($company->id, $month);
        $employees = Employee::where('company_id', $company->id)->get(['id', 'date_of_joining', 'separation_date']);
        $att = fn (string $key) => (float) $slips->sum(fn (Payslip $p) => (float) ($p->attendance[$key] ?? 0));
        $pf = (float) $slips->sum(fn ($p) => self::employer($p, 'employer_eps', 'employer_epf', 'employer_pf_admin'));
        $esi = (float) $slips->sum(fn ($p) => self::employer($p, 'employer_esi'));
        $lwf = (float) $slips->sum(fn ($p) => self::employer($p, 'employer_lwf'));
        $employerAll = (float) $slips->sum(fn ($p) => collect($p->employer)->sum('amount'));
        $ot = (float) $slips->sum(fn ($p) => self::earned($p, 'overtime'));
        $ph = (float) $slips->sum(fn ($p) => self::earned($p, 'ph_wages'));

        return [
            'headcount' => $slips->count(),
            // From another state than the site's: by the permanent address (else the present one).
            'migrant' => $slips->filter(function (Payslip $p) use ($company) {
                $home = $p->employee?->address('permanent') ?? $p->employee?->address('present');
                $state = mb_strtolower(trim((string) $home?->state));

                return $state !== '' && trim((string) $company->state) !== '' && $state !== mb_strtolower(trim($company->state));
            })->count(),
            'joined' => $employees->filter(fn ($e) => $e->date_of_joining && $e->date_of_joining->betweenIncluded($first, $last))->count(),
            'left' => $employees->filter(fn ($e) => $e->separation_date && $e->separation_date->betweenIncluded($first, $last))->count(),
            // Present: the days paid less the weekly offs (holidays and paid leave count), as on the sheet.
            'present' => $att('paid_days') - $att('week_offs'),
            'week_offs' => $att('week_offs'),
            'absent' => $att('lop') + $att('unpaid_leave'),
            'ot_hours' => $att('ot_hours'),
            'ot_amount' => round($ot, 2),
            'ot_workers' => $slips->filter(fn ($p) => (float) ($p->attendance['ot_hours'] ?? 0) > 0)->count(),
            'ph_amount' => round($ph, 2),
            'basic_da' => round((float) $slips->sum(fn ($p) => self::earned($p, 'basic', 'da')), 2),
            // Gross wages and CTC as on the Wages Summary: without the OT and PH wages (they show in their own columns / invoices).
            'gross' => round((float) $slips->sum('gross_earnings') - $ot - $ph, 2),
            'pf' => round((float) $slips->sum(fn ($p) => self::deducted($p, 'pf')), 2),
            'esi' => round((float) $slips->sum(fn ($p) => self::deducted($p, 'esi')), 2),
            'pt' => round((float) $slips->sum(fn ($p) => self::deducted($p, 'pt')), 2),
            'lwf' => round((float) $slips->sum(fn ($p) => self::deducted($p, 'lwf')), 2),
            'net' => round((float) $slips->sum('net_pay'), 2),
            'employer_pf' => round($pf, 2), 'employer_esi' => round($esi, 2), 'employer_lwf' => round($lwf, 2),
            'pf_adjustment' => round($employerAll - $pf - $esi - $lwf, 2),
            'ctc' => round((float) $slips->sum('gross_earnings') - $ot - $ph + $employerAll, 2),
        ];
    }

    /** @return Collection<int, FinanceInvoice> the invoices for the month's service, to TOESL sites, by number */
    private function invoices(): Collection
    {
        $sites = self::sites()->pluck('id');

        return FinanceInvoice::with('company')->whereIn('company_id', $sites)->where('status', '!=', 'Cancelled')
            ->whereBetween('invoice_date', [$this->month->subMonths(2), $this->month->addMonths(3)->endOfMonth()])->get()
            ->filter(fn (FinanceInvoice $i) => $i->serviceMonth()?->equalTo($this->month))
            ->sortBy(fn (FinanceInvoice $i) => [$i->invoice_date->format('Ymd'), $i->invoice_no])->values();
    }

    /** What an invoice is for, from its lines: Main (manpower), Bonus, Leave, WC, Medical or Expense. */
    public static function invoiceType(FinanceInvoice $invoice): string
    {
        $text = mb_strtolower(collect($invoice->values['items'] ?? [])->pluck('description')->implode(' ').' '.($invoice->values['title'] ?? ''));
        $bonus = str_contains($text, 'bonus');
        $leave = preg_match('/\bleave\b/', $text) === 1;

        return match (true) {
            $bonus && $leave => 'Bonus and Leave',
            $bonus => 'Bonus',
            $leave => 'Leave',
            preg_match('/\bw\.?c\b|workm[ae]n.?s? comp/', $text) === 1 => 'WC',
            str_contains($text, 'medical') || str_contains($text, 'mediclaim') => 'Medical',
            preg_match('/expense|reimburs|travel|courier|guest house|rent\b|conveyance|food|canteen/', $text) === 1 && ! str_contains($text, 'manpower') => 'Expense',
            default => 'Manpower',
        };
    }

    private function invoiceCount(): string
    {
        $rows = '';
        $n = 2;
        foreach ($this->invoices() as $i => $invoice) {
            $n++;
            $rows .= X::row($n, X::cell("A{$n}", 10, $n === 3 ? 1 : '=1+A'.($n - 1), $i + 1)
                .X::cell("B{$n}", 2, str_replace('/', '-', $invoice->invoice_no))
                .X::cell("C{$n}", 4, X::date($invoice->invoice_date))
                .X::cell("D{$n}", 4, null)
                .X::cell("E{$n}", 2, self::siteName($invoice->company))
                .X::cell("F{$n}", 9, round((float) $invoice->total, 2))
                .X::cell("G{$n}", 11, self::invoiceType($invoice)));
        }

        return X::make('ot-details/'.self::REPORTS['invoice-count'][1], [['name' => self::tab($this->month), 'rows' => $rows, 'last' => 'G'.max(2, $n)]]);
    }

    private function headcount(): string
    {
        $firm = Firm::current()->establishment_name ?: 'Srympex Staffing Pvt Ltd';
        $sheets = [];
        foreach ($this->yearSoFar()->reverse() as $month) {
            $sites = self::sites()->map(fn ($c) => [$c, $this->figures($c, $month)])->filter(fn ($s) => $s[1]['headcount'] > 0)->values();
            $rows = '';
            $count = max(self::RULED_ROWS['headcount'], $sites->count());
            for ($i = 0; $i < $count; $i++) {
                $n = $i + 2;
                [$c, $f] = $sites[$i] ?? [null, null];
                $sr = $i === 0 ? 1 : '='.'A'.($n - 1).'+1';
                $cells = $c
                    ? X::cell("A{$n}", 4, $sr, $i + 1).X::cell("B{$n}", 20, $c->org_code).X::cell("C{$n}", 6, self::siteName($c)).X::cell("D{$n}", 6, $c->state).X::cell("E{$n}", 6, $firm)
                        .X::cell("F{$n}", 7, null).X::cell("G{$n}", 21, $f['headcount']).X::cell("H{$n}", 21, $f['joined']).X::cell("I{$n}", 21, $f['left'])
                        .X::cell("J{$n}", 5, $f['present']).X::cell("K{$n}", 5, $f['week_offs']).X::cell("L{$n}", 5, $f['absent']).X::cell("M{$n}", 5, $f['ot_hours'])
                        .X::cell("N{$n}", 5, $f['ot_amount']).X::cell("O{$n}", 5, $f['ot_workers'])
                        .X::cell("P{$n}", 6, null).X::cell("Q{$n}", 6, null).X::cell("R{$n}", 6, null).X::cell("S{$n}", 6, null).X::cell("T{$n}", 8, null)
                    : X::cell("A{$n}", 9, $sr, $i + 1).X::cell("B{$n}", 10, null).implode('', array_map(fn ($col) => X::cell("{$col}{$n}", in_array($col, ['F', 'G', 'H', 'I'], true) ? 12 : 11, null), ['C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S'])).X::cell("T{$n}", 13, null);
                $rows .= X::row($n, $cells, $c ? ' ht="15.75"' : '');
            }
            $sheets[] = ['name' => self::tab($month), 'rows' => $rows, 'last' => 'T'.($count + 1)];
        }

        return X::make('ot-details/'.self::REPORTS['headcount'][1], $sheets);
    }

    /** The columns of a month on the Wages Summary. */
    private const WAGE_COLUMNS = [
        'headcount' => 'Total Headcounts', 'basic_da' => 'Basic +DA Wages', 'ot_amount' => 'Overtime Wages', 'gross' => 'Gross wages', 'pf' => 'Employee PF (12%)',
        'esi' => 'Employee ESIC (.75%)', 'pt' => 'PT Amount', 'lwf' => 'LWF Amount', 'net' => 'Net Wages', 'employer_pf' => 'Employer PF (13%)',
        'employer_esi' => 'Employer ESIC (3.25%)', 'employer_lwf' => 'Employer LWF', 'pf_adjustment' => 'PF Adjustment 13%', 'ctc' => 'CTC',
    ];

    private function wagesSummary(): string
    {
        // Months with salary at any site, April on; the earlier ones hidden, as on the sheet, with the latest showing.
        $sites = self::sites();
        $months = $this->yearSoFar()->filter(fn ($m) => $m->equalTo($this->month) || SalarySheet::whereIn('company_id', $sites->pluck('id'))->whereDate('month', $m)->exists())->values();
        $figures = $months->map(fn ($m) => $sites->mapWithKeys(fn ($c) => [$c->id => $this->figures($c, $m)]));
        $shown = $sites->filter(fn ($c) => $figures->contains(fn ($f) => $f[$c->id]['headcount'] > 0))->values();
        $width = count(self::WAGE_COLUMNS);
        // Each month's colour on the month row, in turn: [first, middle, last] cell styles.
        $tints = [[36, 37, 38], [39, 40, 41], [42, 43, 44]];

        $head1 = X::cell('A1', 30, 'Sr. No').X::cell('B1', 32, 'Site Name').X::cell('C1', 34, 'Vendor Name');
        $head2 = X::cell('A2', 31, null).X::cell('B2', 33, null).X::cell('C2', 35, null);
        $cols = '<col min="2" max="2" width="43.42578125" customWidth="1"/><col min="3" max="3" width="26.5703125" customWidth="1"/>';
        $merges = ['A1:A2', 'B1:B2', 'C1:C2'];
        $widths = [12.71, 12.57, 11.71, 12.57, 11.57, 9.71, 10.57, 9.86, 12.57, 11.57, 10.71, 9.86, 9.86, 12.57];
        foreach ($months as $g => $month) {
            $from = 4 + $g * $width;
            $tint = $tints[$g % 3];
            $hidden = $g < $months->count() - 1 ? ' hidden="1"' : '';
            foreach (array_values(self::WAGE_COLUMNS) as $k => $label) {
                $col = X::letter($from + $k);
                $head1 .= X::cell("{$col}1", $k === 0 ? $tint[0] : ($k === $width - 1 ? $tint[2] : $tint[1]), $k === 0 ? X::date($month) : null);
                $head2 .= X::cell("{$col}2", match (true) { $k === 0 => 1, $k <= 7 => 2, $k < $width - 1 => 3, default => 4 }, $label);
                $cols .= '<col min="'.($from + $k).'" max="'.($from + $k).'" width="'.$widths[$k].'"'.$hidden.' customWidth="1"/>';
            }
            $merges[] = X::letter($from).'1:'.X::letter($from + $width - 1).'1';
        }
        $lastCol = X::letter(3 + $months->count() * $width);

        $firm = Firm::current()->establishment_name ?: 'Srympex staffing Pvt ltd';
        $rows = X::row(1, $head1, ' ht="30.75" customHeight="1"').X::row(2, $head2, ' ht="45.75"');
        $count = max(self::RULED_ROWS['wages-summary'], $shown->count());
        for ($i = 0; $i < $count; $i++) {
            $n = $i + 3;
            $c = $shown[$i] ?? null;
            $cells = X::cell("A{$n}", $c ? 5 : 7, $i === 0 ? 1 : '=A'.($n - 1).'+1', $i + 1).X::cell("B{$n}", $c ? 19 : 8, $c ? self::siteName($c) : null).X::cell("C{$n}", $c ? 6 : 9, $c ? $firm : null);
            foreach ($months as $g => $month) {
                $from = 4 + $g * $width;
                foreach (array_keys(self::WAGE_COLUMNS) as $k => $key) {
                    $style = $c ? match (true) { $k === 0 => $g === 0 ? 5 : 25, $k <= 7 => 22, $k < $width - 1 => 23, default => 24 } : match (true) { $k === 0 => 7, $k <= 7 => 8, $k < $width - 1 => 9, default => 10 };
                    $cells .= X::cell(X::letter($from + $k).$n, $style, $c ? $figures[$g][$c->id][$key] : null);
                }
            }
            $rows .= X::row($n, $cells, $c ? ' ht="15.75"' : '');
        }
        $transform = function (string $xml) use ($cols, $merges) {
            $xml = preg_replace('~<cols>.*?</cols>~s', '<cols>'.$cols.'</cols>', $xml);
            $xml = preg_replace('~<row r="[12]"[^>]*?(?:/>|>.*?</row>)~s', '', $xml);

            return preg_replace('~<mergeCells.*?</mergeCells>~s', '<mergeCells count="'.count($merges).'">'.implode('', array_map(fn ($m) => '<mergeCell ref="'.$m.'"/>', $merges)).'</mergeCells>', $xml);
        };

        return X::make('ot-details/'.self::REPORTS['wages-summary'][1], [['name' => 'Annex-04', 'rows' => $rows, 'last' => $lastCol.($count + 2), 'transform' => $transform]]);
    }

    private function workerOt(): string
    {
        $start = $this->month->month >= 4 ? $this->month->setMonth(4) : $this->month->subYear()->setMonth(4);
        $year = collect(range(0, 11))->map(fn ($i) => $start->addMonths($i));
        // Month n's columns: three months, then the quarter's total, four times over (E/F … AI/AJ).
        $colOf = fn (int $i) => 5 + intdiv($i, 3) * 8 + ($i % 3) * 2;
        $cells = [];
        foreach ($year as $i => $month) {
            $cells[X::letter($colOf($i)).'1'] = X::date($month);
        }
        $firm = Firm::current()->establishment_name ?: 'Srympex staffing pvt ltd';

        $sheets = [];
        foreach (self::sites() as $site) {
            $byMonth = $year->filter(fn ($m) => $m->lte($this->month))->mapWithKeys(fn ($m, $i) => [$i => $this->payslips($site, $m)->keyBy('employee_id')]);
            $employees = $byMonth->flatMap(fn ($slips) => $slips->map(fn (Payslip $p) => $p->employee))->filter()->unique('id')->sortBy('employee_code', SORT_NATURAL)->values();
            if ($employees->isEmpty()) {
                continue;
            }
            $rows = '';
            $n = 2;
            foreach ($employees as $k => $e) {
                $n++;
                $row = X::cell("A{$n}", 13, $k === 0 ? 1 : '=1+A'.($n - 1), $k + 1).X::cell("B{$n}", 46, $e->full_name).X::cell("C{$n}", 1, $firm).X::cell("D{$n}", 31, $e->position?->name);
                for ($q = 0; $q < 4; $q++) {
                    $hours = $amounts = [];
                    for ($m = $q * 3; $m < $q * 3 + 3; $m++) {
                        $p = isset($byMonth[$m]) ? $byMonth[$m]->get($e->id) : null;
                        $h = X::letter($colOf($m));
                        $a = X::letter($colOf($m) + 1);
                        $row .= X::cell("{$h}{$n}", 13, $p ? (float) ($p->attendance['ot_hours'] ?? 0) : null).X::cell("{$a}{$n}", 37, $p ? round(self::earned($p, 'overtime'), 2) : null);
                        $hours[] = "{$h}{$n}";
                        $amounts[] = "{$a}{$n}";
                    }
                    $th = X::letter(5 + $q * 8 + 6);
                    $ta = X::letter(5 + $q * 8 + 7);
                    $row .= X::cell("{$th}{$n}", 2, '='.implode('+', $hours)).X::cell("{$ta}{$n}", 38, '='.implode('+', $amounts));
                }
                $rows .= X::row($n, $row);
            }
            $total = $n + 1;
            $row = X::cell("A{$total}", 22, null).X::cell("B{$total}", 23, 'Total').X::cell("C{$total}", 22, null).X::cell("D{$total}", 24, null);
            for ($c = 5; $c <= 36; $c++) {
                $col = X::letter($c);
                $row .= X::cell("{$col}{$total}", 22, "=SUM({$col}3:{$col}{$n})");
            }
            $rows .= X::row($total, $row);
            $sheets[] = ['name' => self::siteName($site), 'rows' => $rows, 'last' => 'AJ'.$total, 'filter' => 'A2:AJ'.$total, 'cells' => $cells];
        }
        if (! $sheets) {
            $sheets[] = ['name' => 'OT', 'rows' => '', 'last' => 'AJ2', 'filter' => 'A2:AJ2', 'cells' => $cells];
        }

        return X::make('ot-details/'.self::REPORTS['worker-ot'][1], $sheets);
    }

    private function invoiceOt(): string
    {
        $invoices = $this->invoices()->groupBy('company_id');
        $rows = '';
        $n = 7;
        foreach (self::sites() as $i => $site) {
            $f = $this->figures($site, $this->month);
            if ($f['headcount'] === 0 && ! isset($invoices[$site->id])) {
                continue;
            }
            // Before GST: the manpower invoices, with the expense ones after a "+", as on the sheet ("433720 + 3051 (Exp)").
            $base = fn ($list) => round((float) $list->sum(fn ($inv) => FinanceStatusController::row($inv)['base']));
            [$exp, $main] = ($invoices[$site->id] ?? collect())->partition(fn ($inv) => self::invoiceType($inv) === 'Expense');
            $amount = $exp->isEmpty() ? ($main->isEmpty() ? null : $base($main)) : $base($main).' + '.$base($exp).' (Exp)';
            $n++;
            $rows .= X::row($n, X::cell("A{$n}", 6, $n - 7).X::cell("B{$n}", 7, ' '.self::siteName($site)).X::cell("C{$n}", 8, $f['headcount']).X::cell("D{$n}", 8, $f['migrant'])
                .X::cell("E{$n}", 8, $amount).X::cell("F{$n}", 8, round($f['ph_amount'])).X::cell("G{$n}", 8, $f['ot_hours']).X::cell("H{$n}", 8, round($f['ot_amount'])), ' ht="15.75"');
        }

        return X::make('ot-details/'.self::REPORTS['invoice-ot'][1], [['name' => self::tab($this->month), 'rows' => $rows, 'last' => 'H'.max(7, $n), 'cells' => ['C5' => X::date($this->month)]]]);
    }
}
