<?php

namespace App\Services\Finance;

use App\Models\Company;
use App\Models\Payslip;
use App\Models\SalarySheet;
use Carbon\CarbonImmutable;

/**
 * The annexures sent with invoices (WWSS Manpower / Guest House Annexure formats):
 *  - manpower: a row per employee (name, present days, CTC, remarks), extra lines such as wage arrears,
 *    Total, then the Service Charge typed in as an amount, and the grand total;
 *  - simple: description and amount lines (e.g. room rent), Service Charge, Total.
 * (Annexures saved before have a Service Charge @ x% instead, which still works out as before.)
 * A manpower annexure can be filled from the month's salary: present days are those worked plus holidays, paid
 * leave and comp-offs; CTC is the payslip's gross (which has the
 * overtime, PH wages and arrears in it) plus the employer's PF (EPS, EPF, admin & EDLI) and ESIC, as on the wage
 * sheet (nothing added: the margin is the Service Charge line).
 */
class Annexure
{
    public const TYPES = ['manpower' => 'Manpower (employee, present days, CTC)', 'simple' => 'Description and amount (guest house, vehicle …)'];

    public const ROW = ['manpower' => ['code' => '', 'name' => '', 'days' => '', 'ctc' => '', 'remarks' => ''], 'simple' => ['description' => '', 'amount' => '']];

    public const EXTRA = ['description' => '', 'amount' => ''];

    /** Rows before a manpower annexure's Total for arrears and the like: the extra lines, then blank ones up to this many. */
    public const FREE_ROWS = 3;

    /** Employer contributions counted in CTC. */
    private const EMPLOYER = ['employer_eps', 'employer_epf', 'employer_pf_admin', 'employer_esi'];

    /** A WWSS company (Thermax water and waste sites): "WWSS" in its name. */
    public static function wwss(Company $company): bool
    {
        return stripos($company->establishment_name, 'WWSS') !== false;
    }

    /** The values with every key there, empty rows left out. */
    public static function normalize(array $v, string $type): array
    {
        $clean = fn ($list, array $shape) => collect($list ?? [])->map(fn ($r) => array_map(fn ($x) => trim((string) $x), array_intersect_key((array) $r + $shape, $shape)))
            ->reject(fn ($r) => collect($r)->every(fn ($x) => $x === ''))->values()->all();

        return [
            'rows' => $clean($v['rows'] ?? [], self::ROW[$type] ?? self::ROW['simple']),
            'extras' => $type === 'manpower' ? $clean($v['extras'] ?? [], self::EXTRA) : [],
            'service_rate' => (float) ($v['service_rate'] ?? 0),
            // The Service Charge typed in as an amount (its last line).
            'service_amount' => trim((string) ($v['service_amount'] ?? '')),
        ];
    }

    /**
     * @return array{days: float, rows: float, extras: float, total: float, service: float, grand: float}
     */
    public static function totals(array $v, string $type): array
    {
        $v = self::normalize($v, $type);
        $num = fn ($x) => MasterInvoice::number($x) ?? 0.0;
        $rows = round(collect($v['rows'])->sum(fn ($r) => $num($type === 'manpower' ? $r['ctc'] : $r['amount'])), 2);
        $extras = round(collect($v['extras'])->sum(fn ($r) => $num($r['amount'])), 2);
        $total = round($rows + $extras, 2);
        $service = $v['service_amount'] !== '' ? round($num($v['service_amount']), 2) : round($total * $v['service_rate'] / 100, 2);

        return [
            'days' => round(collect($v['rows'])->sum(fn ($r) => $num($r['days'] ?? 0)), 2),
            'rows' => $rows, 'extras' => $extras, 'total' => $total, 'service' => $service, 'grand' => round($total + $service, 2),
        ];
    }

