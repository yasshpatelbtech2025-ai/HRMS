<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Models\User;
use App\Services\Finance\InvoiceFormats;
use App\Services\Finance\Sheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FinanceInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\RequireTwoFactor::class);
        Carbon::setTestNow('2026-11-16 10:00:00');
        $this->admin = User::factory()->create();
    }

    /** Every format, filled with its own template's rows, gives the template's grand total. */
    public function test_every_format_rebuilds_its_template(): void
    {
        foreach (array_keys(InvoiceFormats::all()) as $key) {
            $spec = InvoiceFormats::find($key);
            $expected = Sheet::open(InvoiceFormats::template($spec))->value($spec['total']);
            $this->assertEqualsWithDelta((float) $expected, InvoiceFormats::total($spec, InvoiceFormats::defaults($spec)), 0.02, $key);
        }
    }

    public function test_a_new_invoice_starts_from_the_template_with_the_next_number(): void
    {
        $this->actingAs($this->admin)->get(route('finance.index'))->assertOk()->assertSee('Godrej Agrovet (Dahej)')->assertSee('No invoices yet.');
        $this->get(route('finance.create', 'godrej'))->assertOk()
            ->assertSee('26/27-365')->assertSee('GODREJ AGROVET LIMITED')->assertSee('Label Printing Operator')->assertSee('2026-11-16');
        $this->get(route('finance.create', 'no-such-format'))->assertNotFound();
    }

    private function godrej(array $rows, string $no = '26/27-400'): array
    {
        $spec = InvoiceFormats::find('godrej');
        $fields = InvoiceFormats::defaults($spec)['fields'];
        $fields['F5'] = $no;
        $fields['F6'] = '2026-11-10';

        return ['fields' => $fields, 'blocks' => [$rows]];
    }

    public function test_saving_works_out_the_total_and_the_sheet_grows_with_the_rows(): void
    {
        $rows = [];
        for ($i = 1; $i <= 12; $i++) {
            $rows[] = ['kind' => 'supply', 'B' => 'Labour Supply - Oct 26', 'C' => "Helper $i", 'D' => 'Dahej', 'E' => '10', 'F' => '1,000'];
        }
        $rows[] = ['kind' => 'ot', 'B' => 'OT - Oct 26', 'C' => '', 'D' => '', 'E' => '5', 'F' => '100'];
        $rows[] = ['kind' => 'supply', 'B' => '', 'C' => '', 'D' => '', 'E' => '', 'F' => '']; // empty: skipped

        $this->actingAs($this->admin)->post(route('finance.store', 'godrej'), $this->godrej($rows))->assertRedirect();
        $invoice = FinanceInvoice::sole();
        // 12 × 10 × 1000 + 5 × 100 = 120500, plus IGST 18%.
        $this->assertSame(['26/27-400', '2026-11-10', 'GODREJ AGROVET LIMITED', '142190.00'], [$invoice->invoice_no, $invoice->invoice_date->toDateString(), $invoice->customer, $invoice->total]);
        $this->assertCount(13, $invoice->values['blocks'][0]);

        $this->get(route('finance.show', $invoice))->assertOk()->assertSee('Helper 12')->assertSee('1,42,190');

        $response = $this->get(route('finance.download', $invoice))->assertOk();
        $file = $response->baseResponse->getFile()->getPathname();
        $sheet = Sheet::open($file);
        $this->assertSame('Helper 12', $sheet->value('C28'));
        $this->assertSame('E17+E18+E19+E20+E21+E22+E23+E24+E25+E26+E27+E28', $sheet->formula('E30'));
        $this->assertSame('E29', $sheet->formula('E31'));
        $this->assertEqualsWithDelta(142190, $sheet->value('G35'), 0.001);
        $zip = new \ZipArchive;
        $zip->open($file);
        $this->assertStringContainsString("'Sep-26'!\$A\$3:\$G\$44", $zip->getFromName('xl/workbook.xml'));
        $this->assertFalse($zip->locateName('xl/calcChain.xml'));
        $zip->close();

        // The next one starts from this one, with the next number.
        $this->get(route('finance.create', 'godrej'))->assertOk()->assertSee('26/27-401')->assertSee('Helper 12');
    }

    public function test_numbers_are_checked_and_invoice_numbers_are_not_used_twice(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('finance.store', 'godrej'), $this->godrej([['kind' => 'supply', 'B' => 'Labour', 'E' => 'ten', 'F' => '1']]))
            ->assertSessionHasErrors(['blocks.0.0.E' => 'Attendance / OT hours (row 1) must be a number.']);
        $this->post(route('finance.store', 'godrej'), $this->godrej([]))->assertSessionHasErrors('blocks');

        $this->post(route('finance.store', 'godrej'), $this->godrej([['kind' => 'supply', 'B' => 'Labour', 'E' => '1', 'F' => '1']]));
        $this->post(route('finance.store', 'godrej'), $this->godrej([['kind' => 'supply', 'B' => 'Labour', 'E' => '1', 'F' => '1']]))
            ->assertSessionHasErrors(['fields.F5' => 'Invoice 26/27-400 is already used.']);

        $invoice = FinanceInvoice::sole();
        $this->put(route('finance.update', $invoice), $this->godrej([['kind' => 'supply', 'B' => 'Labour', 'E' => '2', 'F' => '50']]))->assertRedirect(route('finance.show', $invoice));
        $this->assertSame('118.00', $invoice->fresh()->total);

        $this->delete(route('finance.destroy', $invoice))->assertRedirect(route('finance.index'));
        $this->assertSoftDeleted($invoice);
    }

    public function test_rallis_overtime_rate_and_an_annexure_without_a_number(): void
    {
        $this->actingAs($this->admin);
        $spec = InvoiceFormats::find('rallis-c44');
        $values = InvoiceFormats::defaults($spec);
        $this->assertSame(['133.63', '134.63', '133.63'], array_column($values['blocks'][0], 'ot_rate'));
        $values['fields']['G2'] = '26/27-500';
        $values['blocks'][0] = [['B' => 'A Person', 'C' => 'Fitter', 'D' => '1000', 'E' => '26', 'G' => '10', 'ot_rate' => '150']];
        $this->post(route('finance.store', 'rallis-c44'), $values);
        // 26000 + 1500, plus 18%.
        $this->assertSame('32450.00', FinanceInvoice::sole()->total);

        $annexure = InvoiceFormats::defaults(InvoiceFormats::find('wwss-guest-house-annexure'));
        $annexure['fields']['F9'] = '20000';
        $this->post(route('finance.store', 'wwss-guest-house-annexure'), $annexure)->assertSessionHasNoErrors();
        $this->assertSame([null, '21000.00'], [FinanceInvoice::latest('id')->first()->invoice_no, FinanceInvoice::latest('id')->first()->total]);
    }

    public function test_users_need_the_director_to_give_them_finance(): void
    {
        $user = User::factory()->user([Company::factory()->create()])->create();
        $this->actingAs($user)->get(route('finance.index'))->assertForbidden();

        $user->forceFill(['permissions' => ['finance.index' => 'read']])->save();
        $this->actingAs($user->fresh())->get(route('finance.index'))->assertOk()->assertDontSee(route('finance.create', 'godrej'));
        $this->post(route('finance.store', 'godrej'), $this->godrej([['kind' => 'supply', 'B' => 'x', 'E' => '1', 'F' => '1']]))->assertSessionHas('error');
        $this->assertSame(0, FinanceInvoice::count());
    }
}
