<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\SalarySheet;
use App\Rules\AccessibleCompany;
use App\Services\Attendance\WorkCalendar;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The site attendance app: a site manager marks the day's attendance of
 * their site's employees from their phone (installed to the home screen).
 * Each day is saved as on the Form 16 sheet (AttendanceDay: P, A, WO, PH,
 * H, EL, the day's overtime and whether a holiday was worked) with who
 * marked it, so the payroll reads it with no sheet in between.
 *
 * Today and the last few days can be marked; nothing in a month whose
 * salary is approved.
 */
class SiteAttendanceController extends Controller
{
    /** Days back a site manager may still mark or correct. */
    public const DAYS_BACK = 3;

    /** The codes on the app, in order: the sheet's codes a site marks. */
    public const CODES = ['P' => 'Present', 'A' => 'Absent', 'WO' => 'Week off', 'PH' => 'Holiday', 'H' => 'Half day', 'EL' => 'Leave', 'CO' => 'Comp off'];

    public function index(Request $request, WorkCalendar $calendar): View
    {
        $companies = Company::orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name']);
        $company = $companies->firstWhere('uuid', $request->query('company')) ?? $companies->first();
        $today = CarbonImmutable::today();
        $date = $this->date($request->query('date')) ?? $today;

        $employees = $company ? $this->employees($company, $date, $calendar) : collect();
        $marks = $company
            ? AttendanceDay::where('company_id', $company->id)->whereDate('work_date', $date)->with('marker:id,name')->get()->keyBy('employee_id')
            : collect();

        return view('site.attendance', [
            'companies' => $companies,
            'company' => $company,
            'date' => $date,
            'dates' => collect(range(0, self::DAYS_BACK))->map(fn ($back) => $today->subDays($back)),
            'employees' => $employees,
            'marks' => $marks,
            'weeklyOff' => $employees->mapWithKeys(fn (Employee $e) => [$e->id => $calendar->isWeeklyOff($e, $date)]),
            'holiday' => $company ? $calendar->holidays($company->id, $date, $date)->get($date->toDateString())?->name : null,
            'locked' => $company && $this->approved($company, $date),
        ]);
    }

    public function store(Request $request, WorkCalendar $calendar): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'marks' => ['array'],
            // The app's codes, or a sheet's (SL, 2PH…) left as it was.
            'marks.*.code' => ['nullable', Rule::in(array_keys(AttendanceDay::CODES))],
            'marks.*.ot' => ['nullable', 'numeric', 'between:0,24'],
            'marks.*.holiday_worked' => ['nullable', 'boolean'],
        ], [], ['marks.*.ot' => 'overtime hours', 'marks.*.code' => 'attendance']);

        $company = Company::findOrFail($data['company_id']);
        $date = $this->date($data['date']);
        if (! $date) {
            throw ValidationException::withMessages(['date' => trans_choice('Attendance can be marked for today and the last :count day only. Ask the office to change an older day.|Attendance can be marked for today and the last :count days only. Ask the office to change an older day.', self::DAYS_BACK)]);
        }
        if ($this->approved($company, $date)) {
            throw ValidationException::withMessages(['date' => __('The salary for :month is approved, so its attendance can no longer be changed.', ['month' => $date->format('F Y')])]);
        }

        $employees = $this->employees($company, $date, $calendar)->keyBy('uuid');
        $existing = AttendanceDay::where('company_id', $company->id)->whereDate('work_date', $date)->get()->keyBy('employee_id');
        $marked = 0;
        $cleared = 0;

        foreach ($data['marks'] ?? [] as $uuid => $mark) {
            $employee = $employees->get($uuid);
            if (! $employee) {
                continue; // not (or no longer) on this site that day
            }
            $code = $mark['code'] ?? null;
            $day = $existing->get($employee->id);
            if (! $code) {
                if ($day) {
                    $day->delete();
                    $cleared++;
                }

                continue;
            }

            $worked = in_array($code, ['P', 'H'], true);
            $values = [
                'code' => $code,
                // A holiday worked is a present (or half) day on a holiday.
                'holiday_worked' => $worked && ! empty($mark['holiday_worked']),
                'ot_hours' => $worked ? round((float) ($mark['ot'] ?? 0), 2) : 0.0,
            ];
            if ($day && $day->code === $values['code'] && $day->holiday_worked === $values['holiday_worked'] && (float) $day->ot_hours === $values['ot_hours']) {
                continue; // unchanged: keep who marked it (or the sheet it came from)
            }
            ($day ?? new AttendanceDay(['company_id' => $company->id, 'employee_id' => $employee->id, 'work_date' => $date->toDateString()]))
                ->fill($values + ['marked_by' => $request->user()->id, 'file_name' => null])->save();
            $marked++;
        }

        if ($marked || $cleared) {
            Activity::record('updated', description: __('Marked the attendance of :count employee(s) of :company for :date on the site attendance app', ['count' => $marked + $cleared, 'company' => $company->establishment_name, 'date' => $date->format('d M Y')]), companyId: $company->id);
        }

        return redirect()->route('site.attendance', ['company' => $company->uuid, 'date' => $date->toDateString()])
            ->with('status', $marked || $cleared
                ? trans_choice('{1} Saved 1 employee for :date.|[2,*] Saved :count employees for :date.', $marked + $cleared, ['count' => $marked + $cleared, 'date' => $date->format('d M')])
                : __('Nothing changed.'));
    }

    /** The app's manifest, so the page installs to the home screen as an app. */
    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => config('branding.name').' '.__('Site Attendance'),
            'short_name' => __('Attendance'),
            'start_url' => route('site.attendance', absolute: false),
            'scope' => '/site/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#DD2A1B',
            'icons' => [
                ['src' => asset('images/site-app/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset('images/site-app/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png'],
                ['src' => asset('images/site-app/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    /** A date the site may mark (today or up to DAYS_BACK days ago), or null. */
    private function date(?string $value): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = CarbonImmutable::parse($value)->startOfDay();
        $today = CarbonImmutable::today();

        return $date->lte($today) && $date->gte($today->subDays(self::DAYS_BACK)) ? $date : null;
    }

    /** The site's employees on the rolls that day. */
    private function employees(Company $company, CarbonImmutable $date, WorkCalendar $calendar)
    {
        $employees = Employee::where('company_id', $company->id)->orderBy('employee_code')
            ->get(['id', 'uuid', 'company_id', 'employee_code', 'first_name', 'middle_name', 'last_name', 'date_of_joining', 'separation_date', 'weekly_leave_day'])
            ->filter(fn (Employee $e) => $calendar->isEmployed($e, $date))->values();
        $calendar->preloadRosters($employees, $date, $date);

        return $employees;
    }

    private function approved(Company $company, CarbonImmutable $date): bool
    {
        return SalarySheet::where('company_id', $company->id)->whereDate('month', $date->startOfMonth())->where('status', 'approved')->exists();
    }
}
