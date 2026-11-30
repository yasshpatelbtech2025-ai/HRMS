<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Resume;
use App\Models\User;
use App\Support\RecentlyDeleted;
use App\Support\Resumes\DocText;
use App\Support\Resumes\DocxText;
use App\Support\Resumes\PdfText;
use App\Support\Resumes\ResumeImport;
use App\Support\Resumes\ResumeParser;
use App\Support\Resumes\UnreadableResume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ResumeFiles;
use Tests\TestCase;

/** Recruitment › Resume, with made-up candidates only. */
class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $admin;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-29 10:00:00');
        Storage::fake(config('filesystems.employee_files'));
        $this->director = User::factory()->create();
        $this->director->forceFill(['role' => 'director'])->save();
        $this->admin = User::factory()->create();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'resume-tests-'.uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sampleDocx(string $name = 'sample.docx', ?array $blocks = null): string
    {
        return ResumeFiles::docx($blocks ?? ResumeFiles::sample(), $this->dir.DIRECTORY_SEPARATOR.$name);
    }

    private function upload(string $path, ?string $name = null): UploadedFile
    {
        return new UploadedFile($path, $name ?? basename($path), null, null, true);
    }

    /** What every reading of the made-up sample must find. */
    private function assertSampleRead(array $fields): void
    {
        $this->assertSame('Ramesh Bhikhabhai Patel', $fields['name']);
        $this->assertSame('9876501234', $fields['phone']);
        $this->assertSame('ramesh.patel@example.com', $fields['email']);
        $this->assertSame('1995-05-12', $fields['date_of_birth']);
        $this->assertSame('male', $fields['gender']);
        $this->assertSame('married', $fields['marital_status']);
        $this->assertSame('Gujarati, Hindi, English', $fields['languages']);
        $this->assertSame('At & Po. Dahej, Ta. Vagra, Dist. Bharuch, Gujarat - 392130', $fields['address']);
        $this->assertSame(['Bharuch', 'Gujarat', '392130'], [$fields['city'], $fields['state'], $fields['pincode']]);
        $this->assertSame('iti', $fields['qualification_level']);
        $this->assertSame(['S.S.C.', 'I.T.I. (Fitter)'], array_column($fields['education'], 'course'));
        $this->assertSame(['2011', '2013'], array_column($fields['education'], 'year'));
        $this->assertSame(12.4, $fields['experience_years']);
        $this->assertSame('Deepak Nitrite Ltd, Dahej', $fields['current_company']);
        $this->assertSame('Senior Fitter', $fields['designation']);
        $this->assertSame(['Tata Chemicals Ltd, Mithapur', 'Deepak Nitrite Ltd, Dahej'], array_column($fields['experience'], 'company'));
        $this->assertSame(['Fitter', 'Senior Fitter'], array_column($fields['experience'], 'designation'));
        $this->assertSame(['2014-06-01', '2019-04-01'], array_column($fields['experience'], 'from'));
        $this->assertSame(['2019-03-01', 'present'], array_column($fields['experience'], 'to'));
        $this->assertSame("Pump maintenance\nPipe fitting\nGas welding", $fields['skills']);
        $this->assertSame('To work as a skilled fitter in a growing chemical plant.', $fields['objective']);
        $this->assertSame('Bhikhabhai Patel', $fields['details']["Father's name"]);
    }

    public function test_the_same_resume_is_read_alike_from_word_old_word_and_pdf(): void
    {
        // Word, with the heading in a text box (Word keeps two copies of it: read once).
        $docx = DocxText::lines($this->sampleDocx('box.docx'));
        $this->assertSame(1, collect($docx)->filter(fn ($line) => $line === ['CURRICULUM VITAE'])->count());
        $this->assertSampleRead(ResumeParser::parse($docx, 'box.docx'));

        // A PDF made from a web page, one saved from Word, and an old .doc saved from Word.
        $this->assertSampleRead(ResumeParser::parse(PdfText::lines(ResumeFiles::pdf(ResumeFiles::sampleHtml(), $this->dir.'/sample.pdf')), 'sample.pdf'));
        $this->assertSampleRead(ResumeParser::parse(PdfText::lines(base_path('tests/fixtures/resumes/sample-word.pdf')), 'sample-word.pdf'));
        $this->assertSampleRead(ResumeParser::parse(DocText::lines(base_path('tests/fixtures/resumes/sample.doc')), 'sample.doc'));
    }

    public function test_other_layouts_are_read_too(): void
    {
        // Labels and values in table cells, two pairs on a line, a degree next to the name, a date range in a sentence.
        $lines = DocxText::lines($this->sampleDocx('other.docx', [
            'RESUME',
            'Shah Priya Kiritbhai (B.Com)',
            'Mobile No: 70161 23456 E-Mail: priya.shah@example.org',
            'Personal Information:',
            [['Date of Birth', ':', '03-11-1999'], ['Gender', ':', 'Female']],
            "Language Known\t:\tGujarati, Hindi ,English Hobby\t:\tReading",
            "Address\t:\tB-12, Shanti Nagar, Ankleshwar. 393001",
            'Work Experience:',
            'Presently I am working as Accountant in R.K. Traders, Bharuch, from 01/07/2021 to Till Date.',
            'Education Qualification:',
            [['Course', 'Institute', 'University/Board', 'Year of Passing', 'Percentage'], ['H.S.C', 'Sardar Vidyalaya', 'GSHSEB', '2017', '68%'], ['B.Com', 'J.P. College', 'VNSGU', '2020', '7.1 CGPA']],
        ]));
        $fields = ResumeParser::parse($lines, 'other.docx');

        $this->assertSame('Shah Priya Kiritbhai', $fields['name']);
        $this->assertSame(['7016123456', 'priya.shah@example.org'], [$fields['phone'], $fields['email']]);
        $this->assertSame(['1999-11-03', 'female'], [$fields['date_of_birth'], $fields['gender']]);
        $this->assertSame(['Gujarati, Hindi, English', 'Reading'], [$fields['languages'], $fields['hobbies']]);
        $this->assertSame(['Ankleshwar', 'Gujarat', '393001'], [$fields['city'], $fields['state'], $fields['pincode']]);
        $this->assertSame(['B.Com', 'graduate'], [$fields['qualification'], $fields['qualification_level']]);
        $this->assertSame(['Accountant', 'R.K. Traders'], [$fields['designation'], $fields['current_company']]);
        $this->assertSame(5.4, $fields['experience_years']);

        // Nothing to read: the name still comes from the file name.
        $this->assertSame('Mahesh Rathod', ResumeParser::parse([], 'MAHESH_RATHOD-resume-2026.jpg')['name']);
    }

    public function test_locked_and_broken_files_say_why_they_were_not_read(): void
    {
        file_put_contents($locked = $this->dir.'/locked.pdf', "%PDF-1.7\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R /Encrypt 5 0 R >>\n%%EOF");
        $this->assertThrows(fn () => PdfText::lines($locked), UnreadableResume::class, 'The PDF is locked with a password');
        file_put_contents($broken = $this->dir.'/broken.doc', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 2000));
        $this->assertThrows(fn () => DocText::lines($broken), UnreadableResume::class);

        // A huge compressed stream stops at the limit instead of filling the memory.
        $bomb = gzcompress(str_repeat('0 0 Td ', 4_000_000), 9);
        file_put_contents($big = $this->dir.'/big.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] >> endobj\n"
            ."3 0 obj << /Type /Page /Parent 2 0 R /Contents 4 0 R >> endobj\n4 0 obj << /Length ".strlen($bomb)." /Filter /FlateDecode >> stream\n{$bomb}\nendstream endobj\ntrailer << /Root 1 0 R >>\n%%EOF");
        $this->assertSame([], PdfText::lines($big));
    }

    public function test_resumes_are_uploaded_one_by_one_or_many_at_once_and_the_same_file_only_once(): void
    {
        $this->actingAs($this->admin);
        $docx = $this->sampleDocx('RAMESH_PATEL.docx');
        $pdf = ResumeFiles::pdf(ResumeFiles::sampleHtml(), $this->dir.'/ramesh.pdf');
        $other = $this->sampleDocx('other.docx', ['Kiran Mehul Desai', 'Mobile: 9898012345', 'Skills: Tally, Excel']);

        // The page's uploader sends one file at a time and gets JSON back.
        $this->postJson(route('recruitment.store'), ['file' => $this->upload($docx)])->assertCreated()
            ->assertJson(['status' => 'added', 'name' => 'Ramesh Bhikhabhai Patel', 'read' => 'read', 'message' => 'Added']);
        $this->postJson(route('recruitment.store'), ['file' => $this->upload($docx, 'copy of it.docx')])->assertOk()
            ->assertJson(['status' => 'duplicate', 'message' => 'Already added as Ramesh Bhikhabhai Patel']);

        // The plain form, several at once.
        $this->post(route('recruitment.store'), ['files' => [$this->upload($pdf), $this->upload($other), $this->upload($docx)]])
            ->assertRedirect(route('recruitment.index'))->assertSessionHas('status', '2 resumes added. 1 was already there.');

        $this->assertSame(3, Resume::count());
        $resume = Resume::firstWhere('original_name', 'RAMESH_PATEL.docx');
        $this->assertSame(['docx', $this->admin->id], [$resume->file_type, $resume->uploaded_by]);
        Storage::disk(config('filesystems.employee_files'))->assertExists($resume->path);
        $this->assertStringStartsWith('recruitment/resumes/'.$resume->uuid, $resume->path);
        // Aadhaar numbers keep only their last 4 digits, in the details and in the searchable text.
        $this->assertSame('XXXX XXXX 9012', $resume->details['Aadhaar']);
        $this->assertStringNotContainsString('1234 5678', $resume->text);
        $this->assertStringContainsString('XXXX XXXX 9012', $resume->text);
        $this->assertSame("Tally\nExcel", Resume::firstWhere('name', 'Kiran Mehul Desai')->skills);
        $this->assertDatabaseHas('activity_log', ['event' => 'created', 'subject_type' => Resume::class]);
    }

    public function test_recruitment_pages_have_no_company_picker(): void
    {
        $this->actingAs($this->admin);
        $picker = 'action="'.route('context.company').'"';
        $this->get(route('recruitment.index'))->assertOk()->assertDontSee($picker, false);
        $this->get(route('employees.index'))->assertOk()->assertSee($picker, false); // the rest keep it
    }

    /** A filled-in Candidates Data Upload sheet (the template with these rows under its headings). */
    private function candidatesSheet(array $rows, bool $template = true): \Illuminate\Http\UploadedFile
    {
        $xml = '';
        foreach ($rows as $i => $row) {
            $n = $i + 2;
            $xml .= \App\Support\XlsxTemplate::row($n, implode('', array_map(fn ($v, $k) => \App\Support\XlsxTemplate::cell(\App\Support\XlsxTemplate::letter($k + 1).$n, 0, $v), $row, array_keys($row))));
        }
        $xlsx = \App\Support\XlsxTemplate::make('candidates-upload.xlsx', [['name' => 'Sheet1', 'rows' => $xml, 'last' => 'M'.(count($rows) + 1)]]);
        if (! $template) { // another sheet: no Expected CTC / Notice Period headings
            $path = $this->dir.DIRECTORY_SEPARATOR.'other.xlsx';
            $writer = \App\Support\SheetImport::writer();
            $writer->openToFile($path);
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['Name', 'Mobile', 'Email']));
            $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(['Asha', '9876543210', 'asha@example.com']));
            $writer->close();

            return new \Illuminate\Http\UploadedFile($path, 'other.xlsx', null, null, true);
        }

        return \Illuminate\Http\UploadedFile::fake()->createWithContent('candidates.xlsx', $xlsx);
    }

    public function test_candidates_are_uploaded_from_the_firms_excel_template_only(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('recruitment.index'))->assertOk()->assertSee('Upload candidates (Excel)')->assertSee('Download the template');
        // The template: the firm's headings, in order.
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        file_put_contents($path, $this->get(route('recruitment.candidates.template'))->assertOk()->streamedContent());
        $this->assertSame(array_values(\App\Support\Resumes\CandidateSheet::COLUMNS), \App\Support\SheetImport::sheets($path, 'xlsx', array_values(\App\Support\Resumes\CandidateSheet::COLUMNS))[0]['found']);

        $resume = new \Illuminate\Http\UploadedFile($this->sampleDocx('ramesh.docx'), 'ramesh.docx', null, null, true);
        $this->post(route('recruitment.candidates'), ['sheet' => $this->candidatesSheet([
            ['Ramesh Kumar Patel', '+91 98250 12345', 'ramesh@example.com', 'B.E. Mechanical', '4.5', 'AutoCAD, SolidWorks', 'Lechler India', 'Fitter', '3.2', '4', '30 days', 'Bharuch', 'ramesh.docx'],
            ['Asha Mehta', '9876543210', 'asha@example.com', 'B.Com', '2 years', 'Tally; Excel', 'GNAL', 'Accountant', '2.4', '3', 'Immediate', 'Dahej', 'https://drive.example.com/asha.pdf'],
            ['Vikas Rao', '9000000001', '', 'ITI', '1', '', '', '', '', '', '', 'Ankleshwar', 'vikas.pdf'],
            ['', '', '', '', '', '', '', '', '', '', '', '', ''],
        ]), 'files' => [$resume]])->assertRedirect(route('recruitment.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('status', '3 candidates added.')->assertSessionHas('error', fn ($e) => str_contains($e, 'vikas.pdf'));

        $ramesh = Resume::where('email', 'ramesh@example.com')->sole();
        $this->assertTrue($ramesh->hasFile());
        $this->assertSame(['Ramesh Kumar Patel', '9825012345', 'Fitter', 'Lechler India', 4.5, 3.2, 4.0, '30 days', 'Bharuch', "AutoCAD\nSolidWorks"],
            [$ramesh->name, $ramesh->phone, $ramesh->designation, $ramesh->current_company, $ramesh->experience_years, $ramesh->current_ctc, $ramesh->expected_ctc, $ramesh->notice_period, $ramesh->city, $ramesh->skills]);
        $asha = Resume::where('email', 'asha@example.com')->sole();
        $this->assertFalse($asha->hasFile());
        $this->assertSame(['https://drive.example.com/asha.pdf', 2.0, "Tally\nExcel"], [$asha->resume_link, $asha->experience_years, $asha->skills]);
        $this->get(route('recruitment.show', $asha))->assertOk()->assertSee('Open the resume link')->assertSee('2.4 lakhs')->assertSee('Immediate')->assertDontSee('Read again');
        $this->get(route('recruitment.file', $asha))->assertNotFound();
        $this->post(route('recruitment.reread', $asha))->assertSessionHas('error');
        $this->get(route('recruitment.index'))->assertOk()->assertSee('Asha Mehta');

        // The same candidates again: not added twice.
        $this->post(route('recruitment.candidates'), ['sheet' => $this->candidatesSheet([['Asha M', '98765 43210', '', '', '', '', '', '', '', '', '', '', '']])])
            ->assertSessionHas('status', 'No new candidate was added. 1 was already in Recruitment.');
        // Any other sheet is refused.
        $this->post(route('recruitment.candidates'), ['sheet' => $this->candidatesSheet([], false)])->assertSessionHasErrors('sheet');
        $this->assertSame(3, Resume::count());
    }

    public function test_only_resume_files_are_taken(): void
    {
        $this->actingAs($this->admin);
        file_put_contents($exe = $this->dir.'/resume.pdf', "MZ\x90\x00 not a pdf");
        $zip = new \ZipArchive;
        $zip->open($sheet = $this->dir.'/resume.docx', \ZipArchive::CREATE);
        $zip->addFromString('xl/workbook.xml', '<workbook/>');
        $zip->close();
        file_put_contents($script = $this->dir.'/resume.php', '<?php echo 1;');
        $png = $this->dir.'/photo.pdf';
        file_put_contents($png, "\x89PNG\r\n\x1A\n".str_repeat("\0", 20));

        foreach ([$exe, $sheet, $script, $png] as $file) {
            $this->postJson(route('recruitment.store'), ['file' => $this->upload($file)])->assertUnprocessable()
                ->assertJsonValidationErrors(['file' => 'Only PDF, Word (.doc, .docx) and photo (.jpg, .png) files can be added.']);
        }
        $this->post(route('recruitment.store'), ['files' => array_fill(0, 21, $this->upload($this->sampleDocx()))])
            ->assertSessionHasErrors(['files' => 'Add up to 20 files at a time here, or use the uploader, which takes any number.']);
        $this->assertSame(0, Resume::count());
        $this->assertSame([], Storage::disk(config('filesystems.employee_files'))->allFiles('recruitment'));

        // A photo is kept, to be filled in by hand.
        file_put_contents($photo = $this->dir.'/SUNIL_VASAVA.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\0", 100));
        $this->postJson(route('recruitment.store'), ['file' => $this->upload($photo)])->assertCreated()->assertJson(['read' => 'unreadable', 'name' => 'Sunil Vasava']);
    }

    public function test_the_list_filters_by_each_detail(): void
    {
        $make = fn (array $fields) => Resume::query()->forceCreate($fields + ['path' => 'recruitment/resumes/x.pdf', 'original_name' => 'x.pdf', 'file_type' => 'pdf', 'file_hash' => md5(json_encode($fields)), 'uploaded_by' => $this->admin->id]);
        $make(['name' => 'Anil Fitterwala', 'phone' => '9876501234', 'email' => 'anil@example.com', 'gender' => 'male', 'date_of_birth' => '1995-05-12', 'qualification' => 'ITI Fitter',
            'qualification_level' => 'iti', 'education' => [['course' => 'ITI Fitter', 'board' => 'NCVT']], 'experience_years' => 6.5, 'current_company' => 'Deepak Nitrite Ltd', 'designation' => 'Fitter',
            'experience' => [['company' => 'Tata Chemicals Ltd', 'designation' => 'Helper']], 'skills' => "Pipe fitting\nGas welding", 'city' => 'Bharuch', 'state' => 'Gujarat', 'languages' => 'Gujarati, Hindi',
            'text' => 'Anil ... worked near the Dahej SEZ', 'created_at' => '2026-11-02 10:00:00']);
        $make(['name' => 'Bina Operator', 'phone' => '7016123456', 'gender' => 'female', 'date_of_birth' => '2003-01-20', 'qualification' => 'B.Sc. Chemistry', 'qualification_level' => 'graduate',
            'experience_years' => 1.0, 'current_company' => 'GACL', 'designation' => 'ETP Operator', 'skills' => 'ETP operation', 'city' => 'Jaunpur', 'state' => 'Uttar Pradesh', 'languages' => 'Hindi, English',
            'details' => ['Religion' => 'Hindu'], 'created_at' => '2026-10-15 10:00:00']);
        $this->actingAs($this->director);

        $find = fn (array $query) => $this->get(route('recruitment.index', $query))->assertOk();
        $only = function (array $query, string $who) use ($find) {
            $other = $who === 'Anil Fitterwala' ? 'Bina Operator' : 'Anil Fitterwala';
            $find($query)->assertSee($who)->assertDontSee($other);
        };
        $only(['name' => 'anil'], 'Anil Fitterwala');
        $only(['phone' => '70161 23'], 'Bina Operator');
        $only(['email' => 'anil@'], 'Anil Fitterwala');
        $only(['gender' => 'female'], 'Bina Operator');
        $only(['age_from' => 30], 'Anil Fitterwala');         // 31 today
        $only(['age_to' => 25], 'Bina Operator');            // 23 today
        $only(['level' => 'graduate'], 'Bina Operator');
        $only(['qualification' => 'ncvt'], 'Anil Fitterwala');  // a course anywhere in the education
        $only(['experience_from' => 5], 'Anil Fitterwala');
        $only(['experience_to' => 2], 'Bina Operator');
        $only(['skills' => 'welding, pipe'], 'Anil Fitterwala');
        $only(['company' => 'tata'], 'Anil Fitterwala');        // a past job counts
        $only(['designation' => 'operator'], 'Bina Operator');
        $only(['city' => 'jaunpur'], 'Bina Operator');
        $only(['state' => 'Gujarat'], 'Anil Fitterwala');
        $only(['language' => 'english'], 'Bina Operator');
        $only(['added_from' => '2026-11-01'], 'Anil Fitterwala');
        $only(['search' => 'dahej fitter'], 'Anil Fitterwala');  // every word, in any detail or the text
        $find(['name' => 'nobody'])->assertSee('No resumes match these filters.');

        // States to choose from are the ones on file; religion and marital status are not filters.
        $find([])->assertSee('<option value="Uttar Pradesh"', false)->assertDontSee('name="religion"', false)->assertDontSee('name="marital_status"', false)
            ->assertSee('Religion and marital status are not filters');
        $this->get(route('recruitment.index', ['age_from' => 'old']))->assertSessionHasErrors('age_from');
    }

    public function test_users_need_the_directors_leave_and_never_delete(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->user([$company])->create();
        $resume = $this->addSample();

        // Candidates' phone numbers and addresses: not for users until the director allows it.
        $this->actingAs($user)->get(route('recruitment.index'))->assertForbidden();
        $this->get(route('recruitment.show', $resume))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('recruitment.index'));

        // Read only: the list, the resume and its file, nothing more.
        $user->forceFill(['permissions' => ['recruitment.index' => 'read']])->save();
        $this->actingAs($user->fresh())->get(route('recruitment.index'))->assertOk()->assertSee('Ramesh Bhikhabhai Patel')->assertDontSee('Upload resumes');
        $this->get(route('recruitment.file', $resume))->assertOk();
        $this->from(route('recruitment.index'))->post(route('recruitment.store'), ['files' => [$this->upload($this->sampleDocx('again.docx', ['New Person Name']))]])
            ->assertSessionHas('error', 'You can only view this page, not change it. Ask the director for write access.');

        // Read & write: add and correct, but not delete.
        $user->forceFill(['permissions' => ['recruitment.index' => 'write']])->save();
        $this->actingAs($user->fresh())->get(route('recruitment.index'))->assertSee('Upload resumes')->assertDontSee('Delete the resume of');
        $this->put(route('recruitment.update', $resume), ['name' => 'Ramesh B. Patel'])->assertRedirect(route('recruitment.show', $resume));
        $this->delete(route('recruitment.destroy', $resume))->assertSessionHas('error', 'Only admins can delete. Ask an admin if something needs removing.');
        $this->post(route('recruitment.bulk'), ['action' => 'delete', 'ids' => [$resume->uuid]])->assertSessionHas('error', 'Only admins can delete. Ask an admin if something needs removing.');
        $this->assertNotSoftDeleted($resume);

        // The sidebar: Recruitment with its Resume tab.
        $this->get(route('dashboard'))->assertSeeInOrder(['Employees', 'Recruitment', 'Resume', 'Compliance']);
    }

    public function test_the_demo_login_sees_only_the_resumes_it_added(): void
    {
        $company = Company::factory()->create();
        $demo = User::factory()->user([$company])->create();
        $demo->forceFill(['is_demo' => true, 'permissions' => ['recruitment.index' => 'write']])->save();
        $real = $this->addSample();

        $this->actingAs($demo)->get(route('recruitment.index'))->assertOk()->assertDontSee('Ramesh Bhikhabhai Patel');
        $this->get(route('recruitment.show', $real))->assertNotFound();
        $this->get(route('recruitment.file', $real))->assertNotFound();
        $this->postJson(route('recruitment.store'), ['file' => $this->upload($this->sampleDocx('demo.docx', ['Dinesh Demo Kumar', 'Mobile: 9000000001']))])->assertCreated();
        // The same file as a real resume is the demo's own copy, not a way to reach the real one.
        $this->postJson(route('recruitment.store'), ['file' => $this->upload($this->sampleDocx())])->assertCreated();
        $this->get(route('recruitment.index'))->assertSee('Dinesh Demo Kumar');

        $this->actingAs($this->admin)->get(route('recruitment.index'))->assertSee('Ramesh Bhikhabhai Patel')->assertDontSee('Dinesh Demo Kumar');
        $this->assertSame(1, Resume::query()->visibleTo($this->admin)->count());
    }

    public function test_the_file_opens_in_the_browser_or_downloads_and_the_details_can_be_corrected(): void
    {
        $resume = $this->addSample();
        $this->actingAs($this->admin);

        $this->get(route('recruitment.show', $resume))->assertOk()
            ->assertSeeInOrder(['Ramesh Bhikhabhai Patel', 'Senior Fitter', 'Deepak Nitrite Ltd, Dahej', '12.4 years of experience'])
            ->assertSee('Tata Chemicals Ltd, Mithapur')->assertSee('I.T.I. (Fitter)')->assertSee('Pipe fitting')->assertSee('Bhikhabhai Patel')
            ->assertSee('Text read from the file')->assertDontSee('1234 5678 9012');
        // Word files are downloaded, with a name of the candidate's.
        $this->get(route('recruitment.file', $resume))->assertOk()->assertDownload('ramesh-bhikhabhai-patel-resume.docx')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->put(route('recruitment.update', $resume), [
            'name' => 'Ramesh B. Patel', 'phone' => '98765 01234', 'email' => 'Ramesh@Example.com', 'gender' => 'male', 'qualification' => 'Diploma in Mechanical',
            'experience_years' => '12', 'skills' => "Pump maintenance\nRigging", 'notes' => 'Can join in 15 days.', 'pincode' => '392130',
            'education' => [['course' => 'Diploma in Mechanical', 'year' => '2016'], ['course' => '', 'year' => '']],
            'experience' => [['period' => 'Apr 2019 - Till Date', 'company' => 'Deepak Nitrite Ltd, Dahej', 'designation' => 'Senior Fitter']],
            'details' => [['label' => 'Passport no.', 'value' => 'P1234567'], ['label' => '', 'value' => '']],
        ])->assertRedirect(route('recruitment.show', $resume))->assertSessionHas('status', 'Resume of Ramesh B. Patel saved.');
        $resume->refresh();
        $this->assertSame(['Ramesh B. Patel', '9876501234', 'ramesh@example.com', 'diploma', 12.0], [$resume->name, $resume->phone, $resume->email, $resume->qualification_level, $resume->experience_years]);
        $this->assertSame([['course' => 'Diploma in Mechanical', 'year' => '2016']], $resume->education);
        $this->assertSame('present', $resume->experience[0]['to']);
        $this->assertSame(['Passport no.' => 'P1234567'], $resume->details);
        $this->put(route('recruitment.update', $resume), ['pincode' => '12345', 'email' => 'no'])->assertSessionHasErrors(['pincode', 'email']);

        // Reading again replaces what was read, and keeps the notes.
        $this->post(route('recruitment.reread', $resume))->assertRedirect(route('recruitment.show', $resume));
        $this->assertSame(['Ramesh Bhikhabhai Patel', 'iti', 'Can join in 15 days.'], [$resume->fresh()->name, $resume->fresh()->qualification_level, $resume->fresh()->notes]);

        // A PDF opens in the browser.
        $this->postJson(route('recruitment.store'), ['file' => $this->upload(ResumeFiles::pdf(ResumeFiles::sampleHtml(), $this->dir.'/r.pdf'))]);
        $pdf = Resume::firstWhere('file_type', 'pdf');
        $this->get(route('recruitment.file', $pdf))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=ramesh-bhikhabhai-patel-resume.pdf');
        // The same candidate twice is pointed out.
        $this->get(route('recruitment.show', $pdf))->assertSee('Same phone or email as:');
    }

    public function test_deleted_resumes_can_be_restored_and_go_for_good_with_their_file(): void
    {
        $resume = $this->addSample();
        $this->actingAs($this->admin)->delete(route('recruitment.destroy', $resume))->assertRedirect(route('recruitment.index'))
            ->assertSessionHas('undo', RecentlyDeleted::restoreUrl($resume));
        $this->assertSoftDeleted($resume);
        $this->get(route('recruitment.show', $resume))->assertNotFound();
        $this->assertSame(['Resume of Ramesh Bhikhabhai Patel'], RecentlyDeleted::all('resume')->pluck('title')->all());

        $this->post(RecentlyDeleted::restoreUrl($resume))->assertRedirect();
        $this->assertNotSoftDeleted($resume);

        $this->post(route('recruitment.bulk'), ['action' => 'delete', 'ids' => [$resume->uuid]])->assertSessionHas('status', '1 resume deleted. They can be restored for 30 days from Settings › Recently deleted.');
        Carbon::setTestNow(now()->addDays(31));
        $this->artisan('model:prune', ['--model' => [Resume::class]])->assertSuccessful();
        $this->assertDatabaseMissing('resumes', ['id' => $resume->id]);
        Storage::disk(config('filesystems.employee_files'))->assertMissing($resume->path);
    }

    public function test_resumes_can_be_added_from_a_folder_on_the_server(): void
    {
        $this->sampleDocx('one.docx');
        ResumeFiles::pdf(ResumeFiles::sampleHtml(), $this->dir.'/two.pdf');
        file_put_contents($this->dir.'/notes.txt', 'not a resume');

        $this->artisan('recruitment:import', ['paths' => [$this->dir], '--user' => $this->director->id])
            ->expectsOutputToContain('one.docx: added as Ramesh Bhikhabhai Patel')
            ->expectsOutputToContain('notes.txt: Only PDF, Word')
            ->expectsOutputToContain('2 added.')
            ->assertSuccessful();
        $this->assertSame([$this->director->id], Resume::pluck('uploaded_by')->unique()->values()->all());
        $this->artisan('recruitment:import', ['paths' => [$this->dir.'/one.docx'], '--user' => $this->director->id])->expectsOutputToContain('already added')->assertSuccessful();
        $this->artisan('recruitment:import', ['paths' => [$this->dir], '--user' => 999])->assertFailed();
    }

    private function addSample(): Resume
    {
        return ResumeImport::add($this->sampleDocx(), 'RAMESH_PATEL.docx', $this->admin)[0];
    }
}
