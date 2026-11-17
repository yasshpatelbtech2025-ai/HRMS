<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\Position;
use App\Models\User;
use App\Services\Attendance\MonthlyAttendance;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Employee › Transfer: to another company from a date, each company keeping its history.
 */
class EmployeeTransferTest extends TestCase
{
    use RefreshDatabase;

    private Company $abbott;

    private Company $wtp;

    private Employee $vedant;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-17 12:00:00');
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $this->abbott = Company::factory()->create(['establishment_name' => 'Abbott - WWSS']);
        $this->wtp = Company::factory()->create(['establishment_name' => 'Abbott - WWSS - WTP']);
        $this->vedant = Employee::factory()->create(['company_id' => $this->abbott->id, 'first_name' => 'Makvana', 'last_name' => 'Vedant',
            'employee_code' => 'SS1673', 'email' => 'vedant@example.com', 'date_of_joining' => '2026-07-01', 'pay_frequency' => 'daily', 'daily_rate' => 600,
            'position_id' => Position::factory()->for($this->abbott)->create(['name' => 'Operator'])->id,
            'photo_path' => UploadedFile::fake()->image('me.jpg')->store('employees/old', 'local')]);
        $this->vedant->salaryElements()->create(['element' => 'basic', 'daily' => 600, 'monthly' => 15600, 'yearly' => 0]);
        $this->vedant->addresses()->create(['type' => 'present', 'address_line_1' => 'Ankleshwar', 'city' => 'Bharuch']);
    }

    public function test_an_employee_moves_to_another_company_and_each_keeps_its_history(): void
    {
        AttendanceDay::create(['company_id' => $this->abbott->id, 'employee_id' => $this->vedant->id, 'work_date' => '2026-10-15', 'code' => 'P', 'ot_hours' => 0]);
        AttendanceDay::create(['company_id' => $this->abbott->id, 'employee_id' => $this->vedant->id, 'work_date' => '2026-11-03', 'code' => 'P', 'ot_hours' => 0]);
        $loan = Loan::create(['company_id' => $this->abbott->id, 'employee_id' => $this->vedant->id, 'loan_no' => 'L1', 'amount' => 6000, 'installment_period' => 6,
            'installment' => 1000, 'installments_cleared' => 2, 'repayment_amount' => 6000, 'approved_date' => '2026-08-01', 'repayment_start' => '2026-09-01', 'is_active' => true]);
        $department = Department::factory()->for($this->wtp)->create(['name' => 'WTP']);
        $operator = Position::factory()->for($this->wtp)->create(['name' => 'WTP Operator']);

        $this->get(route('employees.show', $this->vedant))->assertSee(route('employees.transfer', $this->vedant));
        $this->get(route('employees.transfer', $this->vedant))->assertOk()->assertSee('Transfer to another company')->assertSee('Abbott - WWSS - WTP');
        // Department and designation must be the new company's.
        $this->post(route('employees.transfer.store', $this->vedant), ['company_id' => $this->wtp->id, 'transfer_date' => '2026-11-01', 'position_id' => $this->vedant->position_id])
            ->assertSessionHasErrors('position_id');

        $this->post(route('employees.transfer.store', $this->vedant), ['company_id' => $this->wtp->id, 'transfer_date' => '2026-11-01', 'department_id' => $department->id, 'position_id' => $operator->id])
            ->assertSessionHasNoErrors()->assertSessionHas('status', fn ($s) => str_starts_with($s, 'Makvana Vedant transferred to Abbott - WWSS - WTP from 01 Nov 2026'));

        $old = $this->vedant->fresh();
        $new = Employee::where('company_id', $this->wtp->id)->sole();
        $this->assertSame('2026-10-31', $old->separation_date->toDateString());
        $this->assertSame($new->id, $old->transferred_to_id);
        $this->assertSame($old->id, $new->transferred_from_id);
        // Same person, same code, a fresh start at the new company.
        $this->assertSame(['SS1673', 'Makvana Vedant', 'vedant@example.com', '2026-11-01', 'daily', $operator->id, $department->id],
            [$new->employee_code, $new->full_name, $new->email, $new->date_of_joining->toDateString(), $new->pay_frequency, $new->position_id, $new->department_id]);
        $this->assertEquals(600, $new->salaryElements->firstWhere('element', 'basic')->daily);
        $this->assertSame('Ankleshwar', $new->address('present')->address_line_1);
        Storage::disk('local')->assertExists($new->photo_path);
        $this->assertStringStartsWith("employees/{$new->uuid}/", $new->photo_path);
        // The running loan and November's attendance go with them; October stays at the old company.
        $this->assertSame([$new->id, $this->wtp->id], [$loan->fresh()->employee_id, $loan->fresh()->company_id]);
        $this->assertSame([$this->abbott->id, $new->id], [AttendanceDay::whereDate('work_date', '2026-10-15')->value('company_id'), AttendanceDay::whereDate('work_date', '2026-11-03')->value('employee_id')]);
        $grid = app(MonthlyAttendance::class)->forMonth(collect([$old->fresh('shift')]), CarbonImmutable::parse('2026-10-01'))[$old->id];
        $this->assertSame('P', $grid['days']['2026-10-15']['status']);

        $this->get(route('employees.show', $old))->assertSee('Transferred to Abbott - WWSS - WTP')->assertDontSee(route('employees.transfer', $old));
        $this->get(route('employees.show', $new))->assertSee('Transferred from Abbott - WWSS');
        // Once only.
        $this->get(route('employees.transfer', $old))->assertNotFound();
    }

    public function test_the_edit_form_no_longer_moves_an_employee(): void
    {
        $this->get(route('employees.edit', $this->vedant))->assertOk()->assertSee('Transfer to another company')->assertDontSee('<select name="company_id"', false);
        $this->put(route('employees.update', $this->vedant), ['company_id' => $this->wtp->id] + $this->vedant->only(['first_name', 'last_name']))
            ->assertSessionHasErrors(['company_id' => 'To move an employee to another company, use Transfer on their page: it keeps the history of both companies.']);
    }

    public function test_the_transfer_date_must_be_after_joining(): void
    {
        $this->post(route('employees.transfer.store', $this->vedant), ['company_id' => $this->wtp->id, 'transfer_date' => '2026-06-01'])
            ->assertSessionHasErrors('transfer_date');
        $this->assertSame(1, Employee::count());
    }
}
