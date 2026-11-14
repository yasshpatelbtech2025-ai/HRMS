<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\JoiningForm;
use App\Models\JoiningLink;
use App\Models\User;
use App\Notifications\NewJoinerSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JoiningFormTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->hr = User::factory()->create();
    }

    private function link(): string
    {
        return JoiningLink::renew($this->hr->id)->token;
    }

    /**
     * Everything a new employee fills in on the joining form.
     */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'first_name' => 'Ravi', 'middle_name' => 'Kumar', 'last_name' => 'Patel',
            'gender' => 'male', 'email' => 'ravi@example.com', 'phone' => '9876543210',
            'date_of_birth' => '1998-05-12', 'marital_status' => 'married', 'country' => 'India',
            'permanent_address_is_present' => '1',
            'addresses' => ['present' => ['address_line_1' => '4 Gandhi Nagar', 'city' => 'Bharuch', 'village' => 'Dahej', 'district' => 'Bharuch', 'state' => 'Gujarat']],
            'aadhar_card_no' => '1234 5678 9012', 'pan_card_no' => 'abcde1234f', 'uan_code' => '100200300400',
            'ip_number' => '3100123456', 'nominee_name' => 'Sita Patel', 'nominee_relationship' => 'Spouse',
            'photo' => UploadedFile::fake()->image('me.jpg', 120, 150),
            'aadhar_attachment' => UploadedFile::fake()->create('aadhar.pdf', 50, 'application/pdf'),
            'pan_attachment' => UploadedFile::fake()->create('pan.pdf', 50, 'application/pdf'),
            'bank_passbook' => UploadedFile::fake()->create('passbook.pdf', 50, 'application/pdf'),
            'uan_document' => UploadedFile::fake()->create('uan.pdf', 50, 'application/pdf'),
            'nominee_document' => UploadedFile::fake()->create('nominee.pdf', 50, 'application/pdf'),
            'bank_name' => 'SBI', 'account_number' => '00112233445566', 'ifsc_code' => 'sbin0001234',
            'blood_group' => 'O+', 'is_disabled' => '0',
            'qualifications' => ['12th' => ['school' => 'GSEB', 'passing_year' => '2016', 'percentage' => '68']],
            'job_status' => 'experience',
            'experiences' => [['company_name' => 'Acme Chem', 'designation' => 'Helper', 'total_years_worked' => '3']],
            'family' => ['spouse' => ['full_name' => 'Sita Patel']],
        ], $overrides);
    }

    public function test_the_form_opens_only_with_the_current_link(): void
    {
        $this->get('/join/'.str_repeat('a', 40))->assertNotFound();

        $old = $this->link();
        $new = $this->link();

        $this->get(route('joining.create', $old))->assertNotFound();
        $this->post(route('joining.store', $old), $this->payload())->assertForbidden();
        $this->get(route('joining.create', $new))->assertOk()
            ->assertSeeInOrder(['Basic Info', 'Address info', 'Employee Docs', 'PF Nomination (Form 2)', 'Passport No', 'Bank Info', 'Medical Info', 'Qualification details', 'Family Detail'])
            ->assertDontSee('Salary info')
            ->assertDontSee('name="company_id"', false)
            ->assertDontSee('name="date_of_joining"', false)
            ->assertDontSee('name="nfc_card_no"', false);
    }

    public function test_a_new_employee_sends_their_details(): void
    {
        $token = $this->link();

        $this->post(route('joining.store', $token), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('joining.done', $token));

        $form = JoiningForm::sole();
        $this->assertNull($form->employee_id);
        $this->assertSame('Ravi Kumar Patel', $form->full_name);
        $this->assertSame('123456789012', $form->data['aadhar_card_no']);
        $this->assertSame('ABCDE1234F', $form->data['pan_card_no']);
        $this->assertArrayNotHasKey('company_id', $form->data);
        Storage::disk('local')->assertExists($form->files['uan_document']);
        Storage::disk('local')->assertExists($form->files['nominee_document']);

        // Identity and bank numbers are not stored readable.
        $this->assertStringNotContainsString('123456789012', DB::table('joining_forms')->value('data'));

        $this->get(route('joining.done', $token))->assertOk()->assertSee('Thank you');
    }

    public function test_every_active_login_is_emailed_about_a_new_joiner(): void
    {
        Notification::fake();
        $user = User::factory()->user([Company::factory()->create()])->create();
        $inactive = User::factory()->create(['is_active' => false]);
        $demo = User::factory()->create(['is_demo' => true]);

        $this->post(route('joining.store', $this->link()), $this->payload())->assertSessionHasNoErrors();

        Notification::assertSentTo([$this->hr, $user], NewJoinerSubmitted::class, function (NewJoinerSubmitted $notification) {
            $mail = $notification->toMail($this->hr);
            $this->assertSame('New joiner: Ravi Kumar Patel', $mail->subject);
            $this->assertSame(route('employees.joiners'), $mail->actionUrl);
            $this->assertContains('1 new joiner is waiting for approval.', $mail->outroLines);

            return true;
        });
        Notification::assertNotSentTo([$inactive, $demo], NewJoinerSubmitted::class);
    }

    public function test_the_dashboard_shows_how_many_new_joiners_wait(): void
    {
        $this->actingAs($this->hr);
        $this->get(route('dashboard'))->assertOk()->assertSee('No new employees waiting for approval');

        $token = $this->link();
        $this->post(route('joining.store', $token), $this->payload());
        $this->post(route('joining.store', $token), $this->payload(['email' => 'second@example.com']));

        $this->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['2', 'new employees waiting for approval'])
            ->assertSee(route('employees.joiners', ['status' => 'pending']), false);
    }

    public function test_the_joining_form_has_the_add_employee_checks(): void
    {
        $this->post(route('joining.store', $this->link()), $this->payload(['pan_card_no' => '123', 'ifsc_code' => 'X', 'company_id' => 99, 'uan_document' => null,
            'photo' => null, 'aadhar_attachment' => null, 'pan_attachment' => null, 'bank_passbook' => null]))
            ->assertSessionHasErrors(['pan_card_no', 'ifsc_code', 'uan_document', 'photo', 'aadhar_attachment', 'pan_attachment', 'bank_passbook'])
            ->assertSessionDoesntHaveErrors(['company_id', 'date_of_joining']);

        $this->assertSame(0, JoiningForm::count());
    }

    public function test_the_joining_form_needs_the_permanent_address(): void
    {
        $token = $this->link();
        $this->get(route('joining.create', $token))->assertSee(':required="! permanentSame"', false);

        // Not the same as present: the permanent address itself is needed.
        $this->post(route('joining.store', $token), $this->payload(['permanent_address_is_present' => '0']))
            ->assertSessionHasErrors(['addresses.permanent.address_line_1', 'addresses.permanent.city', 'addresses.permanent.district', 'addresses.permanent.state'])
            ->assertSessionDoesntHaveErrors('addresses.permanent.village');

        // The same as present: the present address is needed.
        $this->post(route('joining.store', $token), $this->payload(['addresses' => ['present' => ['address_line_1' => '', 'city' => '', 'state' => '']]]))
            ->assertSessionHasErrors(['addresses.present.address_line_1', 'addresses.present.city', 'addresses.present.state'])
            ->assertSessionDoesntHaveErrors('addresses.permanent.city');
        $this->assertSame(0, JoiningForm::count());

        $this->post(route('joining.store', $token), $this->payload(['permanent_address_is_present' => '0',
            'addresses' => ['permanent' => ['address_line_1' => '12 Main Road', 'city' => 'Surat', 'district' => 'Surat', 'state' => 'Gujarat']]]))
            ->assertSessionHasNoErrors();
        $this->assertSame('Surat', JoiningForm::sole()->data['addresses']['permanent']['city']);
    }

    public function test_hr_adds_a_new_joiner_as_an_employee(): void
    {
        $company = Company::factory()->create();
        $this->post(route('joining.store', $this->link()), $this->payload());
        $form = JoiningForm::sole();

        $this->actingAs($this->hr);
        $this->get(route('employees.joiners'))->assertOk()->assertSee('Ravi Kumar Patel')->assertSee('Add as employee');

        // Add employee shows only what HR fills in.
        $this->get(route('employees.create', ['joining' => $form->uuid]))->assertOk()
            ->assertSee('Ravi Kumar Patel')
            ->assertSee('Company and joining date')
            ->assertSee('name="company_id"', false)
            ->assertSee('name="date_of_joining"', false)
            ->assertSee('Salary info')
            ->assertSee('name="joining_form" value="'.$form->uuid.'"', false)
            ->assertDontSee('name="first_name"', false)
            ->assertDontSee('name="aadhar_card_no"', false)
            ->assertDontSee('Statutory Info')
            ->assertDontSee('Family Detail');

        // HR sends the company, joining date and salary; everything else comes from the joining form.
        $submitted = [
            'joining_form' => $form->uuid, 'company_id' => $company->id, 'date_of_joining' => '2026-11-01',
            'salary' => ['basic' => ['monthly' => '15000']],
        ];
        $this->post(route('employees.store'), $submitted)->assertSessionHasNoErrors()->assertRedirect(route('employees.index'));

        $employee = Employee::sole();
        $this->assertSame('Ravi Kumar Patel', $employee->full_name);
        $this->assertTrue($employee->company->is($company));
        $this->assertSame('123456789012', $employee->aadhar_card_no);
        $this->assertSame('SBIN0001234', $employee->ifsc_code);
        $this->assertTrue($employee->permanent_address_is_present);
        $this->assertSame('Dahej', $employee->address('permanent')->village);
        $this->assertSame('Acme Chem', $employee->experiences->sole()->company_name);
        $this->assertSame('Sita Patel', $employee->familyMembers->sole()->full_name);
        $this->assertSame(15000.0, (float) $employee->salaryElements->sole()->monthly);
        foreach (['photo_path', 'aadhar_attachment_path', 'pan_attachment_path', 'bank_passbook_path'] as $column) {
            Storage::disk('local')->assertExists($employee->{$column});
        }
        Storage::disk('local')->assertExists($employee->uan_document_path);
        Storage::disk('local')->assertExists($employee->nominee_document_path);
        $this->assertStringStartsWith("employees/{$employee->uuid}/", $employee->uan_document_path);

        $form->refresh();
        $this->assertTrue($form->employee->is($employee));
        Storage::disk('local')->assertMissing($form->directory());

        // It can't be added twice.
        $this->get(route('employees.create', ['joining' => $form->uuid]))->assertNotFound();
        $this->post(route('employees.store'), ['joining_form' => $form->uuid] + $submitted)->assertSessionHasErrors('joining_form');
    }

    public function test_a_joining_form_that_fails_a_check_shows_that_section_to_hr(): void
    {
        // Sent before the scans were mandatory, and the email is now another employee's.
        $this->post(route('joining.store', $this->link()), $this->payload());
        $form = JoiningForm::sole();
        $form->update(['files' => collect($form->files)->except('aadhar_attachment')->all()]);
        Employee::factory()->create(['email' => 'ravi@example.com']);

        $this->actingAs($this->hr);
        $submitted = ['joining_form' => $form->uuid, 'company_id' => Company::factory()->create()->id, 'date_of_joining' => '2026-11-01'];
        $this->from(route('employees.create', ['joining' => $form->uuid]))->post(route('employees.store'), $submitted)
            ->assertSessionHasErrors(['aadhar_attachment', 'email'])
            ->assertSessionDoesntHaveErrors(['pan_attachment', 'uan_document']);

        // Back on the form: those two sections show, with the rest of their details kept.
        $this->from(route('employees.create', ['joining' => $form->uuid]))->followingRedirects()->post(route('employees.store'), $submitted)->assertOk()
            ->assertSee('Basic Info')
            ->assertSee('name="first_name"', false)
            ->assertSee('value="Ravi"', false)
            ->assertSee('Employee Docs')
            ->assertDontSee('Statutory Info');
    }

    public function test_without_a_joining_form_add_employee_still_needs_the_documents(): void
    {
        $this->actingAs($this->hr);

        $this->post(route('employees.store'), ['first_name' => 'X'])->assertSessionHasErrors(['uan_document', 'nominee_document', 'photo', 'aadhar_attachment', 'pan_attachment', 'bank_passbook']);
    }

    public function test_joining_forms_download_as_excel_and_csv(): void
    {
        $this->post(route('joining.store', $this->link()), $this->payload());
        $this->actingAs($this->hr);

        $this->get(route('employees.joiners.export', 'xlsx'))->assertOk();
        $csv = $this->get(route('employees.joiners.export', 'csv'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Aadhar No', $csv);
        $this->assertStringContainsString('123456789012', $csv);
        $this->assertStringContainsString('12th: GSEB, 2016, 68', $csv);
        $this->assertStringContainsString('Pending', $csv);
    }

    public function test_hr_manages_the_link(): void
    {
        $this->actingAs($this->hr);

        $this->post(route('employees.joiners.link'))->assertRedirect();
        $token = JoiningLink::current()->token;
        $this->get(route('employees.joiners'))->assertSee(route('joining.create', $token))
            ->assertSee('x-on:click="copy()"', false)
            ->assertDontSee('@js(', false);

        $this->actingAs(User::factory()->user()->create())->post(route('employees.joiners.link.disable'))->assertRedirect();
        $this->assertNull(JoiningLink::current());
        auth()->logout();
        $this->get(route('joining.create', $token))->assertNotFound();
    }

    public function test_only_admins_delete_a_joining_form(): void
    {
        $this->post(route('joining.store', $this->link()), $this->payload());
        $form = JoiningForm::sole();

        $this->actingAs(User::factory()->user()->create())->delete(route('employees.joiners.destroy', $form))->assertRedirect();
        $this->assertSame(1, JoiningForm::count());

        $this->actingAs($this->hr)->delete(route('employees.joiners.destroy', $form))->assertRedirect();
        $this->assertSame(0, JoiningForm::count());
        Storage::disk('local')->assertMissing($form->directory());
    }

    public function test_aadhar_uan_and_esic_take_exactly_their_number_of_digits(): void
    {
        $token = $this->link();
        $this->get(route('joining.create', $token))->assertOk()
            ->assertSee('name="aadhar_card_no"', false)->assertSee('maxlength="12"', false)->assertSee('maxlength="10"', false)->assertSee('pattern="[0-9]{10}"', false);

        foreach ([['aadhar_card_no', '12345678901'], ['aadhar_card_no', '1234567890123'], ['uan_code', '10020030040'], ['uan_code', '1002003004001'],
            ['ip_number', '310012345'], ['ip_number', '31001234567'], ['ip_number', '31001234AB']] as [$field, $value]) {
            $this->post(route('joining.store', $token), $this->payload([$field => $value]))->assertSessionHasErrors($field);
        }
        $this->assertSame(0, JoiningForm::count());

        // Spaces are fine.
        $this->post(route('joining.store', $token), $this->payload(['ip_number' => ' 31 0012 3456', 'uan_code' => '1002 0030 0400']))->assertSessionHasNoErrors();
        $this->assertSame('3100123456', JoiningForm::sole()->data['ip_number']);
    }

    public function test_the_joiner_fills_in_the_pf_nomination_and_prints_it(): void
    {
        $token = $this->link();
        $this->get(route('joining.create', $token))->assertOk()
            ->assertSee('PF Nomination (Form 2)')
            ->assertSee('name="pf_nomination[epf][0][name]"', false);
        $this->get(route('joining.pf-nomination', $token))->assertNotFound();

        $this->post(route('joining.store', $token), $this->payload(['pf_nomination' => [
            'father_or_husband' => 'Mohan Patel', 'place' => 'Bharuch',
            'epf' => [['name' => 'Sita Patel', 'relationship' => 'Wife', 'share' => '60%'], ['name' => 'Asha Patel', 'relationship' => 'Mother', 'share' => '40%'], ['name' => '']],
            'eps' => [['name' => 'Sita Patel', 'relationship' => 'Wife', 'date_of_birth' => '1999-02-03'], ['name' => '', 'address' => '']],
        ]]))->assertRedirect(route('joining.done', $token));

        $this->get(route('joining.done', $token))->assertSee('Print my PF nomination (Form 2)');
        $this->get(route('joining.pf-nomination', $token))->assertOk()
            ->assertSee('NOMINATION AND DECLARATION FORM')->assertSee('RAVI KUMAR PATEL')->assertSee('Mohan Patel')
            ->assertSeeInOrder(['PART – A (EPF)', 'Sita Patel', 'Wife', '60%', 'Asha Patel', 'Mother', '40%', 'PART – B (EPS)', 'Sita Patel', '03/02/1999'])
            ->assertSee('4 Gandhi Nagar, Dahej, Bharuch');

        // Blank rows are not kept, and the nomination goes on to the employee HR adds.
        $form = JoiningForm::sole();
        $this->actingAs($this->hr)->post(route('employees.store'), ['joining_form' => $form->uuid, 'company_id' => Company::factory()->create()->id, 'date_of_joining' => '2026-11-01'])
            ->assertSessionHasNoErrors();
        $employee = Employee::sole();
        $this->assertCount(2, $employee->pf_nomination['epf']);
        $this->assertCount(1, $employee->pf_nomination['eps']);
        $this->assertNotSame('Mohan Patel', DB::table('employees')->value('pf_nomination'), 'stored encrypted');

        $this->get(route('employees.pf-nomination', $employee))->assertOk()->assertSee('Asha Patel')->assertSee('01/11/2026')->assertSee($employee->company->establishment_name);
        $this->get(route('employees.edit', $employee))->assertOk()
            ->assertSee('name="pf_nomination[epf][1][name]" type="text"  value="Asha Patel"', false)
            ->assertSee(route('employees.pf-nomination', $employee));
        $this->get(route('employees.show', $employee))->assertSee('PF Form 2');

        // Another browser cannot print it.
        auth()->logout();
        $this->flushSession();
        $this->get(route('joining.pf-nomination', $token))->assertNotFound();
    }

    public function test_left_blank_the_nomination_comes_from_the_nominee_and_family(): void
    {
        $token = $this->link();
        $this->post(route('joining.store', $token), $this->payload(['family' => ['father' => ['full_name' => 'Mohan Patel']]]))->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('pf_nomination', array_filter(JoiningForm::sole()->data));

        $this->get(route('joining.pf-nomination', $token))->assertOk()
            ->assertSee('Mohan Patel')
            ->assertSeeInOrder(['PART – A (EPF)', 'Sita Patel', 'Spouse', '100%', 'PART – B (EPS)', 'Sita Patel', 'Spouse']);

        $this->actingAs($this->hr)->post(route('employees.store'), ['joining_form' => JoiningForm::sole()->uuid, 'company_id' => Company::factory()->create()->id, 'date_of_joining' => '2026-11-01']);
        $employee = Employee::sole();
        $this->assertNull($employee->pf_nomination);
        $this->get(route('employees.edit', $employee))->assertSee('name="pf_nomination[epf][0][name]" type="text"  value="Sita Patel"', false);
    }
}
