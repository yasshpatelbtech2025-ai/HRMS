<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\Attendance\MonthlyAttendance;
use App\Support\PayCycle;
use App\Support\SheetImport;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use Tests\TestCase;

/**
 * Configs › Payroll › Pay cycle: a company's attendance month runs 1st–end, 21st–20th or 26th–25th,
 * the cycle belonging to the month it ends in; attendance, its import and the salary follow it.
 */
class PayCycleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-10 12:00:00');
        $this->actingAs(User::factory()->create());
        $this->company = Company::factory()->create(['establishment_name' => 'Kohler - WWSS']);
        PayrollSetting::create(['company_id' => $this->company->id, 'cycle_start_day' => 26, 'salary_basis' => 'monthly']);
        $this->employee = Employee::factory()->create(['company_id' => $this->company->id, 'employee_code' => 'SS1633', 'date_of_joining' => '2026-07-01', 'pay_frequency' => 'monthly']);
    }

    public function test_the_cycles_and_the_month_each_day_belongs_to(): void
    {
        $range = fn (int $start, string $month) => array_map(fn ($d) => $d->toDateString(), PayCycle::rangeFor($start, CarbonImmutable::parse($month)));
        $this->assertSame(['2026-10-01', '2026-10-31'], $range(1, '2026-10-01'));
        $this->assertSame(['2026-09-26', '2026-10-25'], $range(26, '2026-10-01'));
        $this->assertSame(['2026-09-21', '2026-10-20'], $range(21, '2026-10-01'));
        $this->assertSame(['2026-12-26', '2027-01-25'], $range(26, '2027-01-01'));
        $this->assertSame(['2027-02-26', '2027-03-25'], $range(26, '2027-03-01'));

        $this->assertSame('2026-11', PayCycle::monthOf($this->company->id, CarbonImmutable::parse('2026-10-26'))->format('Y-m'));
        $this->assertSame('2026-10', PayCycle::monthOf($this->company->id, CarbonImmutable::parse('2026-10-25'))->format('Y-m'));
        $this->assertSame('October 2026 (26 Sep – 25 Oct 2026)', PayCycle::label($this->company->id, CarbonImmutable::parse('2026-10-01')));

        // Chosen in the Import Attendance window (no longer in Configs › Payroll), the company's cycle picked to start with.
        $this->get(route('configs.payroll', ['company' => $this->company->uuid]))->assertOk()->assertDontSee('Attendance &amp; Pay Cycle ?', false);
        $this->get(route('attendance.index', ['company' => $this->company->uuid, 'year' => 2026, 'month' => 10]))->assertOk()
            ->assertSee('name="cycle_start_day"', false)->assertSee('26th to 25th')->assertSee('cycle: 26', false);
    }

    public function test_any_start_day_up_to_the_28th_can_be_chosen(): void
    {
        $this->assertSame(['1st to month end (calendar month)', '2nd to 1st', '15th to 14th', '22nd to 21st', '23rd to 22nd', '28th to 27th'],
            array_values(array_intersect_key(PayCycle::options(), array_flip([1, 2, 15, 22, 23, 28]))));
        $this->assertCount(28, PayCycle::options());
        // February has a 28th but not always a 29th.
        $this->assertSame(['2027-01-28', '2027-02-27'], array_map(fn ($d) => $d->toDateString(), PayCycle::rangeFor(28, CarbonImmutable::parse('2027-02-01'))));

        $dates = collect(range(0, 29))->map(fn ($d) => CarbonImmutable::parse('2026-09-15')->addDays($d))->all();
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'cycle_start_day' => 29, 'file' => $this->sheet('Oct 26', $dates, [])])
            ->assertSessionHasErrors('cycle_start_day');
    }

    public function test_the_cycle_picked_on_import_holds_for_that_month_and_the_ones_after(): void
    {
        $range = fn (string $month) => array_map(fn ($d) => $d->toDateString(), PayCycle::range($this->company->id, CarbonImmutable::parse($month)));
        // Before: 26th to 25th (the earlier setting).
        $this->assertSame(['2026-08-26', '2026-09-25'], $range('2026-09-01'));

        // October's sheet, 15 Sep – 14 Oct, imported on 15th to 14th.
        $dates = collect(range(0, 29))->map(fn ($d) => CarbonImmutable::parse('2026-09-15')->addDays($d))->all();
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'cycle_start_day' => 15, 'file' => $this->sheet('Oct 26', $dates, array_fill(0, 30, 'P'))])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Attendance imported for 1 employee (30 days) for October 2026. Pay cycle: 15th to 14th.');

        $this->assertSame(['2026-09-15', '2026-10-14'], $range('2026-10-01'));
        $this->assertSame(['2026-11-15', '2026-12-14'], $range('2026-12-01'), 'the months after keep it');
        $this->assertSame(['2026-08-26', '2026-09-25'], $range('2026-09-01'), 'the months before are as they were');
        $this->assertSame('October 2026 (15 Sep – 14 Oct 2026)', PayCycle::label($this->company->id, CarbonImmutable::parse('2026-10-01')));
        $this->assertSame('2026-11', PayCycle::monthOf($this->company->id, CarbonImmutable::parse('2026-10-15'))->format('Y-m'));

        // The import window now offers 15th to 14th for the company; the template follows the cycle picked.
        $this->get(route('attendance.index', ['company' => $this->company->uuid, 'year' => 2026, 'month' => 11]))->assertSee('cycle: 15', false);
        $response = $this->get(route('attendance.import.template', ['company' => $this->company->uuid, 'month' => '2026-11', 'cycle' => 23]))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->streamedContent());
        $reader = SheetImport::reader();
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                if ($i === 8) {
                    $heading = array_map(fn ($c) => $c->getValue(), $row->cells);
                }
            }
        }
        $reader->close();
        $this->assertSame(['2026-10-23', '2026-11-22'], [$heading[6]->format('Y-m-d'), $heading[6 + 30]->format('Y-m-d')]);

        // The salary for October follows the 15th to 14th cycle: 30 days.
        $this->employee->salaryElements()->create(['element' => 'basic', 'monthly' => 30000, 'yearly' => 360000]);
        $this->post(route('payroll.generate'), ['company_id' => $this->company->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();
        $this->assertSame(30, Payslip::sole()->attendance['days_in_month']);
        $this->assertEquals(30, Payslip::sole()->attendance['paid_days']);

        // Changing the cycle from a month already paid is pointed out: 23rd to 22nd for November leaves 15–22 Oct out of both months.
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'cycle_start_day' => 23, 'file' => $this->sheet('Nov 26', collect(range(0, 30))->map(fn ($d) => CarbonImmutable::parse('2026-10-23')->addDays($d))->all(), array_fill(0, 10, 'P'))])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Attendance imported for 1 employee (10 days) for November 2026. Pay cycle: 23rd to 22nd. The cycle changed: 15 Oct – 22 Oct 2026 falls in neither October nor November.');
        $this->assertSame(['2026-09-15', '2026-10-14'], $range('2026-10-01'), 'October stays on its cycle');
    }

    public function test_a_sheet_of_the_cycle_imports_with_dates_or_day_numbers(): void
    {
        // Dates in the headings, 26 Sep – 25 Oct: every day is kept (not only October's).
        $dates = collect(range(0, 29))->map(fn ($d) => CarbonImmutable::parse('2026-09-26')->addDays($d))->all();
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet('Oct 26', $dates, array_fill(0, 30, 'P'))])
            ->assertSessionHas('status', 'Attendance imported for 1 employee (30 days) for October 2026. Pay cycle: 26th to 25th.');
        $this->assertSame(['2026-09-26', '2026-10-25'], [substr(AttendanceDay::min('work_date'), 0, 10), substr(AttendanceDay::max('work_date'), 0, 10)]);
        $this->assertSame(30, AttendanceDay::count());

        // Day numbers 26… 30, 1… 25 with the month in the title.
        AttendanceDay::query()->delete();
        $this->post(route('attendance.import'), ['company_id' => $this->company->id, 'file' => $this->sheet('Oct 26', [...range(26, 30), ...range(1, 25)], [0 => 'P', 4 => 'WO', 5 => 'EL', 29 => 'P'])])
            ->assertSessionHas('status');
        $this->assertSame(['2026-09-26' => 'P', '2026-09-30' => 'WO', '2026-10-01' => 'EL', '2026-10-25' => 'P'],
            AttendanceDay::orderBy('work_date')->get()->mapWithKeys(fn ($d) => [$d->work_date->toDateString() => $d->code])->all());
    }

    public function test_the_grid_the_template_and_the_salary_follow_the_cycle(): void
    {
        foreach (range(0, 29) as $d) {
            AttendanceDay::create(['company_id' => $this->company->id, 'employee_id' => $this->employee->id,
                'work_date' => CarbonImmutable::parse('2026-09-26')->addDays($d)->toDateString(), 'code' => $d < 25 ? 'P' : 'A', 'ot_hours' => 0]);
        }

        // The grid for October: 26 Sep to 25 Oct.
        $grid = app(MonthlyAttendance::class)->forMonth(collect([$this->employee->fresh('shift')]), CarbonImmutable::parse('2026-10-01'))[$this->employee->id];
        $this->assertSame(['2026-09-26', '2026-10-25'], [array_key_first($grid['days']), array_key_last($grid['days'])]);
        $this->assertSame([25.0, 5.0], [$grid['totals']['P'], $grid['totals']['A']]);
        $this->get(route('attendance.index', ['company' => $this->company->uuid, 'year' => 2026, 'month' => 10]))->assertOk()
            ->assertSee('26 Sep – 25 Oct 2026')->assertSeeInOrder(['26<br>', '30<br>', '01<br>', '25<br>'], false);

        // The import template has the cycle's dates.
        $response = $this->get(route('attendance.import.template', ['company' => $this->company->uuid, 'month' => '2026-10']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->streamedContent());
        $reader = SheetImport::reader();
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $i => $row) {
                if ($i === 8) {
                    $heading = array_map(fn ($c) => $c->getValue(), $row->cells);
                }
            }
        }
        $reader->close();
        $this->assertSame('2026-09-26', $heading[6]->format('Y-m-d'));
        $this->assertSame('2026-10-25', $heading[6 + 29]->format('Y-m-d'));
        $this->assertNotInstanceOf(\DateTimeInterface::class, $heading[6 + 30], 'the totals follow the last day');

        // The salary: 30 days in the cycle, 25 paid.
        $this->employee->salaryElements()->create(['element' => 'basic', 'monthly' => 30000, 'yearly' => 360000]);
        $this->post(route('payroll.generate'), ['company_id' => $this->company->id, 'salary_month' => '2026-10'])->assertSessionHasNoErrors();
        $payslip = Payslip::sole();
        $this->assertSame(30, $payslip->attendance['days_in_month']);
        $this->assertEquals(25, $payslip->attendance['paid_days']);
        $this->assertEquals(25000, collect($payslip->earnings)->firstWhere('key', 'basic')['amount'], '30000 × 25 ÷ 30');
        $this->get(route('payroll.payslips.show', $payslip))->assertSee('October 2026 (26 Sep – 25 Oct 2026)');
    }

    /** A Form 16 sheet for the company's employee: headings are dates or day numbers. */
    private function sheet(string $name, array $headings, array $codes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cycle').'.xlsx';
        $writer = SheetImport::writer();
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($name);
        $writer->addRow(Row::fromValues(['Form 16 Attendence Sheet']));
        $writer->addRow(Row::fromValues(['ATTENDANCE OCTOBER-2026']));
        $writer->addRow(Row::fromValues(['Sr. No.', 'Employee Name', 'Designation', 'EMP Code', 'DOJ', '', ...$headings]));
        $writer->addRow(Row::fromValues([1, 'Vishal', 'Helper', 'SS1633', '', 'Day', ...array_replace(array_fill(0, count($headings), ''), $codes)]));
        $writer->close();

        return new UploadedFile($path, 'kohler.xlsx', null, null, true);
    }
}
