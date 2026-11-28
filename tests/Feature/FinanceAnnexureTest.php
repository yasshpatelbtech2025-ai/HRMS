<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\FinanceAnnexure;
use App\Models\FinanceInvoice;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Finance\Annexure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Finance › Annexure: manpower annexures (from the month's salary) and simple ones, with service charge and totals.
 */
class FinanceAnnexureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_manpower_annexure_from_the_salary_with_arrears_and_service_charge(): void
    {
        $company = Company::factory()->create(['establishment_name' => 'Micron Semiconductor Technology India Pvt Ltd, Sanand']);
        $sheet = SalarySheet::create(['company_id' => $company->id, 'month' => '2026-10-01', 'generated_at' => now()]);
        $employee = Employee::factory()->create(['company_id' => $company->id, 'employee_code' => 'SS0001', 'first_name' => 'Chavda', 'last_name' => 'Chetanbhai']);
        Payslip::create(['salary_sheet_id' => $sheet->id, 'company_id' => $company->id, 'employee_id' => $employee->id, 'month' => '2026-10-01', 'pay_frequency' => 'monthly',
            'attendance' => ['present' => 24, 'half_days' => 2, 'holidays' => 1, 'paid_leave' => 1, 'week_offs' => 4], 'gross_earnings' => 25000.45, 'total_deductions' => 0, 'net_pay' => 0,
            // Gross has the overtime, PH wages and arrears in it; CTC adds the employer's PF (all three) and ESIC, not LWF.
            'earnings' => [['key' => 'basic', 'amount' => 20000], ['key' => 'overtime', 'amount' => 4000.45], ['key' => 'ph_wages', 'amount' => 1000]], 'deductions' => [],
            'employer' => [['key' => 'employer_eps', 'amount' => 1250], ['key' => 'employer_epf', 'amount' => 1150], ['key' => 'employer_pf_admin', 'amount' => 200], ['key' => 'employer_esi', 'amount' => 863], ['key' => 'employer_lwf', 'amount' => 12]],
        ]);
        $invoice = FinanceInvoice::create(['company_id' => $company->id, 'invoice_no' => '26/27-400', 'invoice_date' => '2026-11-05', 'customer' => 'Thermax Limited', 'total' => 1, 'values' => []]);

        $this->assertSame([['code' => 'SS0001', 'name' => $employee->full_name, 'days' => '27', 'ctc' => '28463.45', 'remarks' => '']], Annexure::fromSalary($company, \Carbon\CarbonImmutable::parse('2026-10-01')));

        // A WWSS company: 4% more on each CTC (28463.45 × 1.04).
        $company->update(['establishment_name' => 'Micron Semiconductor - WWSS']);
        $this->assertSame('29601.99', Annexure::fromSalary($company, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]['ctc']);
        $this->actingAs(User::factory()->create());
        $this->get(route('finance.annexures.create', ['company' => $company->uuid, 'month' => '2026-10', 'type' => 'manpower']))->assertOk()->assertSee('CTC includes 4% added for WWSS.');
        $company->update(['establishment_name' => 'Micron Semiconductor Technology India Pvt Ltd, Sanand']);

        $this->actingAs(User::factory()->create());
        $this->get(route('finance.index'))->assertOk()->assertSee(route('finance.annexures'), false);
        $this->get(route('finance.annexures.create', ['company' => $company->uuid, 'month' => '2026-10', 'type' => 'manpower']))->assertOk()
            ->assertSee('1 employees filled in from the October 2026 salary')->assertSee('28463.45')->assertSee('26/27-400');

        $this->post(route('finance.annexures.store'), [
            'company' => $company->uuid, 'type' => 'manpower', 'month' => '2026-10', 'title' => 'Annexure - 1', 'site' => '', 'finance_invoice_id' => $invoice->id,
            'v' => ['rows' => [['code' => 'SS0001', 'name' => 'Chavda Chetanbhai Shivabhai', 'days' => '27', 'ctc' => '28,463.45', 'remarks' => ''], ['name' => 'Chavda Ranjit', 'days' => '26', 'ctc' => '23103'], ['name' => '', 'days' => '', 'ctc' => '']],
                'extras' => [['description' => 'Wage Arrears for the month of Sep 26', 'amount' => '250']], 'service_rate' => '4'],
        ])->assertRedirect();

        $annexure = FinanceAnnexure::sole();
        $t = Annexure::totals($annexure->values, 'manpower');
        // 28,463.45 + 23,103 + 250 = 51,816.45; 4% = 2,072.66.
        $this->assertEquals([53, 51816.45, 2072.66, 53889.11], [$t['days'], $t['total'], $t['service'], $t['grand']]);
        $this->assertEquals(53889.11, (float) $annexure->total);
        $this->assertSame([$company->establishment_name, $invoice->id, '2026-10-01'], [$annexure->site, $annexure->finance_invoice_id, $annexure->month->toDateString()]);

        $this->get(route('finance.annexures'))->assertOk()->assertSee('Annexure - 1')->assertSee('26/27-400');
        $this->get(route('finance.annexures.show', $annexure))->assertOk()
            ->assertSeeInOrder(['Annexure - 1', 'Site', 'Micron', 'Employee Name', 'Chavda Chetanbhai Shivabhai', '28,463.45', 'Wage Arrears', 'Total', '53', '51,816.45', 'Service Charge@4%', '2,072.66', '53,889.11']);
        $this->get(route('finance.annexures.print', $annexure))->assertOk()->assertSee('srympex-letterhead.png', false)->assertSee('Annexure to invoice 26/27-400');
        $this->assertStringContainsString('spreadsheetml', $this->get(route('finance.annexures.download', $annexure))->assertOk()->headers->get('Content-Type'));
        $this->get(route('finance.annexures.edit', $annexure))->assertOk()->assertSee('Wage Arrears for the month of Sep 26');
        $this->delete(route('finance.annexures.destroy', $annexure))->assertRedirect(route('finance.annexures'));
        $this->assertSoftDeleted($annexure);
    }

    public function test_a_simple_annexure_and_its_checks(): void
    {
        $this->actingAs(User::factory()->create());
        $this->post(route('finance.annexures.store'), ['type' => 'simple', 'title' => 'Annexure - 1', 'site' => 'Grasim Industries Ltd, Vilayat', 'v' => ['rows' => [['description' => 'Room rent', 'amount' => 'abc']]]])
            ->assertSessionHasErrors('v.rows.0.amount');
        $this->post(route('finance.annexures.store'), ['type' => 'simple', 'title' => 'Annexure - 1', 'site' => 'x', 'v' => ['rows' => []]])->assertSessionHasErrors('v.rows');

        $this->post(route('finance.annexures.store'), ['type' => 'simple', 'title' => 'Annexure - 1', 'site' => 'Grasim Industries Ltd, Vilayat',
            'v' => ['rows' => [['description' => 'Room rent monthly charges (November 26)', 'amount' => '22000']], 'service_rate' => '5']])->assertRedirect();
        $annexure = FinanceAnnexure::sole();
        $this->assertEquals(23100, (float) $annexure->total);
        $this->get(route('finance.annexures.show', $annexure))->assertSeeInOrder(['Description', 'Room rent monthly charges (November 26)', '22,000.00', 'Service Charge@5%', '1,100.00', 'Total Amounts', '23,100.00']);
    }

    public function test_users_need_access_to_annexures(): void
    {
        $this->actingAs(User::factory()->user()->create());
        $this->get(route('finance.annexures'))->assertForbidden();
    }
}
