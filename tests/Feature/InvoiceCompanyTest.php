<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireTwoFactor;
use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\User;
use App\Support\InvoiceCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoices_are_linked_to_their_company_and_found_under_it(): void
    {
        $this->withoutMiddleware(RequireTwoFactor::class);
        $laxmi = Company::factory()->create(['establishment_name' => 'Laxmi Organic Industries Ltd', 'gst_no' => '24AAACL2435R1ZB']);
        $grasim = Company::factory()->create(['establishment_name' => 'Grasim - WWS', 'gst_no' => '24AAACT3910D1ZY']);
        Company::factory()->create(['establishment_name' => 'Gujarat Guardian - WWSS', 'gst_no' => '24AAACT3910D1ZY']);
        Company::factory()->create(['establishment_name' => 'Thermax Savli - WWSS', 'gst_no' => '24AAACT3910D1ZY']);
        Company::factory()->create(['establishment_name' => 'Songwon - TOESL', 'gst_no' => '24AADCT2702L1ZI']);
        Company::factory()->create(['establishment_name' => 'Amneal Pharma - TOESL', 'gst_no' => '24AADCT2702L1ZI']);
        $all = Company::all();

        // Not the company's name, but the only company with that GST.
        $this->assertTrue($laxmi->is(InvoiceCompany::guess(['bill_name' => 'LAXMI ORGANIC INDUSTRIES LIMITED', 'bill_gst' => '24AAACL2435R1ZB'], $all)));
        // A shared WWSS GST: the site named on the ship-to (not Thermax, nor Gujarat in the address).
        $this->assertTrue($grasim->is(InvoiceCompany::guess(['bill_name' => 'THERMAX LIMITED (CWSS)', 'bill_gst' => '24AAACT3910D1ZY',
            'ship_to' => 'THERMAX LIMITED C/O GRASIM INDUSTRIES,, VILAYAT , BHARUCH, GUJARAT - 392130.', 'items' => [['description' => 'Room rent']]], $all)));
        // A shared TOESL GST with no site named: left for the user to choose.
        $this->assertNull(InvoiceCompany::guess(['bill_name' => 'Thermax Onsite Energy Solutions Limited', 'bill_gst' => '24AADCT2702L1ZI', 'items' => [['description' => 'Manpower Supply Charges']]], $all));

        // Invoices saved before this get linked by the command.
        $invoice = fn (string $no, array $values) => FinanceInvoice::create(['invoice_no' => $no, 'invoice_date' => '2026-11-06', 'customer' => $values['bill_name'], 'total' => 100, 'values' => $values + ['items' => [['description' => 'Manpower', 'amount' => 100]]]]);
        $invoice('26/27-310', ['bill_name' => 'LAXMI ORGANIC INDUSTRIES LIMITED', 'bill_gst' => '24AAACL2435R1ZB']);
        $invoice('26/27-099', ['bill_name' => 'Thermax Onsite Energy Solutions Limited', 'bill_gst' => '24AADCT2702L1ZI']);
        $this->artisan('finance:link-invoices')->expectsOutputToContain('Would link 1; 1 left')->assertSuccessful();
        $this->assertSame(2, FinanceInvoice::whereNull('company_id')->count());
        $this->artisan('finance:link-invoices', ['--save' => true])->assertSuccessful();

        $this->actingAs(User::factory()->create());
        $this->get(route('finance.index', ['company' => $laxmi->uuid]))->assertOk()->assertSee('26/27-310')->assertDontSee('26/27-099');
        $this->get(route('finance.index', ['company' => 'none']))->assertOk()->assertSee('26/27-099')->assertDontSee('26/27-310')->assertSee('No company linked');
        $this->get(route('finance.status', ['company' => 'none']))->assertOk()->assertSee('26/27-099')->assertDontSee('26/27-310');
    }
}
