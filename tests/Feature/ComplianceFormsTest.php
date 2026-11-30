<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ComplianceFormValue;
use App\Models\ComplianceRegisterEntry;
use App\Models\Employee;
use App\Models\MedicalExamination;
use App\Models\SalaryAdvance;
use App\Models\Shift;
use App\Models\User;
use App\Services\Attendance\PunchProcessor;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ComplianceFormsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-07 12:00:00');
        Storage::fake('local');
        $this->actingAs(User::factory()->create());

        $parent = Company::factory()->create(['establishment_name' => 'Srympex']);
        $this->company = Company::factory()->create(['establishment_name' => 'PI Industry', 'parent_company_id' => $parent->id, 'district' => 'Bharuch']);
        $shift = Shift::factory()->for($this->company)->create(['name' => 'General', 'timings' => ['GS' => ['start' => '09:00', 'end' => '18:00']], 'ot_after_hours' => 9]);
        $this->employee = Employee::factory()->create([
            'company_id' => $this->company->id, 'shift_id' => $shift->id, 'first_name' => 'Gopal', 'last_name' => 'Bhat', 'employee_code' => '0001',
            'gender' => 'male', 'date_of_birth' => '1994-09-01', 'date_of_joining' => '2026-07-01', 'weekly_leave_day' => 'sunday',
            'pay_frequency' => 'daily', 'daily_rate' => 959.29, 'uan_code' => '101209880378', 'works_on_hazardous_process' => true,
            'nominee_name' => 'Rooplal Rao Bhat', 'nominee_relationship' => 'Father',
        ]);
        $this->employee->familyMembers()->create(['relation' => 'father', 'full_name' => 'Rooplal Rao Bhat', 'is_nominee' => true, 'date_of_birth' => '1960-01-01']);

        foreach (['2026-09-01' => ['09:00', '18:00'], '2026-09-02' => ['09:00', '20:00']] as $date => [$in, $out]) {
            foreach (['in' => $in, 'out' => $out] as $type => $time) {
                $this->employee->attendances()->create(['company_id' => $this->company->id, 'punched_at' => "{$date} {$time}", 'work_date' => $date, 'type' => $type]);
            }
        }
        app(PunchProcessor::class)->process($this->employee->fresh('shift'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-02'));
        SalaryAdvance::create(['company_id' => $this->company->id, 'employee_id' => $this->employee->id, 'amount' => 2000, 'salary_month' => '2026-09-01', 'advance_date' => '2026-09-03']);
        $this->post(route('payroll.generate'), ['company_id' => $this->company->id, 'salary_month' => '2026-09']);
    }

    private function form(string $form, array $query = []): TestResponse
    {
        return $this->get(route('compliance.forms.show', [$this->company, $form] + $query));
    }

    public function test_forms_page_lists_acts_and_contract_labour_forms(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid]))
            ->assertOk()
            ->assertSeeInOrder(['To Do List', 'Forms', 'Company compliance', 'PI Industry'])
            ->assertSeeInOrder(['GUJARAT FORMS', 'MP FORMS', 'CONTRACT LABOUR ACT 1970', 'FACTORY ACT 1948', 'EMPLOYMENT EXCHANGE ACT 1959', 'PAYMENT OF BONUS ACT 1965',
                'PF ACT 1952', 'WC ACT 1923', 'MATERNITY ACT 1961', 'POLICE VERIFICATION'])
            ->assertSeeInOrder(['Form 13 - Register of Persons Employed', 'Form 14 - Employment Card', 'Form 15 - Service Certificate', 'Form 15 - Adult Register',
                'Form 16 - Muster Roll', 'Form 17 - Register of Wages', 'Form 18 - Register of Leave with Wages', 'Form 19 - Wage Slip', 'Form 23 - Register of Over Time',
                'Form A 1 - Labour Welfare Fund', 'Form D - Equal Remuneration Act', 'Form 5 - PT', 'Form A - Employee Register', 'Form B - Wage Register',
                'Form C - Register of Advance', 'Form C - Register of Recovery', 'Form D - Muster Roll', 'Form B PH', 'Form 6 - ESIC', 'Form 4 - Employee Register',
                'Form 1 - Register of Wages, Overtime'])
            ->assertDontSee('Form 5 - Wage Slip')->assertDontSee('Form E - Leave with Wage Register')->assertDontSee('LABOUR WALFARE FUND ACT')->assertDontSee('PT ACT 1976');

        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'mp']))
            ->assertOk()->assertSeeInOrder(['Form 16 - Wage Register (Form XI)', 'Form 5 - Muster Roll (Form V)', 'Form 14 - OT Register (Form IV)', 'Form 32 - Accident Register',
                'Form 1 - Fine Register', 'Form 22 - Advance Register', 'Form 2 - Deduction of Damage or Loss Register', 'Form 16 - Employment Card (Form XIV)',
                'Form 13 - Register of Workman', 'Form D - Equal Remuneration', 'Form 15 - Service Certificate', 'Form 12 - Wage Slip']);

        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'labour-code']))
            ->assertOk()->assertSeeInOrder(['NEW LABOUR CODE FORMS', 'Form 1 - Register of Wages', 'Form IV - Employee Register', 'Form V - Wage Slip', 'Form 13 - Register of Workers',
                'Form 14 - Attendance Register', 'Form 17 - Register of Adult Workers', 'Form 18 - Identity Card', 'Form 19 - Register for Leave with Wages', 'Form 20 - Leave Card',
                'Letter (New Labour Code)', 'Form 27 - Experience Certificate'])
            ->assertSee(e(route('employees.letters', ['letter' => 'appointment-lc', 'company' => $this->company->uuid])), false);

        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'contract-labour-act']))
            ->assertOk()->assertSeeInOrder(['Form A - Half-yearly return', 'coming soon', 'FORM V - LICENCE APPLY'])->assertDontSee('FORM 23 - OVERTIME REGISTER');

        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'factory-act']))
            ->assertOk()->assertSeeInOrder(['Form 5 - Certificate of Fitness', 'Form 25 - Half Yearly Return', 'Form 27-A',
                'Form 29', 'Form 30', 'Form 32 - Health register', 'Form 33', 'coming soon', 'Identity card register', 'Identity card'])
            ->assertSee(route('employees.id-cards'), false);

        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'wc']))
            ->assertOk()->assertDontSee('WC ACT 1923 forms are coming soon.');
    }

    public function test_every_built_form_shows_prints_and_downloads(): void
    {
        $september = ['month' => '2026-09'];
        $forms = [
            // Gujarat set.
            'gj-form-13' => [[], ['Form XIII', 'Register of Workmen Employed by Contractor', 'Gopal Bhat', '01-09-1994', 'Male', '01-07-2026']],
            'gj-form-14' => [$september, ['Employment Card', 'Gopal Bhat', '959.29 per day', 'From 01-07-2026']],
            'gj-form-15-service' => [[], ['Form XV', 'Service Certificate', 'Gopal Bhat', '01-09-1994', 'Rooplal Rao Bhat', '01-07-2026', 'Till date', '959.29 per day']],
            'gj-form-15-adult' => [$september, ['Register of Adult Workers', 'Gopal Bhat', '01-09-1994', 'Male', 'Rooplal Rao Bhat', '01-07-2026', 'General']],
            'gj-form-16' => [$september, ['Muster Roll', 'September 2026', 'Gopal Bhat', 'Rooplal Rao Bhat', 'P', 'P']],
            'gj-form-28' => [$september, ['Muster Roll', 'Form No. 28', 'September 2026', 'Total man-days paid for', 'Gopal Bhat', '01-07-2026', '01-09-2026', 'P/PH = Present on a public holiday']],
            'gj-form-17' => [$september, ['Form-17, Register Of Wages', 'Contractor Name', 'Client Name', 'PI Industry', 'Wage Month', 'September 2026', 'Earnings', 'Deductions', 'Basic Salary', 'Bonus 8.33%', 'Gross Salary', 'OT Hrs', 'PF @12%', 'L.W.F', 'PH OT Hrs (Present)', 'Net Salary Payable', 'Gopal Bhat', '0001', '1,918.58', 'Total']],
            'gj-form-18' => [['year' => 2026], ['Form 18', 'Register of Leave with Wages', 'Gopal Bhat', 'Rooplal Rao Bhat', '01-07-2026', 'Sep 2026', '2', 'Total']],
            'gj-form-19' => [$september, ['Wages Slip', '0001', 'September 2026', 'Gopal Bhat', 'Basic + DA', '1,918.58', 'Net Pay']],
            'gj-form-20' => [$september, ['Register of Deductions for Damage or Loss', 'No deduction for damage or loss — NIL — for the month of September 2026', 'Add Row']],
            'gj-form-21' => [$september, ['Register of Fines', 'No fines — NIL — for the month of September 2026', 'Add Row']],
            'gj-form-22' => [$september, ['Register of Advance', 'Gopal Bhat', '03-09-2026 — 2,000.00', 'Salary advance']],
            'gj-form-23' => [$september, ['Register of Overtime', 'Gopal Bhat', '02 (2)', '2']],
            'gj-form-13a' => [$september, ['Form No. 13', 'Overtime register for exempted workers', 'Gopal Bhat', '02 (2)']],
            'gj-form-a1' => [$september, ['Form – A : 1', '31-12-2026', 'PI Industry', '1', '6.00', '12.00', '18.00']],
            'gj-form-d-er' => [$september, ['Equal Remuneration Act', 'Form D', 'Rule 6', 'Total number of workers employed', '1', 'Total number of men workers employed', '1']],
            'gj-form-5-pt' => [$september, ['Form - V', 'Returns of Tax Payable by Employer', 'Range up to Rs 12,000/-']],
            'gj-form-a' => [$september, ['Form A', 'Employee Register', 'Principal Employer Name', 'PI Industry', 'Employee Code', '0001', 'Gopal', 'Bhat', 'Male', 'Rooplal Rao Bhat', '01-09-1994', 'Indian', '01-07-2026', '101209880378']],
            'gj-form-b' => [$september, ['FORM B', 'FORMAT FOR WAGE REGISTER', 'SEPTEMBER 2026', 'Earnings', 'Deduction', 'Empl Code', 'OT / PH Wages / Arrears', 'Employer Share PF / Welfare Fund', '0001', 'Gopal Bhat', 'Male', '959.29', '2', '1,918.58']],
            'gj-form-c-advance' => [$september, ['Form C', 'Register of Advance', 'PI Industry', '0001', 'Gopal Bhat', 'Advance', 'Salary advance', '03-09-2026', '2,000.00']],
            'gj-form-c-damage' => [$september, ['Form C', 'Register of Damage or Loss', 'Register of Damage or Loss — NIL — for the month of September 2026']],
            'gj-form-c-fine' => [$september, ['Form C', 'Register of Fine', 'Register of Fine — NIL']],
            'gj-form-c-recovery' => [$september, ['Form C', 'Register of Recoveries', 'Gopal Bhat', 'Salary advance']],
            'gj-form-d' => [$september, ['Form D', 'Attendance Register', 'PI Industry', 'Present Days', 'Gopal Bhat', 'Male', 'P', 'P']],
            'gj-form-b-ph' => [$september, ['Form B PH', 'PH Wage Register', 'Public holiday wages — NIL — for the month of September 2026']],
            'gj-form-6' => [$september, ['Form - 6', 'Register of Employees', 'Contribution period', 'April 2026 to September 2026']],
            'gj-form-4' => [$september, ['Form IV', 'Employee Register', 'PI Industry', '0001', 'Gopal', 'Bhat', 'Male', 'Rooplal Rao Bhat', '01-09-1994', 'Indian', '01-07-2026', '101209880378']],
            'gj-form-1' => [$september, ['Form I', 'Register of Wages, Overtime, Fine, Deduction for Damage and Loss', 'Gopal Bhat', 'Daily', '01-09-2026', '30-09-2026', '2', '959.29', '1,918.58']],
            // MP set.
            'mp-form-xi' => [$september, ['Form XI', 'The Madhya Pradesh Contract Labour Rules, 1973', 'Register of Wages', '0001', 'Gopal Bhat', 'Rooplal Rao Bhat', '01-09-1994', '01-07-2026', '2', '959.29', '1,918.58']],
            'mp-form-v' => [$september, ['Form V', 'Muster Roll', 'Gopal Bhat', 'Rooplal Rao Bhat', 'M', 'P', 'P']],
            'mp-form-iv' => [$september, ['Form IV', 'Register of Overtime', '0001', 'Gopal Bhat', 'Male', '02 (2)']],
            'mp-form-32' => [['year' => 2026], ['Form 32', 'Register of Accidents and Dangerous Occurrences', 'No accidents recorded in 2026', 'Add Row']],
            'mp-form-i' => [$september, ['Form I', 'Register of Fine', 'No fines — NIL — for the month of September 2026', 'Add Row']],
            'mp-form-xxii' => [$september, ['Form XXII', 'Register of Advances', '0001', 'Gopal Bhat', '03-09-2026 — 2,000.00']],
            'mp-form-ii' => [$september, ['Form II', 'Register of Deduction for Damage or Loss', 'NIL', 'Add Row']],
            'mp-form-xiv' => [$september, ['Form XIV', 'The Madhya Pradesh Contract Labour Rules, 1973', 'Employment Card', 'Gopal Bhat']],
            'mp-form-xiii' => [[], ['Form XIII', 'Register of Workman Employed by Contractor', 'Gopal Bhat', '32 / M', 'Rooplal Rao Bhat', '01-07-2026']],
            'mp-form-d' => [$september, ['Equal Remuneration Act', 'Form D', 'Total number of workers employed']],
            'mp-form-xv' => [[], ['Form XV', 'Service Certificate', 'Gopal Bhat']],
            'mp-form-xii' => [$september, ['Form XII', 'The Madhya Pradesh Contract Labour Rules, 1973', 'Wage Slip', 'Gopal Bhat', '0001', 'Rooplal Rao Bhat', 'Basic Wages', '1,918.58', 'Gross Wages Payable', '2,158.40']],
            // New labour code set.
            'lc-form-1' => [$september, ['Form 1', 'Register of Wages, Overtime, Fine', 'Name of the Employer', 'PI Industry', '0001', 'Gopal Bhat', 'Daily', '01-09-2026', '30-09-2026', '2', '959.29', '1,918.58', 'NIL']],
            'lc-form-4' => [$september, ['Form IV', 'Employee Register', 'PI Industry', '0001', 'Gopal', 'Bhat', 'Rooplal Rao Bhat', '01-09-1994', '101209880378']],
            'lc-form-5' => [$september, ['FORM V (See rule 52) - Central Rules - Wage Code', 'FORM XVI (See rule 72(2))', 'WAGE SLIP', 'Work Location', 'PI Industry', 'Name of employee', 'Gopal Bhat', 'Rooplal Rao Bhat', '101209880378', 'Rate of Wages payable', '959.29', 'Total attendance / Unit of work done', 'Gross wages payable', 'PF Adjustment', 'Net wages Paid']],
            'lc-form-13' => [$september, ['Form 13', 'Register of Workers, Wages', 'Attendance', '0001', 'Gopal Bhat', '1,918.58', 'NIL']],
            'lc-form-14' => [$september, ['Form 14', 'Attendance Register (Muster Roll)', 'Gopal Bhat', 'Rooplal Rao Bhat', '01-07-2026', 'P', 'P']],
            'lc-form-17' => [$september, ['Form 17', 'Register of Adult Workers', 'Gopal Bhat', '01-09-1994', 'Male', 'Rooplal Rao Bhat', '01-07-2026']],
            'lc-form-18' => [$september, ['Form 18', 'Identity Card', 'PI Industry', 'Gopal Bhat', '01-09-1994', '01-07-2026', '0001']],
            'lc-form-19' => [['year' => 2026], ['Form 19', 'Register for Leave with Wages', 'Gopal Bhat', 'MALE', 'Rooplal Rao Bhat', 'Sep 2026', '0.1', 'Total']],
            'lc-form-20' => [['year' => 2026], ['Form 20', 'Leave Card', '0001', 'Gopal Bhat', '2026', '2', '0.1', '01-09-2026', '30-09-2026']],
            'lc-form-27' => [[], ['Form 27', 'Experience Certificate of Contract Employee', 'PI Industry', 'Gopal Bhat', '101209880378', '0001', '01-07-2026', 'Till date']],
            // TOESL set.
            'toesl-wages' => [$september, ['Wages Sheet', 'From 01-09-2026 To 30-09-2026 (Monthly)', 'Highly Skilled', 'No. of Paid Days', 'Gopal Bhat', '959.29', '1,918.58']],
            'toesl-attendance' => [$september, ['ATTENDANCE REGISTER', 'PI Industry', 'Total Payable days', 'Gopal Bhat', 'Total']],
            // Other acts.
            'form-25-half-yearly' => [['month' => 'december', 'year' => 2026], ['Form No. 25', 'Half Yearly Return', 'December, 2026', 'PI Industry', 'Srympex', 'Bharuch', '2']],
            'gratuity-form-f' => [[], ['NOMINATION', 'Gopal Bhat', 'Rooplal Rao Bhat', 'Father', '100%', 'STATEMENT']],
        ];

        foreach ($forms as $form => [$query, $see]) {
            $this->form($form, $query)->assertOk()->assertSeeInOrder(['Print', 'Download PDF'])->assertSeeInOrder($see);
            $this->form($form, $query + ['output' => 'print'])->assertOk()->assertSee('window.print()', false)->assertDontSee('Add Row');
            $pdf = $this->form($form, $query + ['output' => 'pdf'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), "{$form} PDF");
        }

        foreach (['form-a', 'form-e', 'form-23', 'form-5-pt'] as $old) {
            $this->form($old)->assertNotFound();
        }
    }

    public function test_muster_rolls_follow_the_pay_cycle(): void
    {
        // A 23rd–22nd cycle (Laxmi): October is 23 Sep – 22 Oct, as on Attendance and the salary.
        \App\Support\PayCycle::choose($this->company->id, CarbonImmutable::parse('2026-10-01'), 23);
        foreach (['2026-09-23' => 'P', '2026-10-22' => 'P', '2026-10-25' => 'A'] as $date => $code) {
            \App\Models\AttendanceDay::create(['company_id' => $this->company->id, 'employee_id' => $this->employee->id, 'work_date' => $date, 'code' => $code]);
        }

        $this->form('gj-form-28', ['month' => '2026-10'])->assertOk()->assertSee('October 2026 (23 Sep – 22 Oct 2026)')->assertSee('23-09-2026')->assertSee('22-10-2026');
        foreach (['gj-form-d', 'gj-form-16', 'mp-form-v', 'lc-form-14'] as $form) {
            $html = $this->form($form, ['month' => '2026-10'])->assertOk()->assertSee('October 2026 (23 Sep – 22 Oct 2026)')->getContent();
            $this->assertSame(30, substr_count($html, '<th class="day">'), $form);
            $this->assertMatchesRegularExpression('#<th class="day">23(<br>W)?</th>(?:(?!<th class="day">).)*<th class="day">24#s', $html, $form);
        }
    }
    public function test_factory_act_forms_show_print_and_download(): void
    {
        $this->employee->update(['id_card_assigned_on' => '2026-07-05', 'ip_number' => '3712345678']);
        $exam = MedicalExamination::create([
            'company_id' => $this->company->id, 'employee_id' => $this->employee->id, 'examined_on' => '2026-08-20', 'result' => 'fit',
            'certifying_surgeon' => 'Dr. Mehta', 'signs_symptoms' => 'NIL', 'extended_until' => '2027-08-19',
            'details' => ['identification_marks' => 'Mole on left cheek', 'hazardous_process' => 'Chlorination', 'tests' => 'Blood, X-ray normal'],
        ]);
        $this->post(route('compliance.forms.entries', [$this->company, 'form-29-accidents']), ['rows' => [
            ['employee' => $this->employee->uuid, 'date' => '2026-09-14', 'time' => '10:30', 'place' => 'Boiler house', 'cause' => 'Slipped', 'nature' => 'Sprain', 'days_absent' => 3],
        ]])->assertSessionHasNoErrors();

        $forms = [
            'id-card-register' => [[], ['IDENTITY CARD REGISTER', 'PI Industry', 'Gopal Bhat', '01-09-1994', '01-07-2026', '05-07-2026']],
            'form-29-accidents' => [['year' => 2026], ['Register of accidents', 'Gopal Bhat (0001)', '3712345678', '14-09-2026', '10:30', 'Boiler house', 'Slipped', 'Sprain', '3']],
            'form-5-fitness-young' => [[], ['FORM NO. 5', '0001', 'Gopal Bhat', 'Rooplal Rao Bhat', 'Mole on left cheek', 'Fit', 'adult', 'DR. MEHTA']],
            'form-27a-fitness' => [[], ['FORM NO. 27-A', 'CERTIFICATE OF FITNESS', 'Gopal Bhat', 'Rooplal Rao Bhat', '31', 'Fit', '20-08-2026', '19-08-2027', 'NIL']],
            'form-30-special-fitness' => [[], ['FORM NO. 30', 'lead compounds', 'Gopal Bhat', 'Mole on left cheek', '20-08-2026', '19-08-2027']],
            'form-32-health-register' => [[], ['FORM NO. 32', 'Health Register', '0001', 'Gopal Bhat', '32 Years', 'Chlorination', '20-08-2026', 'NIL', 'Blood, X-ray normal', 'Fit', 'Dr. Mehta']],
            'factory-form-25' => [['month' => 'june', 'year' => 2026], ['Form No. 25', 'Half Yearly Return']],
        ];

        foreach ($forms as $form => [$query, $see]) {
            $this->form($form, $query)->assertOk()->assertSeeInOrder(['Print', 'Download PDF'])->assertSeeInOrder($see);
            $this->form($form, $query + ['output' => 'print'])->assertOk()->assertSee('window.print()', false)->assertDontSee('Add examination')->assertDontSee('Add Row');
            $pdf = $this->form($form, $query + ['output' => 'pdf'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), "{$form} PDF");
        }

        $this->form('form-27a-fitness')->assertSee('Examination : 20-08-2026')->assertSee('Add examination');
        $this->form('form-29-accidents', ['year' => 2025])->assertSee('No accidents recorded in 2025');
        $this->form('form-32-health-register', ['output' => 'print'])->assertSee('size: A4 landscape', false);
        $this->form('form-5-fitness-young', ['output' => 'print'])->assertSee('size: A4 portrait', false);
        $this->assertSame($exam->uuid, MedicalExamination::sole()->uuid);
    }

    public function test_medical_examinations_can_be_added_edited_and_deleted(): void
    {
        $this->post(route('compliance.examinations.store', $this->company), [
            '_modal' => 'examination-add', 'form' => 'form-27a-fitness', 'employee' => $this->employee->uuid, 'examined_on' => '2026-09-01',
            'result' => 'fit', 'certifying_surgeon' => 'Dr. Shah', 'details' => ['raw_materials' => 'Chlorine', 'unfit_on' => ''],
            'doc' => UploadedFile::fake()->create('cert.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $exam = MedicalExamination::sole();
        $this->assertSame(['raw_materials' => 'Chlorine'], $exam->details);
        Storage::disk('local')->assertExists($exam->signed_copy_path);
        $this->get(route('compliance.examinations.signed-copy', $exam))->assertOk();
        $this->form('form-32-health-register', ['employee' => $this->employee->uuid, 'exam' => $exam->uuid])->assertSee('Chlorine')->assertSee('Edit');

        $this->put(route('compliance.examinations.update', $exam), ['examined_on' => '2026-09-02', 'result' => 'unfit', 'details' => ['withdrawal_period' => '3 months']])
            ->assertSessionHasNoErrors();
        $this->assertSame('unfit', $exam->fresh()->result);
        $this->assertSame('3 months', $exam->fresh()->detail('withdrawal_period'));

        $this->post(route('compliance.examinations.store', $this->company), ['_modal' => 'examination-add', 'employee' => $this->employee->uuid, 'result' => 'maybe'])
            ->assertSessionHasErrors(['examined_on', 'result']);
        $this->post(route('compliance.forms.entries', [$this->company, 'form-29-accidents']), ['rows' => [['employee' => $this->employee->uuid, 'date' => '2026-12-01']]])
            ->assertSessionHasErrors('rows.0.date');

        $path = $exam->fresh()->signed_copy_path;
        $this->delete(route('compliance.examinations.destroy', $exam))->assertSessionHas('status');
        $this->assertSoftDeleted($exam);
        Storage::disk('local')->assertExists($path); // kept until the record is pruned
    }

    public function test_employment_exchange_er1_counts_staff_and_saves_fields(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'employment-exchange-act']))->assertOk()->assertSee('ER-1 - Quarterly Return');
        Employee::factory()->create(['company_id' => $this->company->id, 'gender' => 'female', 'date_of_joining' => '2026-08-10']);

        // Jul - Sep 2026: nobody on 30 Jun (both joined later), one man and one woman on 30 Sep.
        $this->form('er-1-quarterly-return', ['quarter' => 3, 'year' => 2026])->assertOk()
            ->assertSeeInOrder(['FORM ER-1', 'quarter ended', 'Sep-2026', 'PI Industry', 'Jun-2026', 'Sep-2026', 'MEN', '0', '1', 'WOMEN', '0', '1', 'TOTAL', '0', '2', 'Save']);

        $this->post(route('compliance.forms.values', [$this->company, 'er-1-quarterly-return']), [
            'period' => '2026-09', 'raw_data' => ['nature_of_business' => 'Chemicals', 'vacancies_occurred' => '3', 'shortage_1_post' => 'Boiler operator'],
        ])->assertSessionHasNoErrors();

        $this->form('er-1-quarterly-return', ['quarter' => 3, 'year' => 2026, 'output' => 'print'])->assertOk()
            ->assertSee('Chemicals')->assertSee('Boiler operator')->assertSee('size: A4 portrait', false)->assertDontSee('Save');
        $this->form('er-1-quarterly-return', ['quarter' => 2, 'year' => 2026])->assertDontSee('Chemicals');
        $pdf = $this->form('er-1-quarterly-return', ['quarter' => 3, 'year' => 2026, 'output' => 'pdf'])->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->form('er-1-quarterly-return')->assertSee('Dec-2026')->assertSee('counted as on today');
    }

    public function test_payment_of_bonus_act_forms(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'payment-of-bonus-act']))->assertOk()
            ->assertSeeInOrder(['Form A - Allocable Surplus', 'Form B - Set-On / Set-Off Bonus', 'Form C - Details of Bonus', 'Form D - Annual Return']);

        // Form A: columns 6 and 7 are worked out from the saved figures.
        $this->post(route('compliance.forms.values', [$this->company, 'bonus-form-a']), ['period' => '2026-2027', 'raw_data' => [1 => '1000000', 2 => '100000', 4 => '50000', 8 => '510000']])
            ->assertSessionHasNoErrors();
        $this->form('bonus-form-a', ['year' => 2026, 'output' => 'print'])->assertOk()
            ->assertSeeInOrder(['FORM A', 'Computation of allocable surplus', '31st March 2027', '1,000,000.00', '150,000.00', '850,000.00', '510,000.00']);

        $this->post(route('compliance.forms.values', [$this->company, 'bonus-form-b']), ['period' => '2026-2027', 'raw_data' => [2 => '510000', 3 => '400000']])->assertSessionHasNoErrors();
        $this->form('bonus-form-b', ['year' => 2026])->assertOk()->assertSee('2026 - 2027')->assertSee('110,000.00 (set on)');

        // Form C: September's payslip, and the deductions typed in.
        $id = $this->employee->id;
        $this->post(route('compliance.forms.values', [$this->company, 'bonus-form-c']), ['period' => '2026-2027', 'raw_data' => ["{$id}_puja" => '100', "{$id}_tax" => '50', "{$id}_paid_on" => '2027-04-10']])
            ->assertSessionHasNoErrors();
        $this->form('bonus-form-c', ['year' => 2026])->assertOk()
            ->assertSeeInOrder(['FORM C', 'April 2026 to March 2027', 'No. of working days in the year', '2', 'Gopal Bhat', 'Rooplal Rao Bhat', 'Yes', '2', '8.33%', '150.00'])
            ->assertSee('Save');
        $this->form('bonus-form-c', ['year' => 2026, 'output' => 'print'])->assertOk()->assertSee('10-04-2027')->assertSee('size: A4 landscape', false);
        $this->form('bonus-form-c', ['year' => 2025])->assertOk()->assertSee('No employees in this accounting year');

        $this->form('payment-bonus-form-d', ['year' => 2026])->assertOk()->assertSee('31st March 2027');
        foreach (['bonus-form-a', 'bonus-form-b', 'bonus-form-c', 'payment-bonus-form-d'] as $form) {
            $this->assertStringStartsWith('%PDF', $this->form($form, ['year' => 2026, 'output' => 'pdf'])->assertOk()->getContent(), $form);
        }
    }

    public function test_professional_tax_form_5(): void
    {
        // September's payslip: one employee below ₹12,000, no PT deducted.
        $this->form('gj-form-5-pt', ['month' => '2026-09'])->assertOk()
            ->assertSeeInOrder(['Form - V', 'Returns of Tax Payable by Employer', '30-09-2026', 'PI Industry', 'Range up to Rs 12,000/-', '1', '0', '0.00', 'Range from Rs. 12,000/- &amp; Above', '0', '200', '0.00', 'GRAND TOTAL'], false);
        $this->form('gj-form-5-pt', ['month' => '2026-08'])->assertSee('No salary has been generated for August 2026 yet');
        $this->assertStringStartsWith('%PDF', $this->form('gj-form-5-pt', ['month' => '2026-09', 'output' => 'pdf'])->assertOk()->getContent());
    }

    public function test_pf_act_statement_and_claim_forms(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'pf']))->assertOk()
            ->assertSeeInOrder(['PF ACT - Monthly contribution statement', 'Form 10C', 'Form 19 - Claim Form']);

        $this->form('pf-act', ['month' => '2026-09'])->assertOk()
            ->assertSeeInOrder(['PF Contribution Statement', 'September 2026', '0001', 'Gopal Bhat', '101209880378', 'ADMINISTRATION CHARGE (AC 2)', 'EDLI CHARGE (AC 21)', 'TOTAL PF', 'AC 1'])
            ->assertSee('Excel')->assertSee('Upload statement');
        $this->form('pf-act', ['month' => '2026-08'])->assertSee('No salary has been generated for August 2026 yet');
        $xlsx = $this->form('pf-act', ['month' => '2026-09', 'output' => 'xlsx'])->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('Content-Type'));
        $this->assertStringContainsString('Gopal Bhat', $this->form('pf-act', ['month' => '2026-09', 'output' => 'csv'])->streamedContent());
        $this->form('gj-form-5-pt', ['output' => 'xlsx'])->assertNotFound();

        $this->employee->update(['bank_name' => 'State Bank of India', 'account_number' => '30012345678', 'ifsc_code' => 'SBIN0001234', 'pan_card_no' => 'ABCDE1234F', 'phone' => '9876543210']);
        $this->post(route('compliance.forms.values', [$this->company, 'pf-form-19']), ['period' => 'employee:'.$this->employee->id, 'raw_data' => ['pf_account_no' => 'GJ/VAD/12345/678']])
            ->assertSessionHasNoErrors();

        $this->form('pf-form-19', ['employee' => $this->employee->uuid])->assertOk()
            ->assertSeeInOrder(['9876543210', "EMPLOYEES' PROVIDENT FUNDS SCHEME, 1952", 'Gopal Bhat', 'Rooplal Rao Bhat', '01-09-1994', 'PI Industry', 'GJ/VAD/12345/678', '101209880378', '01-07-2026', 'ABCDE1234F', '30012345678', 'State Bank of India', 'SBIN0001234'])
            ->assertSee('सदस्य का नाम');
        $this->form('pf-form-19', ['employee' => $this->employee->uuid, 'output' => 'print'])->assertSee('सदस्य का नाम')->assertSee('Personal Reasons');
        $this->form('pf-form-10c', ['employee' => $this->employee->uuid])->assertOk()
            ->assertSeeInOrder(['FORM 10C', "EMPLOYEES' PENSION SCHEME, 1995", 'GOPAL BHAT', '01/09/1994', 'Rooplal Rao Bhat', 'PI Industry', '01/07/2026', 'ROOPLAL RAO BHAT', '30012345678', 'STATE BANK OF INDIA']);

        // Form 2: nomination and declaration; the nominee from Family Detail, the account number typed in.
        $this->post(route('compliance.forms.values', [$this->company, 'pf-form-2']), ['period' => 'employee:'.$this->employee->id, 'raw_data' => ['pf_account_no' => 'GJ/VAD/12345/999', 'designation' => 'HR Manager']])
            ->assertSessionHasNoErrors();
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'pf']))->assertSee('Form 2 - Nomination and Declaration (EPF / EPS)');
        $this->form('pf-form-2', ['employee' => $this->employee->uuid, 'output' => 'print'])->assertOk()
            ->assertSeeInOrder(['FORM 2 (REVISED)', 'GOPAL BHAT', 'Rooplal Rao Bhat', '01-09-1994', 'GJ/VAD/12345/999', '101209880378', '01-07-2026',
                'PART - A (EPF)', 'Rooplal Rao Bhat', 'Father', '01-01-1960', '100%', 'PART B (EPS)', 'CERTIFICATE BY EMPLOYER', 'Gopal Bhat', 'HR Manager']);

        foreach (['pf-act' => ['month' => '2026-09'], 'pf-form-10c' => [], 'pf-form-2' => [], 'pf-form-19' => []] as $form => $query) {
            $this->assertStringStartsWith('%PDF', $this->form($form, $query + ['output' => 'pdf'])->assertOk()->getContent(), $form);
        }
    }

    public function test_maternity_act_forms(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'maternity']))->assertOk()
            ->assertSeeInOrder(['Form K - Abstract of Maternity Act', 'Form L - Annual Return (Maternity)', 'Form M - Maternity Benefit Details', 'Form N - Payment Details for Maternity']);

        $woman = Employee::factory()->create(['company_id' => $this->company->id, 'gender' => 'female', 'employment_type' => 'full_time', 'date_of_joining' => '2025-01-01']);
        Employee::factory()->create(['company_id' => $this->company->id, 'gender' => 'female', 'employment_type' => 'intern', 'date_of_joining' => '2025-01-01']);
        foreach (range(0, 159) as $i) {
            $woman->attendances()->create(['company_id' => $this->company->id, 'punched_at' => CarbonImmutable::parse('2026-01-01 09:00')->addDays($i), 'work_date' => CarbonImmutable::parse('2026-01-01')->addDays($i)->toDateString(), 'type' => 'in']);
        }

        $this->form('maternity-form-l', ['year' => 2026])->assertOk()
            ->assertSeeInOrder(['Form L', 'MATERNITY BENEFIT ACT', '31st Dec 2026', 'PI Industry', 'permanently employed', '1', 'not less than 160 days', '1', 'Save']);

        $this->post(route('compliance.forms.values', [$this->company, 'maternity-form-k']), ['period' => '2026-12', 'raw_data' => ['opened_on' => '01-04-2010', 'lady_doctor' => 'No']])
            ->assertSessionHasNoErrors();
        $this->form('maternity-form-k', ['year' => 2026, 'output' => 'print'])->assertOk()
            ->assertSeeInOrder(['Form K', 'PI Industry', 'Active', '01-04-2010', 'Srympex', 'Is there a lady doctor?', 'No', 'Authorised Signatory'])->assertDontSee('Save');
        $this->form('maternity-form-k', ['year' => 2025])->assertDontSee('01-04-2010');

        foreach (['maternity-form-k', 'maternity-form-l', 'maternity-form-m', 'maternity-form-n'] as $form) {
            $this->form($form, ['year' => 2026])->assertOk();
            $this->assertStringStartsWith('%PDF', $this->form($form, ['year' => 2026, 'output' => 'pdf'])->assertOk()->getContent(), $form);
        }
        $this->form('maternity-form-n', ['year' => 2026])->assertSeeInOrder(['Form N', 'Under section 9A of the act', 'Remarks']);
    }

    public function test_maternity_form_10_and_pf_form_11(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'maternity']))->assertOk()->assertSee('Form 10 - Maternity Benefit Register');
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'pf']))->assertOk()->assertSee('Form 11 - Declaration Form');

        $woman = Employee::factory()->create(['company_id' => $this->company->id, 'first_name' => 'Meena', 'last_name' => 'Patel', 'gender' => 'female',
            'date_of_joining' => '2025-01-01', 'nominee_name' => 'Ramesh Patel']);
        $this->form('maternity-form-10', ['month' => '2026-09'])->assertOk()
            ->assertSeeInOrder(['FORM 10', 'MATERNITY BENEFIT REGISTER', 'September 2026', 'Meena Patel', '01-01-2025', 'Ramesh Patel', 'Save'])
            ->assertDontSee($this->employee->full_name);
        $this->post(route('compliance.forms.values', [$this->company, 'maternity-form-10']), ['period' => '2026-09', 'raw_data' => [$woman->id.'_child_born_on' => '12-09-2026']])
            ->assertSessionHasNoErrors();
        $this->form('maternity-form-10', ['month' => '2026-09', 'output' => 'print'])->assertSeeInOrder(['Meena Patel', '12-09-2026', 'Ramesh Patel']);
        $this->assertStringStartsWith('%PDF', $this->form('maternity-form-10', ['month' => '2026-09', 'output' => 'pdf'])->assertOk()->getContent());

        $this->employee->update(['uan_code' => '100200300400', 'email' => 'raj@example.com', 'marital_status' => 'single']);
        $this->form('pf-form-11', ['employee' => $this->employee->uuid])->assertOk()
            ->assertSeeInOrder(["EMPLOYEES' PROVIDENT FUND ORGANISATION", $this->employee->name_as_per_uan ?: $this->employee->full_name, 'Rooplal Rao Bhat', '01/09/1994', 'Single', 'raj@example.com', '100200300400', 'UNDERTAKING', 'DECLARATION BY PRESENT EMPLOYER', 'Save']);
        $this->post(route('compliance.forms.values', [$this->company, 'pf-form-11']), ['period' => 'employee:'.$this->employee->id, 'raw_data' => ['pf_account_no' => 'GJ/VAD/12345/678']])
            ->assertSessionHasNoErrors();
        $this->form('pf-form-11', ['employee' => $this->employee->uuid, 'output' => 'print'])->assertSeeInOrder(['No', 'No', 'GJ/VAD/12345/678'])->assertDontSee('Save');
        $this->assertStringStartsWith('%PDF', $this->form('pf-form-11', ['employee' => $this->employee->uuid, 'output' => 'pdf'])->assertOk()->getContent());
    }

    public function test_wc_act_and_abstracts_open_as_pdfs(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid]))->assertSee('Print / download forms')->assertSee(route('compliance.print', ['company' => $this->company->uuid]), false);
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'wc']))->assertOk()->assertSee("The Workmen&#039;s Compensation Act, 1923", false);
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'abstract']))->assertOk()
            ->assertSeeInOrder(['ABSTRACTS OF ACTS', 'Child Labour', 'Maternity Benefit Act, 1961', 'Inter-State Migrant Workmen', 'Sexual Harassment of Women']);

        foreach (['wc-act-1923', 'abstract-child-labour', 'abstract-maternity-benefit', 'abstract-inter-state-migrant', 'abstract-sexual-harassment'] as $form) {
            $response = $this->form($form)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('inline', $response->headers->get('Content-Disposition'), $form);
            $this->assertStringStartsWith('attachment', $this->form($form, ['output' => 'download'])->assertOk()->headers->get('Content-Disposition'), $form);
        }
    }

    public function test_print_forms_lists_every_form_and_each_one_downloads_as_a_pdf(): void
    {
        $page = $this->get(route('compliance.print', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('Print Forms')->assertSee('Download — one file per form')->assertSee('Download — all forms in one PDF')
            ->assertSeeInOrder(['GUJARAT FORMS', 'Form 17 - Register of Wages', 'ABSTRACTS OF ACTS', 'Sexual Harassment'])
            ->assertDontSee('value="police-verification"', false)->assertSee($this->employee->employee_code);

        // What the page fetches for each ticked form: its own PDF for the month, year and employee chosen.
        preg_match_all('/<input type="checkbox" value="([a-z0-9-]+)"/', $page->getContent(), $keys);
        $this->assertGreaterThan(60, count($keys[1]));
        foreach ($keys[1] as $key) {
            $query = ['month' => '2026-09', 'year' => 2026, 'employee' => $this->employee->uuid];
            $response = $this->get(route('compliance.forms.show', [$this->company, $key]).'?'.http_build_query($query + (str_starts_with($key, 'abstract-') || $key === 'wc-act-1923' ? [] : ['output' => 'pdf'])));
            $response->assertOk();
            $this->assertStringContainsString('pdf', $response->headers->get('Content-Type'), $key);
        }
    }

    public function test_police_verification_form(): void
    {
        $this->get(route('compliance.index', ['company' => $this->company->uuid, 'act' => 'verification']))->assertOk()->assertSee('Police verification');
        $this->employee->update(['phone' => '9876543210', 'aadhar_card_no' => '123412341234', 'driving_license_no' => 'GJ16 2020 1234567']);
        $this->employee->experiences()->create(['company_name' => 'Aarti Drugs', 'designation' => 'Fitter']);
        $other = Employee::factory()->create(['company_id' => $this->company->id]);

        $this->form('police-verification', ['employee' => $this->employee->uuid])->assertOk()
            ->assertSeeInOrder(['પોલીસ સ્ટેશન', 'Gopal Bhat', '32', '9876543210', 'ADHARCARD - 123412341234', 'GJ16 2020 1234567', 'Rooplal Rao Bhat (Father)', 'Fitter at Aarti Drugs', 'Srympex', 'PI Industry'])
            ->assertSee('Print')->assertDontSee('Download PDF')->assertSee('images/police-logo.png');
        $this->form('police-verification', ['employee' => $this->employee->uuid, 'output' => 'pdf'])->assertNotFound();

        $this->post(route('compliance.forms.values', [$this->company, 'police-verification']), [
            'period' => 'employee:'.$this->employee->id, 'raw_data' => ['station_name' => 'ઝઘડિયા', 'station_phone' => '02645-220033', 'vehicle_no' => 'GJ16 AB 1234'],
        ])->assertSessionHasNoErrors();

        $this->form('police-verification', ['employee' => $this->employee->uuid, 'output' => 'print'])->assertOk()
            ->assertSeeInOrder(['ઝઘડિયા', '02645-220033', 'GJ16 AB 1234'])->assertSee('window.print()', false);
        // The police station carries over to the company's other employees.
        $this->form('police-verification', ['employee' => $other->uuid, 'output' => 'print'])->assertSee('ઝઘડિયા')->assertSee('02645-220033')->assertDontSee('GJ16 AB 1234');
    }

    public function test_employee_forms_show_a_blank_form_when_the_company_has_no_employees(): void
    {
        $empty = Company::factory()->create(['establishment_name' => 'Deepak Nitrate']);
        $titles = ['gj-form-15-service' => 'Service Certificate', 'lc-form-27' => 'Experience Certificate', 'mp-form-xv' => 'Service Certificate', 'gratuity-form-f' => 'NOMINATION', 'pf-form-10c' => 'FORM 10C', 'pf-form-2' => 'FORM 2 (REVISED)', 'pf-form-19' => 'PROVIDENT FUNDS SCHEME, 1952', 'police-verification' => 'HOME TOWN POLICE STATION'];

        foreach ($titles as $form => $title) {
            $this->get(route('compliance.forms.show', [$empty, $form]))->assertOk()
                ->assertSee('Deepak Nitrate has no employees yet')->assertSee($title)->assertSee(route('employees.create'))
                ->assertDontSee('Select an employee.')->assertDontSee('name="raw_data', false);
            $this->get(route('compliance.forms.show', [$empty, $form, 'output' => 'print']))->assertOk()->assertSee($title);
        }
    }

    public function test_print_sets_the_page_orientation(): void
    {
        $this->form('gj-form-b', ['month' => '2026-09', 'output' => 'print'])->assertSee('size: A4 landscape', false)->assertSee('sheet compact wide xwide', false);
        $this->form('mp-form-xiii', ['output' => 'print'])->assertSee('size: A4 landscape', false);
        $this->form('gj-form-14', ['output' => 'print'])->assertSee('size: A4 portrait', false);
    }

    public function test_rows_can_be_added_to_and_removed_from_registers(): void
    {
        $this->post(route('compliance.forms.entries', [$this->company, 'gj-form-21']), ['month' => '2026-09', 'rows' => [
            ['employee' => $this->employee->uuid, 'particular' => 'Late reporting', 'date' => '2026-09-10', 'amount' => 50, 'show_cause' => 'Yes', 'heard_by' => 'HR Head'],
        ]])->assertSessionHasNoErrors();

        // The Gujarat and MP fine registers, Form C (fines) and Form 1 all show the same row.
        $entry = ComplianceRegisterEntry::sole();
        $this->assertSame('form-21', $entry->form);
        $this->form('gj-form-21', ['month' => '2026-09'])->assertSeeInOrder(['Gopal Bhat', 'Rooplal Rao Bhat', 'Late reporting', '10-09-2026', 'Yes', 'HR Head', '50.00', 'Add Row']);
        $this->form('mp-form-i', ['month' => '2026-09'])->assertSeeInOrder(['Form I', 'The Madhya Pradesh Contract Labour Rules, 1973', 'Register of Fine', '0001', 'Gopal Bhat', 'Late reporting', '50.00']);
        $this->form('gj-form-c-fine', ['month' => '2026-09'])->assertSeeInOrder(['Register of Fine', 'PI Industry', '0001', 'Gopal Bhat', 'Fines', 'Late reporting', '50.00'])->assertDontSee('Salary advance');
        $this->form('gj-form-c-advance', ['month' => '2026-09'])->assertSeeInOrder(['Register of Advance', 'Gopal Bhat', 'Advance', 'Salary advance', '2,000.00'])->assertDontSee('Late reporting');
        $this->form('gj-form-c-recovery', ['month' => '2026-09'])->assertSee('Salary advance')->assertSee('Late reporting');
        $this->form('gj-form-1', ['month' => '2026-09'])->assertSeeInOrder(['Gopal Bhat', 'Late reporting (10-09-2026)', '50.00']);
        $this->form('gj-form-21', ['month' => '2026-08'])->assertSee('No fines — NIL — for the month of August 2026');

        $this->post(route('compliance.forms.entries', [$this->company, 'mp-form-ii']), ['month' => '2026-09', 'rows' => [['employee' => $this->employee->uuid, 'particular' => 'Broken gauge', 'amount' => 120]]])
            ->assertSessionHasNoErrors();
        $this->assertSame('form-20', ComplianceRegisterEntry::latest('id')->first()->form);
        $this->form('gj-form-20', ['month' => '2026-09'])->assertSee('Broken gauge');
        $this->form('gj-form-c-damage', ['month' => '2026-09'])->assertSee('Broken gauge')->assertDontSee('Late reporting');

        $this->post(route('compliance.forms.entries', [$this->company, 'gj-form-c-recovery']), ['month' => '2026-09', 'rows' => [['employee' => $this->employee->uuid]]])
            ->assertSessionHasErrors('rows.0.type');
        $this->post(route('compliance.forms.entries', [$this->company, 'gj-form-a']), ['month' => '2026-09', 'rows' => []])->assertNotFound();
        $this->post(route('compliance.forms.entries', [$this->company, 'mp-form-32']), ['rows' => [['employee' => $this->employee->uuid, 'date' => '2026-09-14', 'nature' => 'Burn', 'days_absent' => 2]]])
            ->assertSessionHasNoErrors();
        $this->form('mp-form-32', ['year' => 2026])->assertSeeInOrder(['Register of Accidents and Dangerous Occurrences', 'Gopal Bhat (0001)', '14-09-2026', 'Burn', '2']);
        $this->form('form-29-accidents', ['year' => 2026])->assertSee('Burn');

        $this->delete(route('compliance.entries.destroy', $entry))->assertSessionHas('status');
        $this->assertSoftDeleted($entry);
    }

    public function test_return_fields_and_signed_copy_are_saved(): void
    {
        $this->post(route('compliance.forms.values', [$this->company, 'form-25-half-yearly']), [
            'period' => '2026-12', 'raw_data' => [2 => 'Chlorine', 9 => '2027-01-05'], 'doc' => UploadedFile::fake()->create('signed.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $value = ComplianceFormValue::sole();
        $this->assertSame('form-25', $value->form);
        $this->assertSame('Chlorine', $value->value(2));
        Storage::disk('local')->assertExists($value->signed_copy_path);

        $this->form('form-25-half-yearly', ['month' => 'december', 'year' => 2026])->assertSee('value="Chlorine"', false)->assertSee('signed.pdf');
        $this->form('form-25-half-yearly', ['month' => 'december', 'year' => 2026, 'output' => 'print'])->assertSee('Chlorine')->assertSee('05-01-2027');
        $this->get(route('compliance.forms.signed-copy', [$this->company, 'form-25', '2026-12']))->assertOk();

        $this->post(route('compliance.forms.values', [$this->company, 'gratuity-form-f']), ['period' => 'bad period'])->assertSessionHasErrors('period');
    }

    public function test_forms_name_the_firm_as_contractor_and_the_establishment_with_its_address(): void
    {
        \App\Models\Firm::create(['establishment_name' => 'Srympex Staffing Pvt Ltd', 'address_line_1' => '208/209, 7X Business Hub', 'district' => 'Bharuch', 'state' => 'Gujarat', 'mail_type' => 'html']);
        $this->company->update(['address_line_1' => 'Plot 4, GIDC', 'address_line_2' => null, 'city' => null, 'village' => null, 'taluka' => null, 'state' => 'Gujarat', 'pincode' => '392130', 'country' => null]);

        $this->form('gj-form-13')->assertOk()->assertSeeInOrder([
            'Name and address of contractor', 'Srympex Staffing Pvt Ltd, 208/209, 7X Business Hub, Bharuch, Gujarat',
            'Name and address of establishment', 'PI Industry, Plot 4, GIDC, Bharuch, Gujarat, 392130',
        ]);
        // Gratuity Form F is addressed to the firm, not the client.
        $this->form('gratuity-form-f')->assertOk()->assertSeeInOrder(['To.', 'Srympex Staffing Pvt Ltd', '208/209, 7X Business Hub', 'Signature of the employer', 'Srympex Staffing Pvt Ltd']);
        $this->form('gj-form-a')->assertOk()->assertSeeInOrder(['Name of Establishment', 'Srympex Staffing Pvt Ltd', 'Principal Employer Name', 'PI Industry', 'Site Address', 'Plot 4, GIDC']);
        $this->form('gj-form-17')->assertOk()->assertSeeInOrder([
            'Contractor Name', 'Srympex Staffing Pvt Ltd', 'Client Name', 'PI Industry',
            'Address', '208/209, 7X Business Hub', 'Address', 'Plot 4, GIDC',
        ]);
    }

    public function test_form_17_has_a_column_for_each_salary_adjustment_deduction(): void
    {
        \App\Models\SalarySheet::query()->each(fn ($sheet) => $sheet->payslips()->delete() && $sheet->delete());
        foreach (['Canteen Deduction' => 35, 'Travelling Deduction' => 25] as $title => $amount) {
            \App\Models\SalaryAdjustment::create(['company_id' => $this->company->id, 'employee_id' => $this->employee->id, 'title' => $title, 'amount' => $amount, 'salary_month' => '2026-09-01', 'type' => 'deduction']);
        }
        $this->post(route('payroll.generate'), ['company_id' => $this->company->id, 'salary_month' => '2026-09'])->assertSessionHasNoErrors();

        $this->form('gj-form-17', ['month' => '2026-09'])->assertOk()
            ->assertSeeInOrder(['L.W.F', 'Canteen Deduction', 'Travelling Deduction', 'PH OT Hrs (Present)', 'Gopal Bhat', '35.00', '25.00', 'Total', '35.00', '25.00']);
    }

    public function test_print_and_pdf_links_keep_the_form_when_the_address_names_a_company(): void
    {
        // Arriving with ?company=… or company_id=… in the address once sent Print and PDF to a 404.
        $page = $this->get(route('compliance.forms.show', ['company' => $this->company, 'form' => 'gj-form-a', 'company_id' => $this->company->id]).'&company='.$this->company->uuid)->assertOk();
        $print = route('compliance.forms.show', ['company' => $this->company, 'form' => 'gj-form-a', 'output' => 'print']);

        $page->assertSee(e($print), false);
        $this->get($print)->assertOk();
    }

    public function test_print_forms_emails_each_employee_only_their_own_wage_slip(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->employee->update(['email' => 'gopal@example.com']);
        $other = Employee::factory()->create(['company_id' => $this->company->id, 'shift_id' => $this->employee->shift_id, 'first_name' => 'Ravi', 'last_name' => 'Patel',
            'employee_code' => '0002', 'date_of_joining' => '2026-07-01', 'pay_frequency' => 'daily', 'daily_rate' => 700, 'email' => 'ravi@example.com']);
        $other->attendances()->create(['company_id' => $this->company->id, 'punched_at' => '2026-09-01 09:00', 'work_date' => '2026-09-01', 'type' => 'in']);
        $other->attendances()->create(['company_id' => $this->company->id, 'punched_at' => '2026-09-01 18:00', 'work_date' => '2026-09-01', 'type' => 'out']);
        app(PunchProcessor::class)->process($other->fresh('shift'), CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-09-01'));
        $this->post(route('payroll.generate'), ['company_id' => $this->company->id, 'salary_month' => '2026-09']);
        $noEmail = Employee::factory()->create(['company_id' => $this->company->id, 'employee_code' => '0003', 'first_name' => 'Mohan', 'last_name' => 'Das', 'email' => null]);

        // The page offers it once a wage slip is ticked.
        $this->get(route('compliance.print', ['company' => $this->company->uuid]))->assertOk()
            ->assertSee('Email to')->assertSee('All employees (each gets their own)')->assertSee('0003 - Mohan Das (no email)');

        // The wage slip, cut down to each employee's own.
        $forms = app(\App\Services\Compliance\ComplianceForms::class);
        $request = \Illuminate\Http\Request::create('/', 'GET', ['month' => '2026-09']);
        $own = $forms->forEmployee('gj-form-19', $this->company, $this->employee, $request);
        $this->assertCount(1, $own['rows']);
        $this->assertTrue($own['rows'][0]['employee']->is($this->employee));
        $this->assertNull($forms->forEmployee('gj-form-19', $this->company, $noEmail, $request)); // not paid in September

        // All: each employee paid that month with an email gets one email with their slip; the one without an email is named.
        $send = ['company' => $this->company->uuid, 'forms' => ['gj-form-19', 'gj-form-13'], 'month' => '2026-09', 'year' => 2026];
        $this->postJson(route('compliance.print.email'), $send + ['to' => 'all'])->assertOk()->assertJson(['sent' => 2]);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ComplianceFormsMail::class, 2);
        foreach (['gopal@example.com' => 'gopal-bhat', 'ravi@example.com' => 'ravi-patel'] as $to => $slug) {
            \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ComplianceFormsMail::class, fn ($mail) => $mail->hasTo($to)
                && count($mail->files) === 1 && $mail->files[0]['name'] === "form-19-wage-slip-{$slug}.pdf" && str_starts_with($mail->files[0]['pdf'], '%PDF'));
        }

        // One employee; one without an email is not sent anything.
        $this->postJson(route('compliance.print.email'), $send + ['to' => $other->uuid])->assertOk()->assertJson(['sent' => 1]);
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ComplianceFormsMail::class, 3);
        $this->postJson(route('compliance.print.email'), $send + ['to' => $noEmail->uuid])->assertOk()->assertJson(['sent' => 0, 'noEmail' => ['0003 Mohan Das']]);

        // Registers only (everyone's data): refused. An employee of another company: refused.
        $this->postJson(route('compliance.print.email'), ['forms' => ['gj-form-13'], 'to' => 'all'] + $send)->assertStatus(422)->assertJsonValidationErrors('forms');
        $stranger = Employee::factory()->create(['email' => 'x@example.com']);
        $this->postJson(route('compliance.print.email'), $send + ['to' => $stranger->uuid])->assertStatus(422)->assertJsonValidationErrors('to');
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\ComplianceFormsMail::class, 3);

        // The demo login sends no email.
        $this->actingAs(User::factory()->create(['is_demo' => true]))->postJson(route('compliance.print.email'), $send + ['to' => 'all'])->assertForbidden();
    }
}
