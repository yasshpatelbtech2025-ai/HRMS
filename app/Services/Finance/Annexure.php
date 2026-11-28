<?php

namespace App\Services\Finance;

use App\Models\Company;
use App\Models\Payslip;
use App\Models\SalarySheet;
use Carbon\CarbonImmutable;

/**
 * The annexures sent with invoices (WWSS Manpower / Guest House Annexure formats):
 *  - manpower: a row per employee (name, present days, CTC, remarks), extra lines such as wage arrears,
 *    Total, Service Charge @ x% on it, and the grand total;
 *  - simple: description and amount lines (e.g. room rent), Service Charge @ x%, Total.
 * A manpower annexure can be filled from the month's salary: present days are those worked plus holidays, paid
 * leave and comp-offs; CTC is the payslip's gross (which has the
 * overtime, PH wages and arrears in it) plus the employer's PF (EPS, EPF, admin & EDLI) and ESIC; for a WWSS
 * company, plus 4% on that (WWSS_ADD).
 */
class Annexure
{
    public const TYPES = ['manpower' => 'Manpower (employee, present days, CTC)', 'simple' => 'Description and amount (guest house, vehicle …)'];

    public const ROW = ['manpower' => ['code' => '', 'name' => '', 'days' => '', 'ctc' => '', 'remarks' => ''], 'simple' => ['description' => '', 'amount' => '']];

    public const EXTRA = ['description' => '', 'amount' => ''];

    /** Employer contributions counted in CTC. */
    private const EMPLOYER = ['employer_eps', 'employer_epf', 'employer_pf_admin', 'employer_esi'];

    /** Percent added to each employee's CTC on a WWSS company's annexure filled from salary. */
    public const WWSS_ADD = 4;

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
        $service = round($total * $v['service_rate'] / 100, 2);

        return [
            'days' => round(collect($v['rows'])->sum(fn ($r) => $num($r['days'] ?? 0)), 2),
            'rows' => $rows, 'extras' => $extras, 'total' => $total, 'service' => $service, 'grand' => round($total + $service, 2),
        ];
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
        $add = self::wwss($company) ? 1 + self::WWSS_ADD / 100 : 1;

        return $sheet->payslips()->with('employee')->get()
            ->sortBy(fn (Payslip $p) => $p->employee?->employee_code)
            ->map(function (Payslip $p) use ($plain, $add) {
                $a = (array) $p->attendance;
                $employer = collect($p->employer ?? [])->whereIn('key', self::EMPLOYER)->sum('amount');

                return [
                    'code' => (string) $p->employee?->employee_code,
                    'name' => (string) $p->employee?->full_name,
                    // Present days as on the annexure: days worked plus holidays, paid leave and comp-offs (not week-offs).
                    'days' => $plain((float) ($a['present'] ?? 0) + (float) ($a['half_days'] ?? 0) / 2 + (float) ($a['holidays'] ?? 0) + (float) ($a['paid_leave'] ?? 0) + (float) ($a['comp_offs'] ?? 0)),
                    'ctc' => $plain(round(((float) $p->gross_earnings + (float) $employer) * $add, 2)),
                    'remarks' => '',
                ];
            })->values()->all();
    }
}
