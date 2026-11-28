<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PicksCompany;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Company;
use App\Models\Employee;
use App\Services\Attendance\MonthlyAttendance;
use App\Support\PayCycle;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports: the monthly attendance sheet (in/out times by day), and tabular
 * reports — attendance summary, lateness, attendance log, daily present and
 * employee report, missing details — each viewable, printable and exportable (CSV, Excel, PDF). Each is for
 * one company or all of them (?company=all), with a Company column then.
 */
class ReportController extends Controller
{
    use PicksCompany;

    /** All companies picked: the company column goes first. */
    private bool $all = false;

    public function __construct(private MonthlyAttendance $attendance) {}

    /**
     * Reports › Attendance sheet: each employee's in and out time for every
     * day of the month.
     */
    public function sheet(Request $request): View|Response
    {
        [$companies, $company, $all, $ids] = $this->company($request);
        $month = $this->month($request);
        // The company's pay cycle: the calendar month, or 21st–20th / 26th–25th.
        [$first, $last] = PayCycle::range($company?->id, $month);
        $dates = collect(range(0, (int) round($first->diffInDays($last))))->map(fn ($d) => $first->addDays($d));
        $employees = $this->employedIn($ids, $first, $last);
        $grid = $this->attendance->forMonth($employees, $month);

        if ($format = $request->query('format')) {
            $headings = [...($all ? ['Company'] : []), 'ID', 'Employee Name', 'Time', ...$dates->map->format('d')->all()];
            $rows = $employees->flatMap(fn (Employee $e) => [
                [...$this->co($e), $e->employee_code, $e->full_name, 'In Time', ...array_map(fn ($d) => $d['in']?->format('H:i') ?? ($d['status'] === 'A' ? '' : $d['status']), array_values($grid[$e->id]['days']))],
                [...($all ? [''] : []), '', '', 'Out Time', ...array_map(fn ($d) => $d['out']?->format('H:i') ?? '', array_values($grid[$e->id]['days']))],
            ]);

            return TableExport::download($format, 'attendance-sheet-'.$month->format('Y-m'), $headings, $rows, 'Monthly attendance sheet — '.$this->label($company).' — '.$month->format('F Y'));
        }

        return view('reports.sheet', compact('companies', 'company', 'all', 'month', 'employees', 'grid', 'dates'));
    }

    /**
     * The tabular reports. Each builds its filters, headings and rows.
     */
    public function show(Request $request, string $report): View|Response
    {
        [$companies, $company, $all, $ids] = $this->company($request);

        $built = match ($report) {
            'attendance' => $this->attendanceSummary($request, $ids),
            'lateness' => $this->lateness($request, $ids),
            'attendance-log' => $this->log($request, $ids),
            'daily-present' => $this->dailyPresent($request, $ids),
            'employees' => $this->employeeReport($request, $ids),
            'missing-details' => $this->missingDetails($request, $ids),
            default => abort(404),
        };

        if ($format = $request->query('format')) {
            return TableExport::download($format, $report.'-'.now()->format('Ymd'), $all ? ['Company', ...$built['headings']] : $built['headings'], $built['rows'], $built['title'].' — '.$this->label($company).' — '.$built['period']);
        }

        if ($all) {
            $built['headings'] = ['Company', ...$built['headings']];
        }

        return view('reports.table', ['companies' => $companies, 'company' => $company, 'all' => $all, 'report' => $report] + $built);
    }

    /**
     * Reports › Attendance report: per employee, the day counts, hours and
     * overtime over a date range.
     */
    private function attendanceSummary(Request $request, array $ids): array
    {
        [$from, $to] = $this->range($request);
        $employees = $this->employedIn($ids, $from, $to);
        $data = $this->attendance->forRange($employees, $from, $to);

        return [
            'title' => __('Attendance report'),
            'filters' => ['range'],
            'period' => $from->toDateString().' – '.$to->toDateString(),
            'headings' => ['Employee id', 'Employee name', 'Department', 'Present', 'Half day', 'LOP', 'Week off', 'Holiday', 'Leave', 'COFF', 'Worked hours', 'OT hours'],
            'rows' => $employees->map(function (Employee $e) use ($data) {
                $t = $data[$e->id]['totals'];

                return [...$this->co($e), $e->employee_code, $e->full_name, $e->subDepartment?->name, $t['P'], $t['HD'], $t['A'], $t['WO'], $t['PH'], $t['LEAVE'], $t['COFF'], round($t['hours'], 2), round($t['ot'], 2)];
            })->all(),
        ];
    }

