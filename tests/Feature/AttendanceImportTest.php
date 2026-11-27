<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Services\Attendance\AttendanceSheet;
use App\Services\Attendance\MonthlyAttendance;
use App\Support\SheetImport;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use Tests\TestCase;

class AttendanceImportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $mathew;

    private Employee $mer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-10 12:00:00');
        $this->actingAs(User::factory()->create());
        $this->company = Company::factory()->create(['establishment_name' => 'GHCL - WWSS']);
        $this->mathew = Employee::factory()->create(['company_id' => $this->company->id, 'employee_code' => 'SS1703', 'date_of_joining' => '2026-07-01']);
        $this->mer = Employee::factory()->create(['company_id' => $this->company->id, 'employee_code' => 'SS1704', 'date_of_joining' => '2026-07-01']);
    }

    /**
     * A Form 16 attendance sheet: title rows, the heading row with a column
     * per date, then each employee's rows ([code, label, codes by day]).
     *
     * @param  array<string, array{dates: list<mixed>, rows: list<array{0: string, 1: string, 2: array<int, string|int>}>}>  $sheets
     */
    private function sheet(array $sheets): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $first = true;

        foreach ($sheets as $name => $sheet) {
            ($first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent())->setName($name);
            $first = false;
            $writer->addRow(Row::fromValues(['Form 16 Attendence Sheet']));
            $writer->addRow(Row::fromValues(['For the month of - '.$name]));
            $writer->addRow(Row::fromValues(['Sr. No.', 'Employee Name ', ' Designation', 'EMP Code', 'DOJ', '', ...$sheet['dates'], 'PRESENT DAY', 'Payable Days']));
            $writer->addRow(Row::fromValues(['', '', '', '', '', 'Days', ...array_fill(0, count($sheet['dates']), 'Mon')]));
            foreach ($sheet['rows'] as $i => [$code, $label, $days]) {
                $cells = array_replace(array_fill(0, count($sheet['dates']), ''), $days);
                $writer->addRow(Row::fromValues([$code ? $i + 1 : '', $code ? 'Name' : '', '', $code, '', $label, ...$cells, $code ? 26 : '']));
            }
            // The sheet's totals under the employees.
            $writer->addRow(Row::fromValues(['', '', '', '', '', 'Day', ...array_fill(0, count($sheet['dates']), 17)]));
        }
        $writer->close();

        return new UploadedFile($path, 'Form 16 Attendence sheet GHCL 26-27.xlsx', null, null, true);
    }

    /** @return list<string> */
    private static function days(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return collect(range(1, $first->daysInMonth))->map(fn ($d) => $first->setDay($d)->format('Y-m-d'))->all();
    }

    private function totals(Employee $employee, string $month): array
    {
        $grid = app(MonthlyAttendance::class)->forMonth(collect([$employee->fresh()]), CarbonImmutable::parse($month.'-01'))[$employee->id];

        return array_filter($grid['totals']) + ['days' => $grid['days']];
    }

    public function test_a_plain_ph_row_marks_the_holidays_and_the_day_row_says_who_worked_them(): void
    {
        // Rallis C44 (TOESL), October 2026: the "PH" row marks 2 and 20 Oct for everyone; Mathew worked 2 Oct (P), Mer had both off (PH).
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet([
            'Oct 26' => ['dates' => self::days('2026-10'), 'rows' => [
                ['SS1703', 'Day', [0 => 'P', 1 => 'P', 2 => 'P', 19 => 'PH']],
                ['', 'PH', [1 => 'PH', 19 => 'PH']],
                ['', 'OT', []],
                ['SS1704', 'Day', [0 => 'P', 1 => 'PH', 19 => 'PH']],
                ['', 'PH', [1 => 'PH', 19 => 'PH']],
                ['', 'OT', []],
            ]],
        ])])->assertSessionHasNoErrors();

        $mathew = $this->totals($this->mathew, '2026-10');
        $this->assertSame(['P', true], [$mathew['days']['2026-10-02']['status'], $mathew['days']['2026-10-02']['offDayWork']], 'P on a holiday: worked');
        $this->assertSame(['PH', false], [$mathew['days']['2026-10-20']['status'], $mathew['days']['2026-10-20']['offDayWork']], 'PH: the holiday off');
        $mer = $this->totals($this->mer, '2026-10');
        $this->assertSame([false, false], [$mer['days']['2026-10-02']['offDayWork'], $mer['days']['2026-10-20']['offDayWork']]);
        $this->assertSame(['PH', 'PH'], [$mer['days']['2026-10-02']['status'], $mer['days']['2026-10-20']['status']]);
    }

    public function test_the_form_16_sheet_marks_each_day_with_overtime_and_holidays_worked(): void
    {
        $this->flushSession();
        $this->get(route('attendance.import.template'))->assertOk()->assertDownload('attendance-template.xlsx');
        $this->get(route('attendance.index'))->assertSee('Import Attendance')->assertSee('Form 16');

        $september = array_map(fn ($date) => CarbonImmutable::parse($date), self::days('2026-09'));
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet([
            // Two rows each (Day, OT); dates as Excel dates.
            'Sep 26' => ['dates' => $september, 'rows' => [
                ['SS1703', 'Day', array_fill(0, 30, 'P')],
                ['', 'OT', [2 => 8, 3 => 4.5, 14 => 'PH']],
                ['SS1704', 'Day', [0 => 'P', 1 => 'h', 2 => 'EL', 3 => 'wo', 4 => 'A', 5 => 'PH', 6 => 'SL', 7 => 'PL', 8 => 'L']],
                ['', 'OT', []],
            ]],
            // Three rows each (Day, PH(P), OT); dates as text.
            'Oct 26' => ['dates' => self::days('2026-10'), 'rows' => [
                ['SS1703', 'Day', [0 => 'P', 1 => 'P', 2 => 'WO', 3 => 'EL']],
                ['', 'PH(P)', [1 => 'PH']],
                ['', 'OT', [1 => 8, 4 => 2]],
                ['SS1704', 'Day', [0 => '2PH']],
                ['', 'PH(P)', []],
                ['', 'OT', []],
            ]],
        ])])->assertRedirect(route('attendance.index', ['company' => $this->company->uuid, 'year' => 2026, 'month' => 10]))
            ->assertSessionHas('status', 'Attendance imported for 2 employees (45 days) for September 2026, October 2026.');

        $september = $this->totals($this->mathew, '2026-09');
        // The holiday worked is paid as worked (status P) but counted under PH, as on the sheet's totals.
        $this->assertSame([29.0, 1.0], [$september['P'], $september['PH']]);
        $this->assertSame(12.5, $september['ot']);
        $this->assertSame(['P', true, true], [$september['days']['2026-09-15']['status'], $september['days']['2026-09-15']['offDayWork'], $september['days']['2026-09-15']['workedHoliday']], 'PH in the OT row is a holiday worked');

        $mer = $this->totals($this->mer, '2026-09');
        $this->assertSame(['P', 'HD', 'LEAVE', 'WO', 'A', 'PH', 'LEAVE', 'LEAVE', 'LEAVE'], array_column(array_slice($mer['days'], 0, 9), 'status'));
        $this->assertSame(['EL', true], [$mer['days']['2026-09-03']['leave'], $mer['days']['2026-09-03']['leavePaid']]);
        $this->assertSame(['A', null], [$mer['days']['2026-09-10']['status'], $mer['days']['2026-09-10']['mark']], 'a day the sheet leaves blank is worked out as before');

        // A holiday worked (PH(P)) is a present day on a holiday, with its overtime.
        $october = $this->totals($this->mathew, '2026-10');
        $this->assertSame(['P', 'P', 'WO', 'LEAVE', 'P'], array_column(array_slice($october['days'], 0, 5), 'status'));
        $this->assertSame(10.0, $october['ot']);
        $this->assertSame(['P', 'Holiday', 8.0, true], [$october['days']['2026-10-02']['status'], $october['days']['2026-10-02']['holiday'], $october['days']['2026-10-02']['ot'], $october['days']['2026-10-02']['offDayWork']]);
        $this->assertSame(['P', 2.0], [$october['days']['2026-10-05']['status'], $october['days']['2026-10-05']['ot']], 'overtime on a day with no code is a present day');
        $this->assertTrue($this->totals($this->mer, '2026-10')['days']['2026-10-01']['offDayWork']);

        $this->get(route('attendance.index', ['company' => $this->company->uuid, 'year' => 2026, 'month' => 10]))->assertOk()->assertSee('Sheet: EL')
            ->assertSee('Worked: paid PH present wages');

        // Importing a month again replaces it.
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet([
            'Oct 26' => ['dates' => self::days('2026-10'), 'rows' => [['SS1703', 'Day', [0 => 'A']], ['', 'OT', []]]],
        ])])->assertSessionHas('status', 'Attendance imported for 1 employee (1 days) for October 2026.');
        $this->assertSame(['A'], AttendanceDay::where('employee_id', $this->mathew->id)->whereMonth('work_date', 10)->pluck('code')->all());
        $this->assertSame(30, AttendanceDay::where('employee_id', $this->mathew->id)->whereMonth('work_date', 9)->count(), 'other months are kept');
        $this->assertSame(1, AttendanceDay::where('employee_id', $this->mer->id)->whereMonth('work_date', 10)->count(), 'employees not on the sheet are kept');

        // Clearing a day on the grid clears what the sheet marked.
        $this->post(route('attendance.monthly.reset'), ['employee' => $this->mathew->uuid, 'date' => '2026-10-01'])->assertSessionHas('status');
        $this->assertSame(0, AttendanceDay::where('employee_id', $this->mathew->id)->whereMonth('work_date', 10)->count());
    }

    public function test_the_template_is_the_form_16_sheet_with_the_companys_employees(): void
    {
        $content = $this->get(route('attendance.import.template', ['company' => $this->company->uuid, 'month' => '2026-10']))
            ->assertOk()->assertDownload('form-16-attendance-ghcl-wwss-2026-10.xlsx')->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'template').'.xlsx';
        file_put_contents($path, $content);

        $reader = SheetImport::reader();
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Oct 26', $sheet->getName());
            foreach ($sheet->getRowIterator() as $number => $row) {
                $rows[$number] = array_map(fn ($cell) => $cell->getValue(), $row->cells);
            }
        }
        $reader->close();

        $this->assertSame('Form 16 Attendence Sheet', $rows[1][0]);
        $this->assertStringContainsString('GHCL - WWSS', $rows[3][0]);
        $this->assertSame('For the month of - October 2026', $rows[6][0]);
        $this->assertSame(['Sr. No.', 'Employee Name ', ' Designation', 'EMP Code', 'DOJ'], array_slice($rows[8], 0, 5));
        $this->assertSame('2026-10-01', $rows[8][6]->format('Y-m-d'));
        $this->assertSame('2026-10-31', $rows[8][36]->format('Y-m-d'));
        $this->assertSame(['Opening EL Balance', 'leave', 'EL', 'EL Applied', 'Closing Balance EL ', 'PRESENT DAY', 'PH', 'WEEK OFF', 'ABSENT', 'Total Days', 'Payable Days', 'TOTAL OT'], array_slice($rows[8], 37));
        $this->assertSame(['Days', 'Thu', 'Fri'], array_slice($rows[9], 5, 3));

        // Day, PH(P) and OT rows per employee, with the sheet's formulas.
        $this->assertSame([1, 'SS1703', 'Day'], [$rows[10][0], $rows[10][3], $rows[10][5]]);
        $this->assertSame(['PH(P)', 'OT'], [$rows[11][5], $rows[12][5]]);
        $this->assertSame([2, 'SS1704', 'Day'], [$rows[13][0], $rows[13][3], $rows[13][5]]);
        $this->assertSame('=COUNTIF(G10:AK10,"P")+COUNTIF(G10:AK10,"H")/2+COUNTIF(G10:AK10,"SL")+COUNTIF(G10:AK10,"PL")', $rows[10][42]);
        $this->assertSame('=AQ10+AO10+AR10+COUNTIF(G10:AK10,"CO")', $rows[10][47], 'payable days: present + EL applied + PH + comp offs');
        $this->assertSame('=SUM(G12:AK12)', $rows[10][48]);

        // It reads back as the two employees, nothing marked yet.
        $read = AttendanceSheet::read($path, 'xlsx');
        $this->assertSame([], $read['errors']);
        $this->assertSame(['SS1703', 'SS1704'], array_keys($read['sheets'][0]['employees']));

        // Without a company: an example employee for this month.
        $this->flushSession();
        $this->get(route('attendance.import.template'))->assertOk()->assertDownload('attendance-template.xlsx');
    }

    public function test_a_sheet_without_codes_is_read_by_name_with_the_days_numbered(): void
    {
        // Asian Paints: names, not codes; the dates are 1–31 of the month in the title; holidays worked on a "PH OT" row.
        $company = Company::factory()->create(['establishment_name' => 'Asian Paints - WWSS']);
        $nagendra = Employee::factory()->for($company)->create(['employee_code' => 'SS1883', 'first_name' => 'Nagendra', 'middle_name' => 'kumar', 'last_name' => 'yadav']);
        $aditya = Employee::factory()->for($company)->create(['employee_code' => 'SS1886', 'first_name' => 'Adity', 'middle_name' => 'Kiranbhai', 'last_name' => 'Patel']);

        $path = tempnam(sys_get_temp_dir(), 'attendance').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Oct 26');
        $writer->addRow(Row::fromValues(['ASIAN PAINTS  ATTENDANCE OCTOBER-2026']));
        $writer->addRow(Row::fromValues(["SR \nNO", ' NAME', 'Designation', 'Days', ...range(1, 31), 'Total W.DAY']));
        $writer->addRow(Row::fromValues([1, 'NAGENDRA YADAV', 'OPERATOR', 'Day', 'P', 'P', 'W/O', ...array_fill(0, 28, ''), 3]));
        $writer->addRow(Row::fromValues(['', '', '', 'PH OT', '', 'PH', '', '', 8]));
        $writer->addRow(Row::fromValues(['', '', '', 'OT', '', '', '', 4]));
        $writer->addRow(Row::fromValues([2, 'ADITYA PATEL', 'OPERATOR', 'Day', 'EL', ...array_fill(0, 29, ''), 'P']));
        $writer->addRow(Row::fromValues(['', '', '', '', ...array_fill(0, 31, ''), 4]));
        $writer->close();

        $this->post(route('attendance.import'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'Asian paints Attendence.xlsx', null, null, true)])
            ->assertSessionHas('status', 'Attendance imported for 2 employees (7 days) for October 2026.');

        $marks = fn (Employee $e) => AttendanceDay::where('employee_id', $e->id)->orderBy('work_date')->get()
            ->map(fn ($d) => [$d->work_date->format('d'), $d->code, $d->holiday_worked, (float) $d->ot_hours])->all();
        // Hours in the "PH OT" row are overtime, as in the OT row.
        $this->assertEquals([['01', 'P', false, 0], ['02', 'P', true, 0], ['03', 'WO', false, 0], ['04', 'P', false, 4], ['05', 'P', false, 8]], $marks($nagendra));
        $this->assertEquals([['01', 'EL', false, 0], ['31', 'P', false, 0]], $marks($aditya));

        // A name that is no one's, or could be two people, needs codes.
        Employee::factory()->for($company)->create(['employee_code' => 'SS1887', 'first_name' => 'Aditya', 'last_name' => 'Patel', 'middle_name' => 'R']);
        $this->post(route('attendance.import'), ['company_id' => $company->id, 'file' => new UploadedFile($path, 'Asian paints Attendence.xlsx', null, null, true)])
            ->assertSessionHas('import_errors', ['Oct 26 row 6: "ADITYA PATEL" could be Adity Kiranbhai Patel (SS1886), Aditya R Patel (SS1887). Add an "EMP Code" column.']);
    }

    public function test_nothing_is_saved_when_the_sheet_has_a_mistake(): void
    {
        Employee::factory()->create(['employee_code' => 'SS9999']);

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet([
            'Oct 26' => ['dates' => self::days('2026-10'), 'rows' => [
                ['SS1703', 'Day', [0 => 'P', 4 => 'XX']],
                ['', 'OT', [1 => 'eight']],
                ['SS9999', 'Day', [0 => 'P']],
                ['SS1703', 'Day', [0 => 'P']],
            ]],
            'Nov 26' => ['dates' => self::days('2026-11'), 'rows' => [['SS1704', 'Day', [0 => 'P', 20 => 'P']]]],
        ])])->assertSessionHas('import_errors', [
            'Oct 26 row 5, 05 Oct: "XX" is not an attendance code. Use P, H, A, WO, PH, 2PH, EL, L, SL, PL, CO.',
            'Oct 26 row 6, 02 Oct: overtime "EIGHT" is not a number of hours.',
            'Oct 26 row 8: employee code SS1703 is in the sheet twice.',
            'Nov 26 row 5: attendance is marked for 21 Nov 2026, which is in the future.',
            'Oct 26 row 7: no employee with code "SS9999" in GHCL - WWSS.',
        ]);
        $this->assertSame(0, AttendanceDay::count());

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => UploadedFile::fake()->createWithContent('punches.csv', "Employee Code,Date and Time,Type\nSS1703,2026-10-01 09:00,IN")])
            ->assertSessionHasErrors('file');
    }

    public function test_attendance_import_is_limited_to_the_users_companies(): void
    {
        $mine = Company::factory()->create();
        $this->actingAs(User::factory()->user([$mine])->create());

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet([
            'Oct 26' => ['dates' => self::days('2026-10'), 'rows' => [['SS1703', 'Day', [0 => 'P']]]],
        ])])->assertSessionHasErrors('company_id');
        $this->assertSame(0, AttendanceDay::withoutGlobalScopes()->count());
    }

    /** TOESL's attendance register: headings, then the day numbers 1–31 on the row under them, and two rows per worker (day codes, then OT hours). */
    private function toesl(string $period, array $workers): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'attendance').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Attendance Sheet');
        $writer->addRow(Row::fromValues(['ATTENDANCE REGISTER']));
        $writer->addRow(Row::fromValues(['Name of Establishment :- ', '', '', '', '', '', '', '', '', 'Site Name :- ', ...array_fill(0, 11, ''), 'LIN :-  ', ...array_fill(0, 7, ''), $period]));
        $writer->addRow(Row::fromValues(['Name of Sub Contrator:- ']));
        $writer->addRow(Row::fromValues(['Sr. No.', "Sr. No in Emp. \nReg.", '  Name', 'Employe ID No ', "Relay # or \nset work ", "Place of\n work", 'DATE', ...array_fill(0, 30, ''), 'Total Payable days', 'Total OT Hours', "Sign. of \nReg. Keeper"]));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', ...range(1, 31)]));
        foreach ($workers as $i => [$id, $name, $days, $ot]) {
            $writer->addRow(Row::fromValues([$i + 1, 400 + $i, $name, $id, 'G', 'Plant', ...array_replace(array_fill(0, 31, ''), $days), count($days)]));
            // The second row: Excel's "=A6+1" left in the merged Sr. No. cell, then the overtime.
            // Its cells are date-formatted in TOESL's template, so 3 hours is stored as a date (02-01-1900).
            $date = (new Style)->withFormat('dd-mm-yyyy');
            $writer->addRow(new Row(array_map(fn ($v) => is_int($v) ? Cell::fromValue($v, $date) : Cell::fromValue($v), [$i + 2, '', '', '', '', '', ...array_replace(array_fill(0, 31, ''), $ot), '', array_sum(array_filter($ot, 'is_numeric'))])));
        }
        $writer->addRow(Row::fromValues(['Total ', '', '', '', '', '', ...array_fill(0, 31, ''), 52, 7]));
        $writer->close();

        return new UploadedFile($path, 'TOESL Attendance.xlsx', null, null, true);
    }

    public function test_the_toesl_register_with_two_rows_per_worker(): void
    {
        $this->mathew->update(['first_name' => 'Mathew', 'middle_name' => null, 'last_name' => 'George']);
        $this->mer->update(['first_name' => 'Mer', 'middle_name' => 'Bhavesh', 'last_name' => 'Kumar', 'uan_code' => '101197763869']);
        $nagendra = Employee::factory()->create(['company_id' => $this->company->id, 'employee_code' => 'SS1705', 'first_name' => 'Nagendra', 'middle_name' => null, 'last_name' => 'Yadav']);

        $file = $this->toesl('Wages period from 01-10-2026 To 31-10-2026', [
            // Our employee code in the ID column; the gate pass no with the UAN written with the name; no ID, only the name.
            ['SS1703', 'MATHEW GEORGE', [0 => 'P', 1 => 'P', 2 => 'WO'], [1 => 3]],
            ['PP6900165448', 'MER KUMAR                   UAN No - 101197763869', [0 => 'A', 4 => 'P'], [4 => 'PH']],
            ['', 'NAGENDRA YADAV', [30 => 'EL'], []],
        ]);
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $file])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Attendance imported for 3 employees (6 days) for October 2026.');

        $marks = fn (Employee $e) => AttendanceDay::where('employee_id', $e->id)->orderBy('work_date')->get()
            ->map(fn ($d) => [$d->work_date->format('d'), $d->code, $d->holiday_worked, (float) $d->ot_hours])->all();
        $this->assertEquals([['01', 'P', false, 0], ['02', 'P', false, 3], ['03', 'WO', false, 0]], $marks($this->mathew));
        $this->assertEquals([['01', 'A', false, 0], ['05', 'P', true, 0]], $marks($this->mer));
        $this->assertEquals([['31', 'EL', false, 0]], $marks($nagendra));
    }

    public function test_a_toesl_register_without_its_month_uses_the_one_chosen(): void
    {
        $file = fn () => $this->toesl('Wages period from ----- To -----', [['SS1703', 'X', [0 => 'P'], []]]);

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $file()])
            ->assertSessionHas('import_errors', ['Sheet "Attendance Sheet": the month is not written on the sheet. Fill in "Wages period from" (for example 01-10-2026), or choose the month in the import box.']);
        $this->assertSame(0, AttendanceDay::count());

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'month' => '2026-09', 'file' => $file()])
            ->assertSessionHas('status', 'Attendance imported for 1 employee (1 days) for September 2026.');
        $this->assertSame('2026-09-01', AttendanceDay::sole()->work_date->format('Y-m-d'));

        // A worker who is not in the company: the message says what was tried.
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'month' => '2026-09', 'file' => $this->toesl('', [['PP123', 'RAMESH  UAN No - 999999999999', [0 => 'P'], []]])])
            ->assertSessionHas('import_errors', ['Attendance Sheet row 6: no employee with code "PP123" in GHCL - WWSS.']);
    }

    public function test_the_sscpl_register_with_present_overtime_and_ph_working_rows(): void
    {
        // TOESL at Songwon (SSCPL): three labelled rows per worker; weekly offs written W/Off, half days HD.
        $path = tempnam(sys_get_temp_dir(), 'attendance').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('OCT 2026');
        $writer->addRow(Row::fromValues(['ATTENDANCE REGISTER']));
        $writer->addRow(Row::fromValues(['Name of Establishment :-Thermax Onsite Energy Solutions Limited', ...array_fill(0, 29, ''), 'Wages period from 01 October 2026 To 31 October 2026']));
        $writer->addRow(Row::fromValues(['Sr. No.', "Sr. No in Emp. \nReg.", '  Name', 'Employe ID No ', "Relay # or \nset work ", "Place of\n work", '', 'DATE', ...array_fill(0, 30, ''), 'Total Present days']));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', '', ...range(1, 31), '', 'Weekly off', 'EL']));
        $writer->addRow(Row::fromValues([1, 1, 'Mathew', 'SS1703', '', 'SSCPL', 'Present', 'P', 'W/Off', 'HD', 'EL', 'W/OFF', ...array_fill(0, 26, ''), 3]));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', 'Overtime', 2, '', '', '', '', 3]));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', 'PH Working OT', '', '', '', '', '', 4]));
        $writer->addRow(Row::fromValues([2, 2, 'Mer', 'SS1704', '', 'SSCPL', 'Present', 'A']));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', 'Overtime']));
        $writer->addRow(Row::fromValues(['', '', '', '', '', '', 'PH Working OT', 'PH']));
        $writer->close();

        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => new UploadedFile($path, 'Attendance_SSCPL_TOESL_2026-27.xlsx', null, null, true)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Attendance imported for 2 employees (7 days) for October 2026.');

        $marks = fn (Employee $e) => AttendanceDay::where('employee_id', $e->id)->orderBy('work_date')->get()
            ->map(fn ($d) => [$d->work_date->format('d'), $d->code, $d->holiday_worked, (float) $d->ot_hours])->all();
        // Overtime and PH working hours on the 6th add up (3 + 4).
        $this->assertEquals([['01', 'P', false, 2], ['02', 'WO', false, 0], ['03', 'H', false, 0], ['04', 'EL', false, 0], ['05', 'WO', false, 0], ['06', 'P', false, 7]], $marks($this->mathew));
        $this->assertEquals([['01', 'A', true, 0]], $marks($this->mer));
    }

    public function test_people_no_longer_in_the_company_are_left_out_and_listed(): void
    {
        // Two people on the sheet who left (no longer in the HRMS): the others are imported.
        $file = $this->toesl('Wages period from 01-10-2026 To 31-10-2026', [
            ['SS1703', 'MATHEW GEORGE', [0 => 'P'], []],
            ['SS0877', 'Shubham Subash Tiwari', [0 => 'P'], []],
            ['SS1490', 'Hemantkumar Kishorkumar Patel', [0 => 'P'], []],
        ]);
        $this->followingRedirects()->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $file])->assertOk()
            ->assertSee('Attendance imported for 1 employee (1 days) for October 2026.')
            ->assertSee('2 people on the sheet are not employees of this company')
            ->assertSee('SS0877 Shubham Subash Tiwari')->assertSee('SS1490 Hemantkumar Kishorkumar Patel');
        $this->assertSame([$this->mathew->id], AttendanceDay::pluck('employee_id')->all());
    }
}
