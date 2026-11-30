<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Position;
use App\Models\User;
use App\Support\Letters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LettersTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());

        $company = Company::factory()->create(['establishment_name' => 'Thermax Dahej - TOESL', 'city' => 'Dahej']);
        $this->employee = Employee::factory()->create([
            'company_id' => $company->id, 'first_name' => 'Himanshu', 'last_name' => 'Mistry', 'gender' => 'male',
            'date_of_joining' => '2026-06-16', 'aadhar_card_no' => '961192784731', 'uan_code' => '101255088576',
            'position_id' => Position::create(['company_id' => $company->id, 'name' => 'Second Class Boiler Operator', 'details' => '', 'is_active' => true])->id,
        ]);
        $this->employee->addresses()->create(['type' => 'present', 'address_line_1' => '1756, Vejalpur, Nizamwadi', 'city' => 'Bharuch', 'state' => 'Gujarat']);
        $this->employee->familyMembers()->create(['relation' => 'father', 'full_name' => 'Mistry Hasmukhbhai']);
        foreach (['basic' => 13585, 'hra' => 5434, 'allowance' => 7811, 'bonus_amount' => 6132] as $element => $monthly) {
            $this->employee->salaryElements()->create(['element' => $element, 'monthly' => $monthly, 'yearly' => $monthly * 12]);
        }
    }

    public function test_letters_tab_fills_in_the_employee(): void
    {
        $this->get(route('employees.letters'))->assertOk()->assertSee('Letters')->assertSee('Choose an employee');

        $this->get(route('employees.letters', ['employee' => $this->employee->uuid, 'letter' => 'appointment']))
            ->assertOk()
            ->assertSee('Himanshu Mistry')
            ->assertSee('S/o Mistry Hasmukhbhai')
            ->assertSee('Thermax Dahej')
            ->assertSee('Second Class Boiler Operator')
            ->assertSee('value="31132"', false) // 32962 gross − 1630 PF − 200 PT
            ->assertSee('ગુજરાતી (Gujarati)')
            ->assertSee('हिंदी (Hindi)');

        // A letter with only English has no language choice to make.
        $this->get(route('employees.letters', ['employee' => $this->employee->uuid, 'letter' => 'warning']))
            ->assertOk()->assertSee('What happened')->assertSee('class="hidden"', false);
    }

    public function test_the_salary_structure_deducts_esic_as_payroll_does_for_the_site(): void
    {
        // Standard method: gross 26,830 is over ₹21,000, so no ESIC.
        $this->assertSame(0.0, (float) Letters::structure($this->employee->fresh())['lines']['esic']);

        // Wage register with ESIC on basic: basic 13,585 is under ₹21,000, so 0.75% of it.
        \App\Models\PayrollSetting::updateOrCreate(['company_id' => $this->employee->company_id], ['calculation_method' => 'wage_register', 'esi_effect_on' => 'basic']);
        $lines = Letters::structure($this->employee->fresh())['lines'];
        $this->assertEquals(102, $lines['esic']);
        $this->assertEquals(1630, $lines['pf']);
    }

    public function test_every_letter_prints_in_each_of_its_languages(): void
    {
        foreach (Letters::LETTERS as $letter => $definition) {
            foreach ($definition['languages'] as $language) {
                $values = Letters::defaults($this->employee, $letter);
                $values['relieved_on'] = '2026-10-31';
                $this->post(route('employees.letters.print'), ['letter' => $letter, 'language' => $language, 'employee' => $this->employee->uuid, 'v' => $values, 'letterhead' => 1])
                    ->assertOk()->assertSee($values['name']);
            }
        }
    }

    public function test_appointment_letter_in_english_gujarati_and_hindi(): void
    {
        $values = Letters::defaults($this->employee, 'appointment');
        $post = fn ($language) => $this->post(route('employees.letters.print'), ['letter' => 'appointment', 'language' => $language, 'employee' => $this->employee->uuid, 'v' => $values]);

        $post('en')->assertOk()
            ->assertSee('LETTER OF EMPLOYMENT')
            ->assertSeeText('on or before 16th June 2026')
            ->assertSeeText('Rs. 31132/- (Rupees Thirty One Thousand One Hundred Thirty Two Only)')
            ->assertSee('Thermax Dahej')
            ->assertSee('ANNEXURE-A')
            ->assertSee('32,962')
            ->assertSee('1,630')
            ->assertSee('101255088576');

        $post('gu')->assertOk()->assertSee('રોજગાર પત્ર')->assertSee('એકત્રીસ હજાર એક સો બત્રીસ માત્ર')->assertSee('16/06/2026');
        $post('hi')->assertOk()->assertSee('रोजगार पत्र')->assertSee('इकतीस हजार एक सौ बत्तीस मात्र');

        // Hindi is not offered for the retainer employment letter.
        $this->post(route('employees.letters.print'), ['letter' => 'employment', 'language' => 'hi', 'employee' => $this->employee->uuid, 'v' => []])
            ->assertSessionHasErrors('language');
    }

    public function test_warning_and_relieving_letters_use_what_was_typed(): void
    {
        $this->post(route('employees.letters.print'), ['letter' => 'warning', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => [
            'place' => 'Bharuch', 'date' => '2024-06-20', 'title' => 'Mr.', 'name' => 'Jaydeep Patel', 'subject' => 'Warning Letter for Misconduct',
            'incident' => 'engaged in a physical spat with a worker', 'incident_date' => '2024-06-19',
        ]])->assertOk()->assertSeeText('The complaint alleges that you have engaged in a physical spat with a worker on 19-June-2024.')->assertSee('contenteditable="true" spellcheck="false" data-key="name">Jaydeep Patel<', false);

        $this->post(route('employees.letters.print'), ['letter' => 'relieving', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => [
            'date' => '2025-12-17', 'title' => 'Mr.', 'name' => 'Balvant Gohil', 'relieved_on' => '2025-11-30', 'settled' => 0,
        ]])->assertOk()->assertSeeText('with effect from closing office hours of 30th November, 2025')->assertDontSee('full and final settlement');
    }

    public function test_others_types_in_a_letter_for_someone_not_in_the_hrms(): void
    {
        $this->get(route('employees.letters'))->assertSee('Others (type in the company and details)');
        // A switch at the top: a letter for an employee in the HRMS, or a new one with every detail typed in.
        $this->get(route('employees.letters', ['letter' => 'offer']))->assertOk()->assertSeeInOrder(['Employee in the HRMS', 'New letter (not in the HRMS)', 'Letter'])
            ->assertSee(e(route('employees.letters', ['letter' => 'offer', 'language' => 'en', 'company' => 'others'])), false);
        $this->get(route('employees.letters', ['company' => 'others', 'letter' => 'offer']))
            ->assertOk()->assertSee('not in the HRMS')->assertSee('Company name and place')->assertSee('name="others" value="1"', false)->assertDontSee('Himanshu');

        foreach (Letters::LETTERS as $letter => $definition) {
            foreach ($definition['languages'] as $language) {
                $this->post(route('employees.letters.print'), ['others' => 1, 'letter' => $letter, 'language' => $language, 'v' => ['annexure' => 1]])
                    ->assertOk()
                    ->assertSee('<body class="blank lh">', false)
                    ->assertDontSee('Himanshu')
                    ->assertDontSee('data-key="salary">0<', false);
            }
        }

        $this->post(route('employees.letters.print'), ['others' => 1, 'letter' => 'offer', 'language' => 'en', 'v' => [
            'name' => 'Chaudhari Sumanbhai', 'work_location' => 'Abbott Healthcare Pvt Ltd', 'salary' => 35048, 'designation' => 'Operator',
        ]])->assertOk()->assertSeeText('Dear Chaudhari Sumanbhai,')->assertSeeText('Your work location will be Abbott Healthcare Pvt Ltd')
            ->assertSeeText('You will be paid Rs 35048/-')->assertSee('data-key="joining_date"></span>', false);

        $this->post(route('employees.letters.print'), ['others' => 1, 'letter' => 'appointment', 'language' => 'en', 'v' => ['annexure' => 1, 'hra' => 5000]])
            ->assertSee('ANNEXURE-A')->assertSee('5,000')->assertSee('data-key="name"></span>', false);
        $this->post(route('employees.letters.print'), ['others' => 1, 'letter' => 'experience', 'language' => 'en', 'v' => []])->assertSeeText('He/She');
        // Otherwise the employee is still needed.
        $this->post(route('employees.letters.print'), ['letter' => 'offer', 'language' => 'en'])->assertSessionHasErrors('employee');
    }

    public function test_amounts_in_words(): void
    {
        $this->assertSame('Fourteen Thousand Five Hundred Eighty Five Only', Letters::words(14585));
        $this->assertSame('One Lakh Two Thousand Only', Letters::words(102000));
        $this->assertSame('ત્રેવીસ હજાર પાંચ સો પંચાસી માત્ર', Letters::words(23585, 'gu'));
        $this->assertSame('तेईस हजार पांच सौ पचासी मात्र', Letters::words(23585, 'hi'));
        $this->assertSame('ત્રીસ હજાર માત્ર', Letters::words(30000, 'gu'));
    }

    public function test_letters_print_on_the_letterhead_or_without_it(): void
    {
        $values = Letters::defaults($this->employee, 'offer');
        $this->post(route('employees.letters.print'), ['letter' => 'offer', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => $values])
            ->assertOk()->assertSee('<body class="lh">', false)->assertSee('images/srympex-letterhead.png')->assertSee('Letterhead')
            // On screen as A4 sheets: nothing runs over the letterhead's footer.
            ->assertSee('window.paginateLetter', false)->assertSee('size: A4 portrait', false)
            // The closing, stamp and signatory move to the next page together, never split over the footer.
            ->assertSee('class="sign" data-keep', false);
        $this->post(route('employees.letters.print'), ['letter' => 'offer', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => $values, 'paper' => 'plain'])
            ->assertOk()->assertSee('<body class="">', false)->assertDontSee('class="head"', false)
            // Without the letterhead the top keeps the letterhead's blank space (40 mm), so the letter starts at the same place.
            ->assertSee('padding: 40mm 20mm 20mm', false)->assertSee('plain\u0022:[40,20]', false);
    }

    public function test_a_letter_is_emailed_as_a_pdf_with_what_was_changed_on_the_page(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->employee->update(['email' => 'himanshu@example.com']);
        $values = Letters::defaults($this->employee, 'offer');
        $request = ['letter' => 'offer', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => $values];

        // The letter's page has the Email button, with the employee's email and another address to choose from.
        $this->post(route('employees.letters.print'), $request)->assertOk()
            ->assertSee('Email this letter')->assertSee('himanshu@example.com')->assertSee('Other emails (one or more, separated by commas)');

        $this->postJson(route('employees.letters.email'), $request + ['to' => ['hr@client.example', 'not-an-email']])->assertUnprocessable()->assertJsonValidationErrors('to.1');
        $this->postJson(route('employees.letters.email'), $request + ['to' => ['hr@client.example', 'himanshu@example.com'], 'paper' => 'plain', 'edits' => ['A', 'B']])
            ->assertOk()->assertJsonFragment(['message' => 'The letter is being emailed to hr@client.example, himanshu@example.com as a PDF. It goes out within a minute.']);

        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendLetter::class, fn ($job) => $job->to === ['hr@client.example', 'himanshu@example.com']
            && $job->letter['letter'] === 'offer' && $job->letter['employee_id'] === $this->employee->id
            && $job->letter['letterhead'] === false && $job->letter['edits'] === ['A', 'B']);
    }

    public function test_the_pdf_page_has_the_letter_with_its_edits_and_nothing_else(): void
    {
        $pdf = app(\App\Services\LetterPdf::class);
        $letter = ['letter' => 'offer', 'language' => 'en', 'values' => Letters::defaults($this->employee, 'offer'), 'employee_id' => $this->employee->id,
            'blank' => false, 'letterhead' => true, 'stamp' => false, 'edits' => []];
        $html = $pdf->html($letter);
        $this->assertStringNotContainsString('class="bar"', $html);
        $this->assertStringNotContainsString('Email this letter', $html);
        $this->assertStringContainsString('<img class="lh-img" src="data:image/png;base64,', $html);
        $this->assertStringContainsString('Himanshu Mistry', $html);

        // The text typed on the page replaces each value in order, as text only.
        $count = preg_match_all('#class="fill\b#', $html);
        $edits = array_fill(0, $count, 'same');
        $edits[0] = "Line 1\nLine 2";
        $edits[1] = '<img src="file:///C:/inetpub/hrms/.env"> Ravi';
        $edited = \App\Services\LetterPdf::withEdits($html, $edits);
        $this->assertStringNotContainsString('<img src="file:', $edited);
        $this->assertStringContainsString('&lt;img src=&quot;file:///C:/inetpub/hrms/.env&quot;&gt; Ravi', $edited);
        $this->assertSame($count - 2, substr_count($edited, '>same</'), 'every other value is the edited text');
        $this->assertTrue(str_contains($edited, '>Line 1<br>Line 2</p>') || str_contains($edited, '>Line 1 Line 2</span>'), 'lines kept in the address, one line in a value');

        // A different number of values (the letter changed): nothing is replaced.
        $this->assertSame($html, \App\Services\LetterPdf::withEdits($html, ['only one']));
    }

    public function test_the_letter_goes_from_the_letters_mail_account_with_the_pdf(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->mock(\App\Services\LetterPdf::class, fn ($mock) => $mock->shouldReceive('render')->once()->andReturn('%PDF-1.4 test'));

        (new \App\Jobs\SendLetter(['letter' => 'offer', 'language' => 'en', 'values' => [], 'employee_id' => $this->employee->id,
            'blank' => false, 'letterhead' => true, 'stamp' => false, 'edits' => []], 'hr@client.example', null, 'Hello', auth()->id()))
            ->handle(app(\App\Services\LetterPdf::class));

        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\LetterMail::class, fn ($mail) => $mail->hasTo('hr@client.example')
            && $mail->title === 'Offer letter (one page) — Himanshu Mistry' && $mail->pdf === '%PDF-1.4 test'
            && $mail->filename === 'offer-letter-one-page-'.\Illuminate\Support\Str::slug($this->employee->employee_code).'-himanshu-mistry.pdf');
        $this->assertTrue(\App\Models\ActivityLog::where('event', 'emailed')->where('description', 'Emailed the Offer letter (one page) to hr@client.example')->exists());
        $this->assertArrayHasKey('letters', \App\Models\Firm::MAIL_PURPOSES);
    }

    public function test_transfer_letters_and_the_hindi_one_page_letter(): void
    {
        $this->employee->update(['phone' => '9408069439']);
        $values = ['transfer_to' => 'Gopin, Kamrej', 'transfer_from' => '2026-09-01', 'designation' => 'Safety Officer', 'salary' => 35000] + Letters::defaults($this->employee, 'transfer');
        $this->post(route('employees.letters.print'), ['letter' => 'transfer', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => $values])
            ->assertOk()->assertSeeText('with effect from 01 September 2026, you are hereby transferred to Gopin, Kamrej, and your designation will be Safety Officer.')
            ->assertSeeText('Rs. 35,000/- (Rupees Thirty Five Thousand Only) per month')->assertSee('9408069439')->assertSee('Employee Acknowledgement');
        $this->post(route('employees.letters.print'), ['letter' => 'transfer-same', 'language' => 'en', 'employee' => $this->employee->uuid, 'v' => Letters::defaults($this->employee, 'transfer-same')])
            ->assertOk()->assertSeeText('Your existing monthly take-home remuneration shall remain unchanged')->assertDontSeeText('Rupees');

        // Hindi only: the letter opens in Hindi.
        $this->get(route('employees.letters', ['employee' => $this->employee->uuid, 'letter' => 'appointment-short', 'language' => 'en']))->assertOk()->assertSee('value="hi"', false);
        $this->post(route('employees.letters.print'), ['letter' => 'appointment-short', 'language' => 'hi', 'employee' => $this->employee->uuid, 'v' => ['daily_wage' => 1231] + Letters::defaults($this->employee, 'appointment-short')])
            ->assertOk()->assertSee('नियुक्ति पत्र')->assertSee('1231')->assertSee('16/06/2026')->assertSee('स्वीकृति');
    }
    public function test_the_new_labour_code_letter(): void
    {
        $this->employee->update(['ip_number' => '3712345678']);
        $values = Letters::defaults($this->employee, 'appointment-lc');
        $this->assertSame(['Shri', 'Mistry Hasmukhbhai', '101255088576 / 3712345678', 'Basic Rs. 13,585 per month', 'Dahej'],
            [$values['honorific'], $values['guardian'], $values['uan_esic'], $values['wages'], $values['work_place']]);
        $this->assertStringContainsString('HRA Rs. 5,434 per month', $values['other_allowance_text']);
        $this->assertSame(['KDMAL1942716000', '35000443640000999'], [$values['pf_code'], $values['esi_code']]);
        $this->assertSame(['KDMAL1942716000', '35000443640000999'], [Letters::blank('appointment-lc')['pf_code'], Letters::blank('appointment-lc')['esi_code']]);

        $this->get(route('employees.letters', ['employee' => $this->employee->uuid, 'letter' => 'appointment-lc']))->assertOk()
            ->assertSee('Letter (New Labour Code)')->assertSee('Work order No.');
        $this->post(route('employees.letters.print'), ['letter' => 'appointment-lc', 'language' => 'en', 'employee' => $this->employee->uuid,
            'v' => ['work_order' => 'WO-4500123', 'skill' => 'Skilled'] + $values])
            ->assertOk()->assertSee('page-gap')->assertSeeInOrder(['PF Code', 'KDMAL1942716000', 'ESI Code', '35000443640000999', 'LETTER OF APPOINTMENT', 'rule 10 of the Gujarat Rules, 2025', 'Shri', 'Himanshu Mistry', 'Work Order No.', 'WO-4500123',
                'Part A', 'Mistry Hasmukhbhai', '961192784731', '101255088576 / 3712345678', 'Second Class Boiler Operator', 'Skilled', '16/06/2026', 'Basic Rs. 13,585 per month',
                'Part B', 'plant at', 'Dahej', 'for the duration of the above work order', 'clause 10', '7 days', 'ACCEPTANCE BY WORKER']);
    }
}
