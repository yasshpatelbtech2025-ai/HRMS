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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\Common\Helper\CellHelper;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Import attendance": the client's Form 16 attendance sheet, one sheet per
 * month (see AttendanceSheet), for one company's employees. Each month on
 * the sheet replaces what an earlier import marked for those employees in
 * that month. Nothing is saved unless every row is valid.
 */
class AttendanceImportController extends Controller
{
    /**
     * The Form 16 attendance sheet for a month, laid out as GHCL's: the title
     * rows, the heading row with a column per date and the sheet's totals
     * (EL balance, present days, payable days, OT…, as its formulas), the
     * weekdays, then Day, PH(P) and OT rows for each of the company's
     * employees (or an example one).
     */
    public function template(Request $request): StreamedResponse
    {
        $month = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m', (string) $request->query('month')), null, false) ?? CarbonImmutable::today()->startOfMonth();
        $company = $request->filled('company') ? Company::where('uuid', (string) $request->query('company'))->first() : null; // only the user's companies
        // The pay cycle picked in the import window, else the company's for the month: the calendar month, or e.g. 26th–25th ending in the month.
        $cycle = $request->integer('cycle');
        [$cycleFrom, $cycleTo] = $cycle >= 1 && $cycle <= \App\Support\PayCycle::LAST_START
            ? \App\Support\PayCycle::rangeFor($cycle, $month)
            : \App\Support\PayCycle::range($company?->id, $month);
        $employees = $company
            ? Employee::where('company_id', $company->id)->with('position')
                ->where(fn ($q) => $q->whereNull('date_of_joining')->orWhereDate('date_of_joining', '<=', $cycleTo))
                ->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>=', $cycleFrom))
                ->orderBy('employee_code')->get()
                ->map(fn (Employee $e) => [$e->full_name, $e->position?->name, $e->employee_code, $e->date_of_joining, []])
            : collect([['Employee name', 'Operator', 'EMP0001', null, ['P', 'P', 'WO', 'EL', 'CO']]]);

        $dates = collect(range(0, (int) round($cycleFrom->diffInDays($cycleTo))))->map(fn ($day) => $cycleFrom->addDays($day));
        $first = 6; // dates from column G
        $column = fn (int $i) => CellHelper::getColumnLettersFromColumnIndex($i);
        [$from, $to] = [$column($first), $column($first + $dates->count() - 1)];
        $totals = ['Opening EL Balance', 'leave', 'EL', 'EL Applied', 'Closing Balance EL ', 'PRESENT DAY', 'PH', 'WEEK OFF', 'ABSENT', 'Total Days', 'Payable Days', 'TOTAL OT'];
        $at = fn (string $heading) => $column($first + $dates->count() + array_search($heading, $totals, true));

        $bold = (new Style)->withFontBold(true);
        $heading = $bold->withCellAlignment(CellAlignment::CENTER)->withShouldWrapText(true);
        $date = $heading->withFormat('dd-mm-yyyy');
        $establishment = $company ? collect([$company->establishment_name, $company->address_line_1, $company->address_line_2])->filter()->implode(', ') : '';

        return response()->streamDownload(function () use ($month, $company, $employees, $dates, $first, $from, $to, $totals, $at, $bold, $heading, $date, $establishment) {
            $writer = SheetImport::writer(function (WriterOptions $options) use ($first, $dates, $totals) {
                $options->setColumnWidth(6, 1);
                $options->setColumnWidth(26, 2);
                $options->setColumnWidth(14, 3, 4, 5);
                $options->setColumnWidthForRange(11, $first + 1, $first + $dates->count());
                $options->setColumnWidthForRange(10, $first + $dates->count() + 1, $first + $dates->count() + count($totals));
            });
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName($month->format('M y'));

            foreach ([
                'Form 16 Attendence Sheet',
                'Name and address of Contractor : '.'Srympex Staffing Pvt. Ltd, 208, 209 7X The Business Hub, College Rd, Bharuch, Gujarat 392001',
                'Name and address of establishment in/under which contract is carried on : '.$establishment,
                'Nature and location of work : ',
                'Name and address of Principal Employer : ',
                'For the month of - '.$month->format('F Y'),
                'Contractor\'s Name:- Srympex Staffing Pvt Ltd',
            ] as $i => $title) {
                $writer->addRow(new Row([Cell::fromValue($title, $i === 0 ? $bold : null)]));
            }

            $writer->addRow(new Row([
                ...array_map(fn ($h) => Cell::fromValue($h, $heading), ['Sr. No.', 'Employee Name ', ' Designation', 'EMP Code', 'DOJ', '']),
                ...$dates->map(fn (CarbonImmutable $d) => Cell::fromValue($d, $date))->all(),
                ...array_map(fn ($h) => Cell::fromValue($h, $heading), $totals),
            ]));
            $writer->addRow(new Row(array_map(fn ($v) => Cell::fromValue($v, $heading), ['', '', '', '', '', 'Days', ...$dates->map->format('D')->all()])));

            $row = 10; // the first employee's Day row
            foreach ($employees->values() as $i => [$name, $designation, $code, $joined, $example]) {
                $range = "{$from}{$row}:{$to}{$row}";
                $count = fn (string $mark) => "COUNTIF({$range},\"{$mark}\")";
                $cell = fn (string $heading) => $at($heading).$row;
                $writer->addRow(Row::fromValues([
                    $i + 1, $name, (string) $designation, $code, $joined ? $joined->format('d-m-Y') : '', 'Day',
                    ...array_replace(array_fill(0, $dates->count(), ''), $example),
                    '',
                    '='.$count('EL'),
                    '=('.$cell('PRESENT DAY').'*0.05)+'.$cell('Opening EL Balance'),
                    '='.$count('EL'),
                    '='.$cell('EL').'-'.$cell('EL Applied'),
                    '='.$count('P').'+'.$count('H').'/2+'.$count('SL').'+'.$count('PL'),
                    '='.$count('PH').'+'.$count('2PH').'*2',
                    '='.$count('WO'),
                    '='.$count('A'),
                    "=COUNTA({$range})",
                    '='.$cell('PRESENT DAY').'+'.$cell('EL Applied').'+'.$cell('PH').'+'.$count('CO'),
                    '=SUM('.$from.($row + 2).':'.$to.($row + 2).')',
                ]));
                $writer->addRow(Row::fromValues(['', '', '', '', '', 'PH(P)']));
                $writer->addRow(Row::fromValues(['', '', '', '', '', 'OT']));
                $row += 3;
            }

            $writer->close();
        }, $company ? 'form-16-attendance-'.Str::slug($company->establishment_name).'-'.$month->format('Y-m').'.xlsx' : 'attendance-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            // For a sheet with day numbers 1–31 that does not say its month (TOESL's register with a blank wages period).
            'month' => ['nullable', 'date_format:Y-m'],
            // The pay cycle of the sheet; the months imported, and those after them, keep it for the salary and the rest.
            'cycle_start_day' => ['nullable', 'integer', 'between:1,'.\App\Support\PayCycle::LAST_START],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')], ['cycle_start_day' => 'pay cycle']);

        $company = Company::findOrFail($request->integer('company_id'));
        // Not sent: the company's cycle as it is now.
        $cycle = $request->filled('cycle_start_day') ? $request->integer('cycle_start_day') : \App\Support\PayCycle::startDay($company->id);
        $file = $request->file('file');
        ['sheets' => $sheets, 'errors' => $errors] = AttendanceSheet::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx',
            $request->filled('month') ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month')) : null,
            // The pay cycle picked: sheets of e.g. 26th–25th or 23rd–22nd.
            $cycle);