    /**
     * Reports › Lateness closing attendance report: arrivals after the shift
     * start (beyond the company's punch buffer) and departures before the end.
     */
    private function lateness(Request $request, array $ids): array
    {
        $month = $this->month($request);
        // Each company's punch buffer (Settings › Attendance).
        $buffers = AttendanceSetting::whereIn('company_id', $ids)->pluck('punch_buffer_minutes', 'company_id');
        $employees = $this->employedIn($ids, ...PayCycle::range(count($ids) === 1 ? $ids[0] : null, $month));
        $data = $this->attendance->forMonth($employees, $month);
        $rows = [];

        foreach ($employees as $employee) {
            $buffer = (int) ($buffers[$employee->company_id] ?? 0);
            foreach ($data[$employee->id]['days'] as $date => $day) {
                $timing = $employee->shift?->timings[$day['code'] ?? ''] ?? null;
                if (! $timing || ! $day['in']) {
                    continue;
                }

                $start = CarbonImmutable::parse("{$date} {$timing['start']}");
                $end = CarbonImmutable::parse("{$date} {$timing['end']}");
                if ($end->lte($start)) {
                    $end = $end->addDay();
                }
                $late = $day['in']->gt($start->addMinutes($buffer)) ? (int) $start->diffInMinutes($day['in']) : 0;
                $early = $day['out'] && $day['out']->lt($end) ? (int) $day['out']->diffInMinutes($end) : 0;

                if ($late || $early) {
                    $rows[] = [...$this->co($employee), $employee->employee_code, $employee->full_name, $date, $day['code'], $timing['start'].'–'.$timing['end'],
                        $day['in']->format('H:i'), $day['out']?->format('H:i'), $late, $early, $day['status']];
                }
            }
        }

        return [
            'title' => __('Lateness closing attendance report'),
            'filters' => ['month'],
            'period' => $month->format('F Y'),
            'note' => count($ids) === 1
                ? __('Late = in after the shift start plus the :minutes-minute punch buffer (Settings › Attendance). Early = out before the shift end.', ['minutes' => (int) ($buffers[$ids[0]] ?? 0)])
                : __('Late = in after the shift start plus the company punch buffer (Settings › Attendance). Early = out before the shift end.'),
            'headings' => ['Employee id', 'Employee name', 'Date', 'Shift', 'Shift time', 'In time', 'Out time', 'Late by (min)', 'Left early by (min)', 'Status'],
            'rows' => $rows,
        ];
    }

    /**
     * Reports › Attendance log: every punch in the date range, in order.
     */
    private function log(Request $request, array $ids): array
    {
        [$from, $to] = $this->range($request);

        $punches = $ids ? Attendance::whereIn('company_id', $ids)
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->whereHas('employee')->with(['employee.company', 'shift'])->orderBy('punched_at')->get() : collect();

        return [
            'title' => __('Attendance log'),
            'filters' => ['range'],
            'period' => $from->toDateString().' – '.$to->toDateString(),
            'headings' => ['Employee id', 'Employee name', 'Date', 'Time', 'Type', 'Source', 'Device', 'Shift', 'Actual shift', 'Missing', 'Locked'],
            'rows' => $punches->map(fn (Attendance $p) => [
                ...$this->co($p->employee), $p->employee->employee_code, $p->employee->full_name, $p->work_date->toDateString(), $p->punched_at->format('Y-m-d H:i'),
                $p->isIn() ? 'In' : 'Out', strtoupper($p->source), $p->device, $p->shift?->name, $p->shift_code,
                $p->is_missing ? 'Yes' : '', $p->is_locked ? 'Yes' : '',
            ])->all(),
        ];
    }

    /**
     * Reports › Daily present: who was present on a day, with times.
     */
    private function dailyPresent(Request $request, array $ids): array
    {
        $date = $this->date($request);
        $employees = $this->employedIn($ids, $date, $date);
        $data = $this->attendance->forRange($employees, $date, $date);

        $present = $employees->filter(fn (Employee $e) => in_array($data[$e->id]['days'][$date->toDateString()]['status'], ['P', 'HD'], true));

        return [
            'title' => __('Daily present'),
            'filters' => ['date'],
            'period' => $date->format('d M Y'),
            'note' => __(':present of :total employees present.', ['present' => $present->count(), 'total' => $employees->count()]),
            'headings' => ['Employee id', 'Employee name', 'Department', 'Designation', 'Shift', 'In time', 'Out time', 'Worked hours', 'Status'],
            'rows' => $present->map(function (Employee $e) use ($data, $date) {
                $d = $data[$e->id]['days'][$date->toDateString()];

                return [...$this->co($e), $e->employee_code, $e->full_name, $e->subDepartment?->name, $e->position?->name, $d['code'] ?? $e->shift?->name,
                    $d['in']?->format('H:i'), $d['out']?->format('H:i'), $d['hours'], $d['status'] === 'HD' ? 'Half day' : 'Present'];
            })->values()->all(),
        ];
    }