    /**
     * An annexure read from an Excel / CSV file: the WWSS Manpower format (Sr No, Employee Name, Present Days, CTC,
     * Remarks; lines without a Sr No such as wage arrears; Total; Service Charge@x%; Total), this page's own download,
     * or the Guest House format (Description, Amount). The title ("Annexure -1") and "Site :- …" above the table are
     * kept. Null when no table heading is found.
     *
     * @return array{type: string, title: ?string, site: ?string, values: array{rows: list<array<string, string>>, extras: list<array<string, string>>, service_rate: float}}|null
     */
    public static function fromSheet(string $path, string $extension): ?array
    {
        $reader = $extension === 'csv' ? new \OpenSpout\Reader\CSV\Reader : \App\Support\SheetImport::reader();
        $reader->open($path);
        $lines = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $lines[] = array_map(function ($cell) {
                    $value = $cell instanceof \OpenSpout\Common\Entity\Cell\FormulaCell ? $cell->getComputedValue() : $cell->getValue();

                    return match (true) {
                        $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                        is_float($value) => rtrim(rtrim(number_format(round($value, 2), 2, '.', ''), '0'), '.'),
                        default => trim((string) $value),
                    };
                }, $row->cells);
            }
            break; // the first sheet
        }
        $reader->close();

        $key = fn (string $text) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($text)));
        $title = $site = null;
        $columns = null;
        $type = null;
        $rows = $extras = [];
        $rate = 0.0;
        $totalled = false;
        foreach ($lines as $cells) {
            if (collect($cells)->every(fn ($c) => $c === '')) {
                continue;
            }
            if ($columns === null) {
                $keys = array_map($key, $cells);
                $find = fn (array $names) => collect($keys)->search(fn ($k) => in_array($k, $names, true));
                if (($name = $find(['employee name', 'name of employee', 'name'])) !== false) {
                    $type = 'manpower';
                    $columns = ['sr' => $find(['sr no', 'sr', 'sl no', 'no']), 'code' => $find(['emp code', 'employee code', 'code', 'employee id']), 'name' => $name,
                        'days' => $find(['present days', 'days', 'present']), 'ctc' => $find(['ctc', 'amount', 'gross']), 'remarks' => $find(['remarks', 'remark'])];
                } elseif (($description = $find(['description', 'particulars'])) !== false) {
                    $type = 'simple';
                    $columns = ['description' => $description, 'amount' => $find(['amount', 'total', 'rs'])];
                } else {
                    // Above the table: the title and the site.
                    foreach ($cells as $c) {
                        if ($title === null && preg_match('/annexure/i', $c)) {
                            $title = trim(preg_replace('/\s+/', ' ', $c));
                        } elseif ($site === null && preg_match('/^\s*site\s*[:\-]+\s*(.*)$/i', $c, $m)) {
                            $site = trim($m[1]) ?: null;
                        }
                    }
                }

                continue;
            }

            $get = fn (string $column) => $columns[$column] === false || $columns[$column] === null ? '' : ($cells[$columns[$column]] ?? '');
            $label = $get($type === 'manpower' ? 'name' : 'description');
            $amount = $get($type === 'manpower' ? 'ctc' : 'amount');
            if (preg_match('/service\s*charge/i', $label)) {
                $rate = preg_match('/([\d.]+)\s*%/', $label, $m) ? (float) $m[1] : $rate;

                continue;
            }
            if (preg_match('/^\s*(grand\s*)?total/i', $label)) {
                $totalled = true;

                continue;
            }
            if ($totalled || $label === '') {
                continue;
            }
            if ($type === 'simple') {
                $rows[] = ['description' => $label, 'amount' => $amount];
            } elseif ($get('sr') !== '' || $get('days') !== '' || $columns['sr'] === false) {
                $rows[] = ['code' => $get('code'), 'name' => $label, 'days' => $get('days'), 'ctc' => $amount, 'remarks' => $get('remarks')];
            } else {
                // A line with no Sr No and no days: wage arrears and the like.
                $extras[] = ['description' => $label, 'amount' => $amount];
            }
        }

        return $type ? ['type' => $type, 'title' => $title, 'site' => $site, 'values' => ['rows' => $rows, 'extras' => $extras, 'service_rate' => $rate]] : null;
    }

    /** The latest month the company's salary was generated for. */
    public static function latestSalaryMonth(Company $company): ?CarbonImmutable
    {
        $month = SalarySheet::where('company_id', $company->id)->max('month');

        return $month ? CarbonImmutable::parse($month)->startOfMonth() : null;
    }

    /**
     * The month's employees from its salary sheet: name, code, present days and CTC. Null when no salary is generated.
     *
     * @return list<array<string, string>>|null
     */
    public static function fromSalary(Company $company, CarbonImmutable $month): ?array
    {
        $sheet = SalarySheet::where('company_id', $company->id)->whereDate('month', $month->startOfMonth())->first();
        if (! $sheet) {
            return null;
        }
        $plain = fn (float $n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        return $sheet->payslips()->with('employee')->get()
            ->sortBy(fn (Payslip $p) => $p->employee?->employee_code)
            ->map(function (Payslip $p) use ($plain) {
                $a = (array) $p->attendance;
                $employer = collect($p->employer ?? [])->whereIn('key', self::EMPLOYER)->sum('amount');

                return [
                    'code' => (string) $p->employee?->employee_code,
                    'name' => (string) $p->employee?->full_name,
                    // Present days as on the annexure: days worked plus holidays, paid leave and comp-offs (not week-offs).
                    'days' => $plain((float) ($a['present'] ?? 0) + (float) ($a['half_days'] ?? 0) / 2 + (float) ($a['holidays'] ?? 0) + (float) ($a['paid_leave'] ?? 0) + (float) ($a['comp_offs'] ?? 0)),
                    'ctc' => $plain(round((float) $p->gross_earnings + (float) $employer, 2)),
                    'remarks' => '',
                ];
            })->values()->all();
    }
}
