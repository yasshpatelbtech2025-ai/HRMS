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

        // A WWSS company too: the CTC as on the wage sheet, nothing added (the margin is the Service Charge typed at the end).
        $company->update(['establishment_name' => 'Micron Semiconductor - WWSS']);
        $this->assertSame('28463.45', Annexure::fromSalary($company, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]['ctc']);
        $this->actingAs(User::factory()->create());
        $this->get(route('finance.annexures.create', ['company' => $company->uuid, 'month' => '2026-10', 'type' => 'manpower']))->assertOk()
            ->assertSee('CTC as on the wage sheet')->assertSee('Service charge (₹)')->assertDontSee('added for WWSS');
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
        $this->get(route('finance.annexures.print', $annexure))->assertOk()->assertSee('srympex-letterhead.png', false)->assertSee('Annexure to invoice 26/27-400')
            // Without the letterhead the top stays blank where the letterhead's header would be.
            ->assertSee('padding: 36mm 14mm 12mm', false);
        $this->assertStringContainsString('spreadsheetml', $this->get(route('finance.annexures.download', $annexure))->assertOk()->headers->get('Content-Type'));
        $this->get(route('finance.annexures.edit', $annexure))->assertOk()->assertSee('Wage Arrears for the month of Sep 26');
        // An annexure saved before keeps its Service Charge@4%; on its edit page that becomes the amount it made.
        $this->get(route('finance.annexures.edit', $annexure))->assertOk()->assertSee('service_amount', false)->assertSee('2072.66', false);

        // The Service Charge typed in as an amount: the last line, "Service Charge", then the Total.
        $this->put(route('finance.annexures.update', $annexure), ['company' => $company->uuid, 'type' => 'manpower', 'month' => '2026-10', 'title' => 'Annexure - 1', 'site' => '',
            'v' => ['rows' => [['name' => 'Chavda Chetanbhai Shivabhai', 'days' => '27', 'ctc' => '28463.45']], 'service_rate' => '0', 'service_amount' => '2,500']])->assertSessionHasNoErrors();
        $annexure->refresh();
        $this->assertEquals([28463.45, 2500, 30963.45], array_values(array_intersect_key(Annexure::totals($annexure->values, 'manpower'), array_flip(['total', 'service', 'grand']))));
        $this->get(route('finance.annexures.show', $annexure))->assertOk()->assertSeeInOrder(['Total', '28,463.45', 'Service Charge', '2,500.00', 'Total', '30,963.45'])->assertDontSee('Service Charge@');
        $this->put(route('finance.annexures.update', $annexure), ['company' => $company->uuid, 'type' => 'manpower', 'title' => 'Annexure - 1',
            'v' => ['rows' => [['name' => 'A', 'ctc' => '1']], 'service_amount' => 'abc']])->assertSessionHasErrors('v.service_amount');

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
    public function test_an_annexure_uploaded_from_excel_fills_the_form(): void
    {
        $this->actingAs(User::factory()->create());
        $micron = Company::factory()->create(["establishment_name" => "Micron Semiconductor Technology India Pvt Ltd, Sanand"]);
        $this->get(route("finance.annexures"))->assertOk()->assertSee("Upload Excel")->assertSee("New annexure for…");

        // The WWSS Manpower format: 12 employees, the wage arrears line, Service Charge@4%; the company from its site.
        $read = Annexure::fromSheet(base_path("tests/fixtures/wwss-manpower-annexure.xlsx"), "xlsx");
        $this->assertSame("manpower", $read["type"]);
        $this->assertSame("Annexure -1", $read["title"]);
        $this->assertSame("Micron Semiconductor Technology India Pvt Ltd, Sanand", $read["site"]);
        $this->assertCount(12, $read["values"]["rows"]);
        $this->assertSame(["code" => "", "name" => "Chavda Chetanbhai Shivabhai", "days" => "27", "ctc" => "28463.45", "remarks" => ""], $read["values"]["rows"][0]);
        $this->assertSame([["description" => "Wage Arrears for the month of Sep 26", "amount" => "250"]], $read["values"]["extras"]);
        $this->assertSame(4.0, $read["values"]["service_rate"]);

        $file = new \Illuminate\Http\UploadedFile(base_path("tests/fixtures/wwss-manpower-annexure.xlsx"), "micron.xlsx", null, null, true);
        $this->post(route("finance.annexures.upload"), ["file" => $file, "month" => "2026-10"])->assertOk()
            ->assertSee("Filled in from micron.xlsx")->assertSee("Chavda Chetanbhai Shivabhai", false)->assertSee($micron->uuid)->assertSee("2026-10");

        // The Guest House format: description and amount, Service Charge@5%.
        $guest = Annexure::fromSheet(base_path("tests/fixtures/wwss-guest-house-annexure.xlsx"), "xlsx");
        $this->assertSame("simple", $guest["type"]);
        $this->assertSame([["description" => "Room rent monthly charges (Month)", "amount" => "0"]], $guest["values"]["rows"]);
        $this->assertSame(5.0, $guest["values"]["service_rate"]);

        // A saved annexure downloaded, then uploaded again, reads the same.
        $annexure = FinanceAnnexure::create(["company_id" => $micron->id, "type" => "manpower", "title" => "Annexure - 1", "month" => "2026-10-01", "site" => "Micron",
            "values" => ["rows" => [["code" => "S1", "name" => "Ramesh", "days" => "26", "ctc" => "20000", "remarks" => "ok"]], "extras" => [["description" => "Arrears", "amount" => "100"]], "service_rate" => 4], "total" => 20904]);
        $path = tempnam(sys_get_temp_dir(), "ax").".xlsx";
        file_put_contents($path, $this->get(route("finance.annexures.download", $annexure))->streamedContent());
        $again = Annexure::fromSheet($path, "xlsx");
        $this->assertSame([["code" => "", "name" => "Ramesh", "days" => "26", "ctc" => "20000", "remarks" => "ok"]], $again["values"]["rows"]);
        $this->assertSame([["description" => "Arrears", "amount" => "100"]], $again["values"]["extras"]);
        $this->assertSame(4.0, $again["values"]["service_rate"]);

        $bad = \Illuminate\Http\UploadedFile::fake()->createWithContent("x.csv", "a,b\n1,2\n");
        $this->from(route("finance.annexures"))->post(route("finance.annexures.upload"), ["file" => $bad])->assertRedirect(route("finance.annexures"))->assertSessionHas("error");
    }

    public function test_picking_a_company_fills_the_annexure_from_its_latest_salary(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $employee = Employee::factory()->create(["company_id" => $company->id, "first_name" => "Ramesh", "last_name" => "Vasava"]);
        foreach (["2026-09-01", "2026-10-01"] as $month) {
            $sheet = SalarySheet::create(["company_id" => $company->id, "month" => $month, "generated_at" => now()]);
            Payslip::create(["salary_sheet_id" => $sheet->id, "company_id" => $company->id, "employee_id" => $employee->id, "month" => $month, "pay_frequency" => "monthly",
                "attendance" => ["present" => 20], "gross_earnings" => 10000, "total_deductions" => 0, "net_pay" => 0, "earnings" => [], "deductions" => [], "employer" => []]);
        }

        $this->get(route("finance.annexures.create", ["company" => $company->uuid]))->assertOk()
            ->assertSee("1 employees filled in from the October 2026 salary")->assertSee("Ramesh Vasava");
    }
}