    /**
     * Reports › Employee report: the company's employees with their main details.
     */
    private function employeeReport(Request $request, array $ids): array
    {
        $status = in_array($request->query('status'), ['current', 'separated', 'all'], true) ? $request->query('status') : 'current';

        $employees = $ids ? Employee::whereIn('company_id', $ids)
            ->when($status === 'current', fn ($q) => $q->current())
            ->when($status === 'separated', fn ($q) => $q->whereNotNull('separation_date')->whereDate('separation_date', '<=', today()))
            ->with(['subDepartment', 'position', 'shift', 'company'])->orderBy('company_id')->orderBy('employee_code')->get() : collect();

        return [
            'title' => __('Employee report'),
            'filters' => ['status'],
            'status' => $status,
            'period' => ucfirst($status),
            'headings' => ['Employee id', 'Employee name', 'Department', 'Designation', 'Gender', 'Date of birth', 'Joining date', 'Mobile no', 'Shift', 'Employee type', 'Status', 'Separation date'],
            'rows' => $employees->map(fn (Employee $e) => [
                ...$this->co($e), $e->employee_code, $e->full_name, $e->subDepartment?->name, $e->position?->name, $e->gender?->label(),
                $e->date_of_birth?->toDateString(), $e->date_of_joining?->toDateString(), $e->phone, $e->shift?->name,
                $e->employment_type?->label(), $e->status->label(), $e->separation_date?->toDateString(),
            ])->all(),
        ];
    }

    /** The details checked by Reports › Missing details: field => heading. */
    public const DETAILS = [
        'email' => 'Email', 'phone' => 'Mobile', 'aadhar_card_no' => 'Aadhaar No', 'pan_card_no' => 'PAN No', 'uan_code' => 'UAN No',
        'ip_number' => 'ESIC No', 'account_number' => 'Bank account', 'ifsc_code' => 'IFSC', 'date_of_birth' => 'Date of birth', 'nominee_name' => 'Nominee',
    ];

    /**
     * Reports › Missing details: current employees without an email, mobile, Aadhaar, PAN, UAN, ESIC no, bank
     * account, IFSC, date of birth or nominee (one detail, or any of them), so they can be filled in.
     */
    private function missingDetails(Request $request, array $ids): array
    {
        $detail = array_key_exists((string) $request->query('detail'), self::DETAILS) ? (string) $request->query('detail') : null;
        $checked = $detail ? [$detail => self::DETAILS[$detail]] : self::DETAILS;
        $blank = fn (Employee $e, string $field) => blank(trim((string) $e->getAttribute($field)));

        $employees = $ids ? Employee::current()->whereIn('company_id', $ids)->with('company')->orderBy('company_id')->orderBy('employee_code')->get()
            ->map(fn (Employee $e) => [$e, collect($checked)->filter(fn ($label, $field) => $blank($e, $field))->values()->all()])
            ->filter(fn ($x) => $x[1] !== [])->values() : collect();

        return [
            'title' => __('Missing details'),
            'filters' => ['detail'],
            'detail' => $detail,
            'period' => $detail ? __('No :detail', ['detail' => __(self::DETAILS[$detail])]) : __('Any detail missing'),
            'note' => __('Current employees with the detail blank. Fill it in on the employee (Employees › Edit).'),
            'headings' => ['Employee id', 'Employee name', 'Mobile no', 'Email', 'Joining date', 'Missing'],
            'rows' => $employees->map(fn ($x) => [
                ...$this->co($x[0]), $x[0]->employee_code, $x[0]->full_name, $x[0]->phone, $x[0]->email, $x[0]->date_of_joining?->format('d-m-Y'),
                implode(', ', array_map(fn ($label) => __($label), $x[1])),
            ])->all(),
        ];
    }

    /** @return array{0: Collection<int, Company>, 1: ?Company, 2: bool, 3: list<int>} */
    private function company(Request $request): array
    {
        $picked = $this->pickCompany($request);
        $this->all = $picked[2];

        return $picked;
    }

    /** @return list<?string> the company name first, when all companies are shown */
    private function co(Employee $employee): array
    {
        return $this->all ? [$employee->company?->establishment_name] : [];
    }

    private function label(?Company $company): string
    {
        return $this->all ? __('All companies') : (string) $company?->establishment_name;
    }

    /** @param  list<int>  $ids */
    private function employedIn(array $ids, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        if (! $ids) {
            return collect();
        }

        return Employee::whereIn('company_id', $ids)
            ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $to))
            ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>', $from))
            ->with(['shift', 'subDepartment', 'position', 'company'])->orderBy('company_id')->orderBy('employee_code')->get();
    }

    private function month(Request $request): CarbonImmutable
    {
        $month = $request->query('month');

        return is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) ? CarbonImmutable::createFromFormat('!Y-m', $month) : CarbonImmutable::today()->startOfMonth();
    }

    private function date(Request $request): CarbonImmutable
    {
        $date = $request->query('date');

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::parse($date) : CarbonImmutable::today();
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable} at most 92 days
     */
    private function range(Request $request): array
    {
        $from = is_string($request->query('from')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('from')) ? CarbonImmutable::parse($request->query('from')) : CarbonImmutable::today()->startOfMonth();
        $to = is_string($request->query('to')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('to')) ? CarbonImmutable::parse($request->query('to')) : CarbonImmutable::today();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to->min($from->addDays(91))];
    }
}
