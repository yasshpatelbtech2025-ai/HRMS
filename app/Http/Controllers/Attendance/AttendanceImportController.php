<?php

namespace App\Http\Controllers\Attendance;

use App\Http\Controllers\Controller;
use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Rules\AccessibleCompany;
use App\Services\Attendance\AttendanceSheet;
use App\Support\Activity;
use App\Support\SheetImport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Import attendance": the client's Form 16 attendance sheet, one sheet per
 * month (see AttendanceSheet), for one company's employees. Each month on
 * the sheet replaces what an earlier import marked for those employees in
 * that month. Nothing is saved unless every row is valid.
 */
class AttendanceImportController extends Controller
{
    public function template(): StreamedResponse
    {
        $month = CarbonImmutable::today()->startOfMonth();
        $dates = collect(range(1, $month->daysInMonth))->map(fn ($day) => $month->setDay($day));
        $day = $dates->map(fn (CarbonImmutable $d) => $d->isSunday() ? 'WO' : 'P')->all();
        $blank = array_fill(0, $dates->count(), '');

        return SheetImport::template('attendance-template.xlsx',
            ['Sr. No.', 'Employee Name', 'Designation', 'EMP Code', 'DOJ', 'Days', ...$dates->map->format('Y-m-d')->all()],
            [
                [1, 'Employee name', 'Operator', 'EMP0001', '', 'Day', ...$day],
                ['', '', '', '', '', 'PH(P)', ...$blank],
                ['', '', '', '', '', 'OT', ...array_replace($blank, [1 => 4])],
            ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $company = Company::findOrFail($request->integer('company_id'));
        $file = $request->file('file');
        ['sheets' => $sheets, 'errors' => $errors] = AttendanceSheet::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx');

        if ($sheets === [] && $errors === []) {
            return back()->withErrors(['file' => __('The file has no attendance. Each month\'s sheet needs a heading row with "EMP Code" and a column for each date, then a "Day" row per employee.')]);
        }

        $employees = Employee::where('company_id', $company->id)->get();
        $byCode = $employees->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code));
        // Excel drops leading zeros: "7" is "0007".
        $byNumber = $employees->filter(fn (Employee $e) => ctype_digit((string) $e->employee_code))->keyBy(fn (Employee $e) => ltrim($e->employee_code, '0'));
        $today = CarbonImmutable::today()->toDateString();

        foreach ($sheets as $i => $sheet) {
            foreach ($sheet['employees'] as $code => $marks) {
                $employee = $byCode->get(mb_strtolower($code)) ?? (ctype_digit($code) ? $byNumber->get(ltrim($code, '0')) : null);
                if (! $employee) {
                    $errors[] = __(':sheet row :row: no employee with code ":code" in :company.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'code' => $code, 'company' => $company->establishment_name]);

                    continue;
                }
                $filled = array_keys($marks['days'] + $marks['holidays'] + $marks['ot']);
                if ($filled && max($filled) > $today) {
                    $errors[] = __(':sheet row :row: attendance is marked for :date, which is in the future.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'date' => CarbonImmutable::parse(max($filled))->format('d M Y')]);
                }
                $sheets[$i]['employees'][$code]['employee'] = $employee;
            }
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }

        $people = [];
        $days = 0;
        DB::transaction(function () use ($sheets, $company, $file, &$people, &$days) {
            foreach ($sheets as $sheet) {
                [$first, $last] = [min($sheet['dates']), max($sheet['dates'])];

                foreach ($sheet['employees'] as $marks) {
                    $employee = $marks['employee'];
                    AttendanceDay::where('employee_id', $employee->id)->whereDate('work_date', '>=', $first)->whereDate('work_date', '<=', $last)->delete();

                    foreach (array_keys($marks['days'] + $marks['holidays'] + $marks['ot']) as $date) {
                        AttendanceDay::create([
                            'company_id' => $company->id, 'employee_id' => $employee->id, 'work_date' => $date,
                            // A holiday worked or overtime on a day with no code: present.
                            'code' => $marks['days'][$date] ?? 'P',
                            'holiday_worked' => isset($marks['holidays'][$date]),
                            'ot_hours' => $marks['ot'][$date] ?? 0,
                            'file_name' => $file->getClientOriginalName(),
                        ]);
                        $days++;
                    }
                    $people[$employee->id] = true;
                }
            }
        });

        $months = collect($sheets)->map(fn ($sheet) => CarbonImmutable::parse(min($sheet['dates']))->format('F Y'))->unique()->implode(', ');
        Activity::record('bulk', description: __('Imported the attendance of :count employee(s) of :company for :months from :file', ['count' => count($people), 'company' => $company->establishment_name, 'months' => $months, 'file' => $file->getClientOriginalName()]), companyId: $company->id);

        // Show the latest month imported.
        $latest = CarbonImmutable::parse(max(array_merge(...array_column($sheets, 'dates'))));

        return redirect()->route('attendance.index', ['company' => $company->uuid, 'year' => $latest->year, 'month' => $latest->month])
            ->with('status', trans_choice('{1} Attendance imported for 1 employee (:days days) for :months.|[2,*] Attendance imported for :count employees (:days days) for :months.', count($people), ['count' => count($people), 'days' => $days, 'months' => $months]));
    }
}
