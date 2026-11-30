<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\FinanceInvoice;
use App\Models\Payslip;
use App\Models\SalarySheet;
use App\Models\User;
use App\Services\Finance\MasterInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class FinanceInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Carbon::setTestNow('2026-11-16 10:00:00');
        $this->company = Company::factory()->create(['establishment_name' => 'Thermax Onsite', 'gst_no' => '24AADCT2702L1ZI', 'po_no' => 'PO-77', 'address_line_1' => 'C/O Songwon', 'city' => 'Bharuch', 'state' => 'Gujarat']);
        $this->actingAs(User::factory()->create());
        \App\Models\Firm::create(['establishment_name' => 'Srympex Staffing Pvt Ltd', 'sac_code' => '998519', 'hsn_code' => '9985', 'lut_no' => 'AD270326115647Y', 'msme_no' => 'MH180010372', 'service_category' => 'Manpower Supplier']);
    }

    /** The Songwon August 2026 invoice from the Excel. */
    private function songwon(array $v = [], array $top = []): array
    {
        return $top + [
            'company' => $this->company->uuid, 'invoice_no' => '26/27-400', 'invoice_date' => '2026-09-05',
            'v' => $v + [
                'bill_name' => 'Thermax Onsite Energy Solutions Limited', 'bill_address' => "C/O Songwon\nBharuch, Gujarat -394116", 'bill_gst' => '24AADCT2702L1ZI', 'bill_state' => 'Gujarat (24)',
                'po_no' => '4300024826',
                'items' => [
                    ['description' => 'Manpower Supply Charges Aug 26', 'amount' => '412505'], ['description' => 'PH for Aug 26', 'amount' => '33103'],
                    ['description' => 'Employers PF Contribution @ 13%', 'amount' => '31315'], ['description' => 'Employers ESIC @ 3.25%', 'amount' => '8270'],
                ],
                'other_items' => [
                    ['description' => 'Manpower Overtime Charges', 'detail' => 'Fitter', 'qty' => '75.37', 'unit' => 'Hour', 'rate' => '128.38', 'amount' => ''], // 9676.00
                    ['description' => 'OT Arrear for July 26', 'amount' => '4410'], ['description' => 'Food Expense', 'amount' => '5160'], ['description' => 'Food Gst Amount', 'amount' => '516'],
                    ['description' => '', 'detail' => '', 'qty' => '', 'unit' => '', 'rate' => '', 'amount' => ''], // empty line skipped
                ],
                'service_rate' => '8.5', 'tax_mode' => 'igst', 'tax_rate' => '18',
            ],
        ];
    }

    public function test_an_invoice_adds_up_like_the_excel_prints_and_downloads(): void
    {
        $this->get(route('finance.index'))->assertOk()->assertSee('No invoices yet.');
        // Numbers carry on after the ones issued in Excel.
        $this->get(route('finance.create'))->assertOk()->assertSee('26/27-365')->assertSee('Manpower &amp; Others', false)->assertSee('VEHICLE HIRING CHARGES AT');

        $this->post(route('finance.store'), $this->songwon())->assertRedirect();
        $invoice = FinanceInvoice::sole();
        // 485,193 + 8.5% (41,241.41) + 19,762 = 5,46,196.41; IGST 18% 98,315.35.
        $this->assertSame(['26/27-400', 'Thermax Onsite Energy Solutions Limited', '644511.76', $this->company->id], [$invoice->invoice_no, $invoice->customer, $invoice->total, $invoice->company_id]);
        $this->assertCount(4, $invoice->values['other_items']);

        $this->get(route('finance.show', $invoice))->assertOk()
            ->assertSeeInOrder(['TAX INVOICE', 'Bill To', 'Thermax Onsite Energy Solutions Limited', '24AADCT2702L1ZI', 'Invoice No', '26/27-400', '05-09-2026', 'SAC Code', '998519', 'HSN Code', '9985', 'MSME No', 'MH180010372', 'LUT No', 'AD270326115647Y', 'Service Category', 'Manpower Supplier'])
            ->assertSeeInOrder(['Sub Total', '4,85,193.00', 'Service Charges @ 8.5%', '41,241.41', 'Manpower Overtime Charges', 'Fitter', '75.37', '128.38', '9,676.00', 'Total', '5,46,196.41', 'IGST @ 18%', '98,315.35', 'Grand Total', '6,44,511.76'])
            ->assertSee('Rupees Six Lakh Forty Four Thousand Five Hundred Twelve Only');
        $this->get(route('finance.print', $invoice))->assertOk()->assertSee('<body class="lh">', false)->assertSee('images/srympex-letterhead.png')
            ->assertSee('padding: 36mm 14mm 12mm', false); // plain paper keeps the letterhead's blank top
        $this->get(route('finance.print', [$invoice, 'paper' => 'plain']))->assertOk()->assertSee('<body class="">', false);

        // The firm's stamp and signature print under the signatory, on the letterhead (hidden without it).
        \Illuminate\Support\Facades\Storage::fake(config('filesystems.employee_files'));
        \Illuminate\Support\Facades\Storage::disk(config('filesystems.employee_files'))->put('firm/stamp.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        \App\Models\Firm::current()->forceFill(['stamp_signature_path' => 'firm/stamp.png'])->save();
        $this->get(route('finance.print', $invoice))->assertOk()->assertSee('<img class="inv-stamp" src="data:image/png;base64,', false)
            ->assertSee('body.lh .inv-stamp { display: block; }', false);

        $file = $this->get(route('finance.download', $invoice))->assertOk()->baseResponse->getFile()->getPathname();
        $reader = new Reader;
        $reader->open($file);
        $cells = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells[] = array_map(fn ($c) => $c->getValue(), $row->cells);
            }
        }
        $reader->close();
        $flat = collect($cells)->flatten()->map(fn ($x) => (string) $x)->all();
        foreach (['TAX INVOICE', 'Bill To :', 'Invoice No :', '26/27-400', 'Sub Total', 'Service Charges @ 8.5%', 'IGST @ 18%', 'Grand Total', 'Rupees Six Lakh Forty Four Thousand Five Hundred Twelve Only', 'Authorised Signatory'] as $text) {
            $this->assertContains($text, $flat, $text);
        }
        // Working formulas: the charges summed, qty × rate, the tax on the total.
        $formulas = array_values(preg_grep('/^=/', $flat));
        $this->assertNotEmpty(preg_grep('/^=SUM\(G\d+:G\d+\)$/', $formulas), implode(' ', $formulas));
        $this->assertNotEmpty(preg_grep('/^=D\d+\*F\d+$/', $formulas), implode(' ', $formulas));
        $this->assertNotEmpty(preg_grep('/^=G\d+\*18%$/', $formulas), implode(' ', $formulas));
    }

    public function test_tax_choices(): void
    {
        $taxes = fn (string $mode) => MasterInvoice::totals(['items' => [['description' => 'x', 'amount' => '1000']], 'tax_mode' => $mode, 'tax_rate' => 18]);
        $this->assertSame([['CGST @ 9%', 90.0], ['SGST @ 9%', 90.0]], $taxes('cgst_sgst')['taxes']);
        $this->assertSame(1180.0, $taxes('cgst_sgst')['grand_total']);
        $this->assertSame([['IGST @ 18%', 180.0], ['Less: IGST @ 18% (SEZ Exemption)', -180.0]], $taxes('sez')['taxes']);
        $this->assertSame(1000.0, $taxes('sez')['grand_total']);
        $this->assertSame(1000.0, $taxes('none')['grand_total']);

        $this->post(route('finance.store'), $this->songwon(['tax_mode' => 'sez']));
        $this->get(route('finance.show', FinanceInvoice::sole()))->assertSee('SEZ Exemption')->assertSee('Declaration');
    }

    public function test_checks_and_the_next_invoice_starts_from_the_last(): void
    {
        $this->post(route('finance.store'), $this->songwon(['items' => [['description' => 'Labour', 'qty' => 'ten', 'rate' => '5']], 'other_items' => []]))
            ->assertSessionHasErrors(['v.items.0.qty' => 'Charges, line 1: Qty must be a number.']);
        $this->post(route('finance.store'), $this->songwon(['items' => [], 'other_items' => []]))->assertSessionHasErrors('v.items');
        $this->post(route('finance.store'), $this->songwon());
        $this->post(route('finance.store'), $this->songwon())->assertSessionHasErrors('invoice_no');

        // A new one for the company starts from this one; the number is the next after it.
        $this->get(route('finance.index')); // past the refused save's typed-in values
        $this->get(route('finance.create', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('26/27-401')->assertSee('Thermax Onsite Energy Solutions Limited')->assertSee('Started from invoice 26/27-400');

        $invoice = FinanceInvoice::sole();
        $this->put(route('finance.update', $invoice), $this->songwon(['service_rate' => '0', 'other_items' => [], 'tax_mode' => 'none']))->assertRedirect(route('finance.show', $invoice));
        $this->assertSame('485193.00', $invoice->fresh()->total);
        $this->delete(route('finance.destroy', $invoice))->assertRedirect(route('finance.index'))->assertSessionHas('undo');
        $this->assertSoftDeleted($invoice);
    }

    public function test_a_company_and_month_fill_the_customer_and_the_charges(): void
    {
        $this->get(route('finance.create', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('Thermax Onsite')->assertSee('24AADCT2702L1ZI')->assertSee('Gujarat (24)')->assertSee('C/O Songwon')->assertSee('value="PO-77"', false)->assertSee('From Firm details:')->assertSee('AD270326115647Y')->assertDontSee('Period / duration');

        $sheet = SalarySheet::create(['company_id' => $this->company->id, 'month' => '2026-08-01', 'generated_at' => now()]);
        $payslip = fn (array $attributes) => Payslip::create($attributes + [
            'salary_sheet_id' => $sheet->id, 'company_id' => $this->company->id, 'employee_id' => Employee::factory()->create(['company_id' => $this->company->id])->id,
            'month' => '2026-08-01', 'pay_frequency' => 'monthly', 'total_deductions' => 0, 'net_pay' => 0,
        ]);
        $payslip(['attendance' => ['paid_days' => 31, 'holidays' => 1], 'gross_earnings' => 31500,
            'earnings' => [['key' => 'basic', 'amount' => 31000], ['key' => 'overtime', 'amount' => 500]],
            'deductions' => [['key' => 'pf', 'amount' => 1200]], 'employer' => [['key' => 'employer_esi', 'amount' => 0]]]);

        $this->get(route('finance.create', ['company' => $this->company->uuid, 'month' => '2026-08']))->assertOk()
            ->assertSee('Charges filled in from the salary sheet of August 2026')
            ->assertViewHas('values', fn (array $v) => array_column($v['items'], 'description') === ['Manpower Supply Charges Aug 26', 'PH for Aug 26', 'Employers PF Contribution @ 13%']
                && $v['items'][0]['amount'] === '30000' && $v['other_items'][0]['amount'] === '500' && $v['service_rate'] === 8.5 && $v['tax_mode'] === 'igst');
        $this->get(route('finance.create', ['company' => $this->company->uuid, 'month' => '2026-07']))->assertOk()->assertSee('No salary sheet for July 2026 yet');
    }

    public function test_firm_and_company_details_are_set_once_and_used_on_invoices(): void
    {
        $this->put(route('firm.update'), ['establishment_name' => 'Srympex Staffing Pvt Ltd', 'mail_type' => 'html', 'sac_code' => '998511', 'hsn_code' => '', 'lut_no' => 'LUT-2', 'msme_no' => 'MSME-2', 'service_category' => 'Manpower Recruitment Agency'])
            ->assertSessionHasNoErrors();
        $this->get(route('firm.index'))->assertSee('Tax and invoice details')->assertSee('value="LUT-2"', false);
        $this->put(route('company.update', $this->company), ['establishment_name' => 'Thermax Onsite', 'gst_no' => '24AAACT3910D1ZY', 'po_no' => '303636'])->assertSessionHasNoErrors();
        $this->assertSame('303636', $this->company->fresh()->po_no);

        $this->get(route('finance.create', ['company' => $this->company->uuid]))->assertSee('value="303636"', false)->assertSee('value="24AAACT3910D1ZY"', false);
        $this->post(route('finance.store'), $this->songwon(['po_no' => '303636']))->assertSessionHasNoErrors();
        $invoice = FinanceInvoice::sole();
        $this->assertSame(['sac' => '998511', 'hsn' => '', 'lut' => 'LUT-2', 'msme' => 'MSME-2', 'category' => 'Manpower Recruitment Agency'], $invoice->values['issuer']);

        // A later change at the firm leaves the invoice as it was issued.
        \App\Models\Firm::current()->update(['lut_no' => 'LUT-3']);
        $this->get(route('finance.show', $invoice))->assertSee('LUT-2')->assertDontSee('LUT-3')->assertSee('PO No : 303636')->assertDontSee('HSN Code');
    }

    public function test_the_company_gst_state_code_is_kept_and_used_on_invoices(): void
    {
        // Left blank: taken from the GST No.
        $this->put(route('company.update', $this->company), ['establishment_name' => 'Thermax Onsite', 'gst_no' => '24AAACT3910D1ZY', 'state' => 'Gujarat'])->assertSessionHasNoErrors();
        $this->assertSame('24', $this->company->fresh()->gst_state_code);
        $this->put(route('company.update', $this->company), ['establishment_name' => 'Thermax Onsite', 'gst_no' => '24AAACT3910D1ZY', 'gst_state_code' => 'Guj'])
            ->assertSessionHasErrors(['gst_state_code' => 'The GST State Code is 2 digits, e.g. 24 for Gujarat.']);
        $this->put(route('company.update', $this->company), ['establishment_name' => 'Thermax Onsite', 'gst_no' => '', 'gst_state_code' => '27', 'state' => 'Maharashtra'])->assertSessionHasNoErrors();
        $this->assertSame('27', $this->company->fresh()->gst_state_code);
        $this->get(route('company.index'))->assertSee('GST State Code');

        // A new customer's invoice: the state with its code, and CGST + SGST within Srympex's state (27).
        $this->get(route('finance.create', ['company' => $this->company->uuid]))->assertOk()
            ->assertViewHas('values', fn (array $v) => $v['bill_state'] === 'Maharashtra (27)' && $v['tax_mode'] === 'cgst_sgst');
    }

    public function test_users_need_the_director_to_give_them_finance(): void
    {
        $user = User::factory()->user([$this->company])->create();
        $this->actingAs($user)->get(route('finance.index'))->assertForbidden();

        $user->forceFill(['permissions' => ['finance.index' => 'read']])->save();
        $this->actingAs($user->fresh())->get(route('finance.index'))->assertOk()->assertDontSee(route('finance.create'));
        $this->post(route('finance.store'), $this->songwon())->assertSessionHas('error');
        $this->assertSame(0, FinanceInvoice::count());
    }
}