        if ($sheets === [] && $errors === []) {
            return back()->withErrors(['file' => __('The file has no attendance. Each month\'s sheet needs a heading row with "EMP Code" (or "Name") and a column for each date, then a "Day" row per employee.')]);
        }

        $employees = Employee::where('company_id', $company->id)->get();
        $byCode = $employees->keyBy(fn (Employee $e) => mb_strtolower($e->employee_code));
        // Excel drops leading zeros: "7" is "0007".
        $byNumber = $employees->filter(fn (Employee $e) => ctype_digit((string) $e->employee_code))->keyBy(fn (Employee $e) => ltrim($e->employee_code, '0'));
        $byUan = $employees->filter(fn (Employee $e) => preg_match('/^\d{12}$/', (string) $e->uan_code) && $e->uan_code !== '000000000000')->keyBy('uan_code');
        $today = CarbonImmutable::today()->toDateString();

        $missing = []; // rows of people not in the company
        $skipped = []; // code => code and name, of those people
        foreach ($sheets as $i => $sheet) {
            $matched = []; // employee id => the name on the sheet
            foreach ($sheet['employees'] as $code => $marks) {
                if (($marks['by'] ?? $sheet['by']) === 'name') {
                    // A UAN written with the name (TOESL: "NAGENDRA YADAV  UAN No - 101197763869") is the surest match.
                    $uanMatch = preg_match('/(?<!\d)(\d{12})(?!\d)/', $code, $uan) ? $byUan->get($uan[1]) : null;
                    $named = $uanMatch ? collect([$uanMatch]) : self::named($employees, self::withoutUan($code));
                    $employee = $named->count() === 1 ? $named->first() : null;
                    $other = $employee ? ($matched[$employee->id] ?? null) : null;
                    if (! $employee || $other !== null) {
                        $errors[] = match (true) {
                            $named->isEmpty() => __(':sheet row :row: no employee named ":name" in :company. Add an "EMP Code" column.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'name' => $code, 'company' => $company->establishment_name]),
                            $other !== null => __(':sheet row :row: ":name" and ":other" are both :employee. Add an "EMP Code" column.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'name' => $code, 'other' => $other, 'employee' => $employee->full_name]),
                            default => __(':sheet row :row: ":name" could be :employees. Add an "EMP Code" column.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'name' => $code, 'employees' => $named->map(fn (Employee $e) => $e->full_name.' ('.$e->employee_code.')')->implode(', ')]),
                        };

                        continue;
                    }
                    $matched[$employee->id] = $code;
                } else {
                    $employee = $byCode->get(mb_strtolower($code)) ?? (ctype_digit($code) ? $byNumber->get(ltrim($code, '0')) : null);
                    // TOESL's ID column has their gate pass no (PP…), not our code: the UAN written with the name, or the name.
                    if (! $employee && filled($marks['name'] ?? null)) {
                        $employee = preg_match('/(?<!\d)(\d{12})(?!\d)/', $marks['name'], $uan) ? $byUan->get($uan[1]) : null;
                        $named = $employee ? collect() : self::named($employees, self::withoutUan($marks['name']));
                        $employee ??= $named->count() === 1 ? $named->first() : null;
                    }
                }
                if (! $employee) {
                    // Someone not in the company (e.g. left before the sheet was made): the others are still imported.
                    $missing[] = __(':sheet row :row: no employee with code ":code" in :company.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'code' => $code, 'company' => $company->establishment_name]);
                    $skipped[$code] ??= trim($code.' '.(filled($marks['name'] ?? null) ? self::withoutUan($marks['name']) : ''));
                    unset($sheets[$i]['employees'][$code]);

                    continue;
                }
                $filled = array_keys($marks['days'] + $marks['holidays'] + $marks['ot']);
                if ($filled && max($filled) > $today) {
                    $errors[] = __(':sheet row :row: attendance is marked for :date, which is in the future.', ['sheet' => $sheet['name'], 'row' => $marks['row'], 'date' => CarbonImmutable::parse(max($filled))->format('d M Y')]);
                }
                $sheets[$i]['employees'][$code]['employee'] = $employee;
            }
        }

        // Other mistakes stop the import; then the people not found are listed with them.
        if ($errors || collect($sheets)->every(fn ($sheet) => $sheet['employees'] === [])) {
            return back()->with('import_errors', [...$errors, ...$missing]);
        }
        $sheets = array_values(array_filter($sheets, fn ($sheet) => $sheet['employees'] !== []));

        // The salary month of each sheet: the month its cycle ends in.
        $salaryMonths = collect($sheets)->map(fn ($sheet) => \App\Support\PayCycle::monthFor($cycle, CarbonImmutable::parse(max($sheet['dates']))))
            ->unique(fn (CarbonImmutable $m) => $m->format('Y-m'))->sortBy(fn (CarbonImmutable $m) => $m->format('Y-m'))->values();

        // A change of cycle from the month before (when its salary was made) leaves days out of both months, or puts them in both.
        $notes = [];
        $first = $salaryMonths->first();
        $before = \App\Support\PayCycle::range($company->id, $first->subMonthNoOverflow())[1];
        $from = \App\Support\PayCycle::rangeFor($cycle, $first)[0];
        if (! \App\Models\Payslip::where('company_id', $company->id)->whereDate('month', $first->subMonthNoOverflow()->toDateString())->exists()) {
            // Nothing paid for the month before: nothing to warn about.
        } elseif ($from->gt($before->addDay())) {
            $notes[] = __('The cycle changed: :from – :to falls in neither :before nor :month.', ['from' => $before->addDay()->format('d M'), 'to' => $from->subDay()->format('d M Y'), 'before' => $first->subMonthNoOverflow()->format('F'), 'month' => $first->format('F')]);
        } elseif ($from->lte($before)) {
            $notes[] = __('The cycle changed: :from – :to is in both :before and :month; check it is not paid twice.', ['from' => $from->format('d M'), 'to' => $before->format('d M Y'), 'before' => $first->subMonthNoOverflow()->format('F'), 'month' => $first->format('F')]);
        }

        $people = [];
        $days = 0;
        DB::transaction(function () use ($sheets, $company, $file, $cycle, $salaryMonths, $request, &$people, &$days) {
            // The months imported run on the cycle picked, and so do the months after them until another is picked.
            foreach ($salaryMonths as $salaryMonth) {
                \App\Support\PayCycle::choose($company->id, $salaryMonth, $cycle, $request->user()?->id);
            }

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

        $months = $salaryMonths->map->format('F Y')->implode(', ');
        $cycleName = \App\Support\PayCycle::options()[$cycle];
        Activity::record('bulk', description: __('Imported the attendance of :count employee(s) of :company for :months (pay cycle :cycle) from :file', ['count' => count($people), 'company' => $company->establishment_name, 'months' => $months, 'cycle' => $cycleName, 'file' => $file->getClientOriginalName()]), companyId: $company->id);

        // Show the latest month imported.
        $latest = $salaryMonths->last();

        return redirect()->route('attendance.index', ['company' => $company->uuid, 'year' => $latest->year, 'month' => $latest->month])
            ->with('import_skipped', array_values($skipped))
            ->with('status', trim(trans_choice('{1} Attendance imported for 1 employee (:days days) for :months.|[2,*] Attendance imported for :count employees (:days days) for :months.', count($people), ['count' => count($people), 'days' => $days, 'months' => $months])
                .($cycle > 1 ? ' '.__('Pay cycle: :cycle.', ['cycle' => $cycleName]) : '').' '.implode(' ', $notes)));
    }

    /**
     * The employees a name on a sheet without codes can be: the same name, or the same first and last
     * name where the sheet leaves out the middle one ("Nagendra Yadav" is Nagendra Kumar Yadav) and
     * one spelling of the first name starts the other ("Aditya Patel" is Adity Kiranbhai Patel).
     */
    /** A name as TOESL writes it, without the "UAN No - 1012…" after it. */
    private static function withoutUan(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/UAN\s*(No)?[\s.:-]*\d*/i', '', $name)));
    }

    private static function named(Collection $employees, string $name): Collection
    {
        $words = fn (string $text) => preg_split('/\s+/', trim(preg_replace('/[^a-z]+/', ' ', mb_strtolower($text))), -1, PREG_SPLIT_NO_EMPTY);
        $sheet = $words($name);
        $exact = $employees->filter(fn (Employee $e) => $words($e->full_name) === $sheet);
        if ($exact->isNotEmpty() || count($sheet) < 2) {
            return $exact->values();
        }

        return $employees->filter(function (Employee $e) use ($words, $sheet) {
            $theirs = $words($e->full_name);
            [$first, $last] = [$sheet[0], end($sheet)];

            return count($theirs) >= 2 && end($theirs) === $last
                && min(strlen($first), strlen($theirs[0])) >= 3 && (str_starts_with($first, $theirs[0]) || str_starts_with($theirs[0], $first));
        })->values();
    }
}
