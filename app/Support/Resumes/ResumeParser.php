<?php

namespace App\Support\Resumes;

use Carbon\CarbonImmutable;

/**
 * The details of a resume, from its text: name, contact details, personal details, education,
 * experience, skills and the rest. Resumes are laid out every which way, so this works from what
 * they have in common: section headings ("EDUCATION", "Personal Information:"), "Label : value" pairs,
 * education tables, and date ranges in the experience. Whatever it gets wrong can be corrected on the
 * resume's page.
 */
final class ResumeParser
{
    /** Highest qualification levels, lowest first: key => [label, rank]. */
    public const LEVELS = [
        'below10' => ['Below 10th', 0], '10th' => ['10th (SSC)', 1], '12th' => ['12th (HSC)', 2], 'iti' => ['ITI', 3],
        'diploma' => ['Diploma', 4], 'graduate' => ['Graduate', 5], 'postgraduate' => ['Post graduate', 6], 'doctorate' => ['Doctorate', 7],
    ];

    /** How each level is written (checked from the highest down). */
    private const LEVEL_PATTERNS = [
        'doctorate' => '/\bph\.?\s?d\b|doctorate/iu',
        'postgraduate' => '/\bm\.?\s?(?:e|tech|sc|com|a|b\.?a|c\.?a|pharm|s|ed|phil|des|arch|lib|sw)\b\.?|\b(?:mba|mca|mtech|msc|mcom|mbbs\s*md|pgdm|pgdca|pgdba)\b|post\s*-?\s*graduat|master|\bll\.?\s?m\b|\bpg\b/iu',
        'graduate' => '/\bb\.?\s?(?:e|tech|sc|com|a|b\.?a|c\.?a|pharm|ed|des|arch|lib|voc|sw|ms)\b\.?|\b(?:bba|bca|btech|bsc|bcom|mbbs|bds|bams|bhms|bpharm)\b|graduat|bachelor|\bll\.?\s?b\b|\bdegree\b/iu',
        'diploma' => '/diploma|polytechnic|\bd\.?\s?pharm|\bd\.?\s?ed\b/iu',
        'iti' => '/\bi\s?\.?\s?t\s?\.?\s?i\b|\bncvt\b|\bgcvt\b|\bscvt\b|apprentice/iu',
        '12th' => '/\bh\.?\s?s\.?\s?c\b|\b12\s*(?:th)?\b|\bxii(?:th)?\b|inter\s*-?\s*med|intermediate|higher\s*secondary|\bpuc\b|\+\s*2\b|senior\s*secondary|\bsr\.?\s*sec/iu',
        '10th' => '/\bs\.?\s?s\.?\s?c\b|\b10\s*(?:th)?\b|\bx(?:th)?\b|matric|high\s*school|secondary|\bs\.?\s?s\.?\s?l\.?\s?c\b/iu',
        'below10' => '/\b[5-9]\s*(?:th)?\s*(?:pass|std|standard)|\b(?:v|vi|vii|viii|ix)(?:th)?\s*(?:pass|std)|primary|middle\s*school/iu',
    ];

    /** Section headings as people write them (lower case, "&" as "and", no punctuation). */
    private const HEADINGS = [
        'objective' => ['objective', 'objectives', 'career objective', 'career objectives', 'carrier objective', 'job objective', 'professional objective',
            'summary', 'profile', 'profile summary', 'professional summary', 'career summary', 'career profile', 'about me', 'personal statement',
            'executive summary', 'professional profile', 'introduction'],
        'experience' => ['experience', 'experiences', 'work experience', 'working experience', 'professional experience', 'job experience', 'employment',
            'employment history', 'employment details', 'employment record', 'work history', 'experience details', 'industrial experience',
            'work details', 'career history', 'previous experience', 'present employment', 'current employment', 'professional background',
            'organisational experience', 'organizational experience', 'relevant experience', 'work profile', 'job profile', 'experience summary',
            'total experience', 'professional details', 'job details'],
        'responsibilities' => ['responsibilities', 'responsibility', 'job responsibilities', 'roles and responsibilities', 'role and responsibilities',
            'key responsibilities', 'duties', 'duties and responsibilities', 'job description', 'work responsibilities', 'roles'],
        'education' => ['education', 'educational qualification', 'educational qualifications', 'education qualification', 'education qualifications',
            'academic qualification', 'academic qualifications', 'academic details', 'academic profile', 'academics', 'qualification', 'qualifications',
            'educational details', 'education details', 'educational background', 'academic background', 'scholastic profile', 'academic record',
            'educational profile', 'qualification details', 'academic credentials', 'technical qualification', 'technical qualifications',
            'professional qualification', 'professional qualifications', 'education and training', 'education and qualification'],
        'skills' => ['skills', 'skill', 'key skills', 'technical skills', 'skill set', 'skillset', 'skills set', 'core skills', 'core competencies',
            'competencies', 'strengths', 'strength', 'my strengths', 'personal skills', 'soft skills', 'computer skills', 'computer knowledge',
            'computer proficiency', 'it skills', 'software skills', 'software known', 'technical knowledge', 'technical expertise', 'area of expertise',
            'areas of expertise', 'expertise', 'key strengths', 'professional skills', 'technical proficiency', 'additional skills', 'skills and abilities',
            'abilities', 'technical skill', 'key skill', 'strengths and skills', 'skills and strengths'],
        'personal' => ['personal details', 'personal detail', 'personal information', 'personal info', 'personal profile', 'personal data',
            'personal particulars', 'additional personal info', 'additional information', 'additional details', 'personal', 'bio data', 'biodata',
            'other details', 'contact details', 'contact information', 'contact', 'contact info', 'personal dossier', 'personal details and contact'],
        'hobbies' => ['hobbies', 'hobby', 'interests', 'hobbies and interests', 'interest', 'extra curricular activities', 'extracurricular activities',
            'co curricular activities', 'hobbies and interest'],
        'languages' => ['languages', 'languages known', 'language known', 'language', 'linguistic proficiency', 'language proficiency', 'known languages'],
        'certifications' => ['certifications', 'certification', 'certificates', 'certificate courses', 'trainings', 'training', 'training attended',
            'courses', 'additional qualification', 'additional qualifications', 'other qualification', 'other qualifications', 'licences', 'licenses',
            'courses and certifications', 'computer course', 'computer courses'],
        'projects' => ['projects', 'project', 'academic projects', 'project details', 'projects undertaken', 'major project', 'mini project', 'project work'],
        'achievements' => ['achievements', 'achievement', 'awards', 'awards and achievements', 'accomplishments', 'honors', 'honours'],
        'references' => ['references', 'reference', 'referees'],
        'declaration' => ['declaration', 'declaration and sign', 'declaration and signature', 'declaration sign', 'self declaration', 'undertaking'],
    ];

    /** Sections shown as they are under "More from the resume". */
    private const OTHER_SECTIONS = ['certifications' => 'Certifications and training', 'projects' => 'Projects', 'achievements' => 'Achievements', 'references' => 'References'];

    /** Labels before a value ("Date of Birth : ..."), by what they hold. */
    private const LABELS = [
        'father' => 'father(?:[\'’]?s)?\s*name|name\s*of\s*(?:the\s*)?father|fathers?|f\s*\/\s*h\s*name',
        'mother' => 'mother(?:[\'’]?s)?\s*name|mothers?',
        'spouse' => '(?:spouse|husband|wife)(?:[\'’]?s)?\s*name',
        'company' => '(?:current|present|last)\s*(?:company|employer|organi[sz]ation)|company\s*name|name\s*of\s*(?:the\s*)?(?:company|organi[sz]ation|employer)|employer|organi[sz]ation',
        'name' => 'full\s*name|candidate(?:[\'’]?s)?\s*name|applicant(?:[\'’]?s)?\s*name|name\s*of\s*(?:the\s*)?(?:candidate|applicant)|name',
        'dob' => 'date\s*of\s*birth|d\s*\.?\s*o\s*\.?\s*b\s*\.?|birth\s*date|born\s*on|birthday',
        'age' => 'age',
        'gender' => 'gender|sex',
        'marital' => 'marital\s*status|marital|married\s*status|civil\s*status',
        'nationality' => 'nationality|citizenship',
        'religion' => 'religion',
        'caste' => 'caste|category',
        'languages' => 'languages?\s*known|known\s*languages?|languages?\s*(?:spoken|proficiency)|languages?',
        'hobbies' => 'hobbies\s*(?:and|&)\s*interests?|hobbies|hobby|interests?',
        'address' => '(?:permanent|present|current|residential|correspondence|postal|home|local|mailing|communication)\s*address|address\s*for\s*communication|address|addr\.?',
        'phone' => '(?:mobile|mob|cell|contact|phone|ph|tel|telephone|whatsapp)\.?\s*(?:no|number|num)?\.?',
        'email' => 'e\s*-?\s*mail(?:\s*(?:id|address))?|mail\s*id',
        'passport' => 'passport(?:\s*(?:no|number))?\.?',
        'experience' => 'total\s*(?:work\s*)?experience|total\s*exp\.?|experience\s*\(?\s*in\s*years\s*\)?|years?\s*of\s*experience',
        'applied' => '(?:post|position|job)\s*applied\s*for|applied\s*for(?:\s*the\s*post\s*of)?|applying\s*for|post\s*applied|position\s*applied',
        'designation' => '(?:current|present|last)\s*(?:designation|position|role)|designation|job\s*title',
        'qualification' => '(?:highest|educational|education)\s*qualifications?|qualifications?|education',
        'skills' => '(?:key|technical|computer|it)\s*skills?|skills?',
        'salary_current' => '(?:current|present)\s*(?:salary|ctc)|last\s*drawn\s*salary|salary\s*drawn',
        'salary_expected' => 'expected\s*(?:salary|ctc)|salary\s*expect(?:ed|ation)s?',
        'notice' => 'notice\s*period',
        'height' => 'height',
        'weight' => 'weight',
        'blood' => 'blood\s*group',
        'licence' => '(?:driving\s*)?licen[cs]e(?:\s*no\.?)?',
        'pan' => 'pan\s*(?:card\s*)?(?:no\.?|number)?',
        'aadhaar' => '(?:aadh?a?a?r|adhaar|adhar)\s*(?:card\s*)?(?:no\.?|number)?|uid\s*(?:no\.?)?',
        'place' => 'place',
        'date' => 'date',
    ];

    /** Labels kept under "Other details", as shown. */
    private const DETAIL_LABELS = [
        'father' => "Father's name", 'mother' => "Mother's name", 'spouse' => "Spouse's name", 'age' => 'Age', 'nationality' => 'Nationality',
        'religion' => 'Religion', 'caste' => 'Caste / category', 'passport' => 'Passport no.', 'salary_current' => 'Current salary',
        'salary_expected' => 'Expected salary', 'notice' => 'Notice period', 'height' => 'Height', 'weight' => 'Weight', 'blood' => 'Blood group',
        'licence' => 'Driving licence', 'pan' => 'PAN', 'aadhaar' => 'Aadhaar',
    ];

    private const MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const COMPANY_WORDS = '/\b(?:ltd|limited|pvt|private|industries|industry|company|co\.|corporation|corp|enterprises?|associates?|association|chemicals?|pharma\w*|engineering|engineers|solutions?|services|works|group|llp|inc|technologies|technology|infra\w*|constructions?|electricals?|electronics|motors?|textiles?|steels?|cements?|fertili[sz]ers?|refiner(?:y|ies)|petro\w*|power|energy|agency|agencies|traders?|trading|consultants?|consultancy|contractors?|hospital|bank|institute|foods?|plastics?|polymers?|papers?|glass|automobiles?|logistics|manpower|facilit(?:y|ies)|systems?|exports?|products|mills?|laborator(?:y|ies)|labs?|projects|tyres?|breweries|brewery|plant)\b|\b[A-Z](?:\.[A-Z]){2,}\.?|\b[A-Z]{3,6}\b/u';

    private const JOB_WORDS = '/\b(?:technician|operator|engineer|draughtsman|draftsman|electrician|fitter|welder|helper|supervisor|manager|executive|assistant|officer|chemist|analyst|trainee|apprentice|clerk|accountant|driver|guard|foreman|machinist|mechanic|plumber|painter|rigger|store\s*keeper|storekeeper|inspector|designer|developer|programmer|co-?ordinator|in-?charge|attendant|worker|labou?rer|housekeeping|peon|specialist|consultant|administrator|receptionist|cashier|teacher|nurse|pharmacist|tester|surveyor|instructor|controller|planner|estimator|boiler|crane|forklift|loader|packer|cook|data\s*entry|tele-?caller|team\s*lead(?:er)?)\b/iu';

    private const LANGUAGES = [
        'gujarati' => 'Gujarati', 'gujrati' => 'Gujarati', 'gujarathi' => 'Gujarati', 'guj' => 'Gujarati', 'hindi' => 'Hindi', 'english' => 'English',
        'eng' => 'English', 'marathi' => 'Marathi', 'bengali' => 'Bengali', 'bangla' => 'Bengali', 'tamil' => 'Tamil', 'telugu' => 'Telugu',
        'kannada' => 'Kannada', 'malayalam' => 'Malayalam', 'punjabi' => 'Punjabi', 'urdu' => 'Urdu', 'odia' => 'Odia', 'oriya' => 'Odia',
        'bhojpuri' => 'Bhojpuri', 'rajasthani' => 'Rajasthani', 'marwari' => 'Marwari', 'sindhi' => 'Sindhi', 'konkani' => 'Konkani',
        'assamese' => 'Assamese', 'nepali' => 'Nepali', 'maithili' => 'Maithili', 'kutchi' => 'Kutchi', 'kachchhi' => 'Kutchi', 'sanskrit' => 'Sanskrit',
        'french' => 'French', 'german' => 'German', 'arabic' => 'Arabic', 'japanese' => 'Japanese',
    ];

    /** State => how it is written (two-letter forms only in capitals). */
    private const STATES = [
        'Gujarat' => ['gujarat', 'gujrat', 'gujarath', 'GJ'], 'Maharashtra' => ['maharashtra', 'maharastra', 'MH'], 'Rajasthan' => ['rajasthan', 'RJ'],
        'Madhya Pradesh' => ['madhya pradesh', 'm.p.', 'MP'], 'Uttar Pradesh' => ['uttar pradesh', 'uttarpradesh', 'u.p.', 'UP'], 'Bihar' => ['bihar'],
        'Jharkhand' => ['jharkhand'], 'Odisha' => ['odisha', 'orissa'], 'West Bengal' => ['west bengal', 'w.b.', 'WB'], 'Tamil Nadu' => ['tamil nadu', 'tamilnadu', 'TN'],
        'Karnataka' => ['karnataka'], 'Kerala' => ['kerala'], 'Andhra Pradesh' => ['andhra pradesh', 'a.p.', 'AP'], 'Telangana' => ['telangana'],
        'Punjab' => ['punjab'], 'Haryana' => ['haryana'], 'Delhi' => ['new delhi', 'delhi'], 'Himachal Pradesh' => ['himachal pradesh', 'himachal'],
        'Uttarakhand' => ['uttarakhand', 'uttaranchal'], 'Chhattisgarh' => ['chhattisgarh', 'chattisgarh', 'CG'], 'Assam' => ['assam'], 'Goa' => ['goa'],
        'Jammu and Kashmir' => ['jammu and kashmir', 'jammu', 'kashmir', 'J&K'], 'Tripura' => ['tripura'], 'Manipur' => ['manipur'], 'Meghalaya' => ['meghalaya'],
        'Mizoram' => ['mizoram'], 'Nagaland' => ['nagaland'], 'Sikkim' => ['sikkim'], 'Arunachal Pradesh' => ['arunachal pradesh', 'arunachal'],
        'Dadra and Nagar Haveli and Daman and Diu' => ['dadra', 'nagar haveli', 'daman', 'silvassa'], 'Puducherry' => ['puducherry', 'pondicherry'],
        'Chandigarh' => ['chandigarh'], 'Ladakh' => ['ladakh'],
    ];

    /** The state of a PIN code's first two digits. */
    private const PIN_STATES = [
        11 => 'Delhi', 12 => 'Haryana', 13 => 'Haryana', 14 => 'Punjab', 15 => 'Punjab', 16 => 'Chandigarh', 17 => 'Himachal Pradesh', 18 => 'Jammu and Kashmir',
        19 => 'Jammu and Kashmir', 20 => 'Uttar Pradesh', 21 => 'Uttar Pradesh', 22 => 'Uttar Pradesh', 23 => 'Uttar Pradesh', 24 => 'Uttar Pradesh',
        25 => 'Uttar Pradesh', 26 => 'Uttar Pradesh', 27 => 'Uttar Pradesh', 28 => 'Uttar Pradesh', 30 => 'Rajasthan', 31 => 'Rajasthan', 32 => 'Rajasthan',
        33 => 'Rajasthan', 34 => 'Rajasthan', 36 => 'Gujarat', 37 => 'Gujarat', 38 => 'Gujarat', 39 => 'Gujarat', 40 => 'Maharashtra', 41 => 'Maharashtra',
        42 => 'Maharashtra', 43 => 'Maharashtra', 44 => 'Maharashtra', 45 => 'Madhya Pradesh', 46 => 'Madhya Pradesh', 47 => 'Madhya Pradesh',
        48 => 'Madhya Pradesh', 49 => 'Chhattisgarh', 50 => 'Telangana', 51 => 'Andhra Pradesh', 52 => 'Andhra Pradesh', 53 => 'Andhra Pradesh',
        56 => 'Karnataka', 57 => 'Karnataka', 58 => 'Karnataka', 59 => 'Karnataka', 60 => 'Tamil Nadu', 61 => 'Tamil Nadu', 62 => 'Tamil Nadu',
        63 => 'Tamil Nadu', 64 => 'Tamil Nadu', 67 => 'Kerala', 68 => 'Kerala', 69 => 'Kerala', 70 => 'West Bengal', 71 => 'West Bengal', 72 => 'West Bengal',
        73 => 'West Bengal', 74 => 'West Bengal', 75 => 'Odisha', 76 => 'Odisha', 77 => 'Odisha', 78 => 'Assam', 80 => 'Bihar', 81 => 'Bihar', 82 => 'Jharkhand',
        83 => 'Jharkhand', 84 => 'Bihar', 85 => 'Bihar',
    ];

    /** Words that are never part of a person's name. */
    private const NOT_NAME = ['resume', 'curriculum', 'vitae', 'cv', 'biodata', 'bio', 'data', 'profile', 'objective', 'career', 'carrier', 'personal',
        'details', 'information', 'address', 'contact', 'mobile', 'phone', 'email', 'e-mail', 'mail', 'name', 'father', 'mother', 'date', 'birth',
        'education', 'experience', 'skills', 'summary', 'declaration', 'page', 'of', 'the', 'and', 'for', 'to', 'in', 'at', 'with', 'from', 'dear',
        'sir', 'madam', 'application', 'post', 'applied', 'job', 'position', 'company', 'limited', 'ltd', 'pvt', 'private', 'industries', 'engineer',
        'engineering', 'technician', 'operator', 'fitter', 'welder', 'electrician', 'helper', 'supervisor', 'diploma', 'iti', 'mechanical', 'electrical',
        'civil', 'chemical', 'india', 'indian', 'male', 'female', 'married', 'single', 'unmarried', 'hindu', 'muslim', 'gujarat', 'bharuch', 'resident',
        'village', 'dist', 'district', 'taluka', 'post', 'road', 'society', 'nagar', 'near', 'opp', 'street', 'plant', 'skill', 'hobbies', 'languages'];

    /** @var list<list<string>> */
    private array $lines;

    /** @var list<string> each line's section */
    private array $sectionOf = [];

    /** @var list<bool> each line is a heading */
    private array $isHeading = [];

    /** @var list<array<string, array{value: string, at: int}>> each line's labels => value */
    private array $labelsOf = [];

    private CarbonImmutable $today;

    /** @param  list<list<string>>  $lines */
    private function __construct(array $lines, private readonly string $fileName)
    {
        $this->today = CarbonImmutable::today();
        $this->lines = $this->prepare($lines);
        $this->sections();
        foreach ($this->lines as $i => $line) {
            $this->labelsOf[$i] = $this->isHeading[$i] ? [] : $this->labels($line);
        }
    }

    /**
     * @param  list<list<string>>  $lines
     * @return array<string, mixed>
     */
    public static function parse(array $lines, string $fileName = ''): array
    {
        return (new self($lines, $fileName))->fields();
    }

    /** @return array<string, mixed> */
    private function fields(): array
    {
        $education = $this->education();
        [$experience, $years, $company, $designation] = $this->experience();
        $address = $this->address();
        [$city, $state, $pincode] = $this->place($address);
        $qualification = $this->highest($education);

        return [
            'name' => $this->name(),
            ...$this->contact(),
            'date_of_birth' => $this->birthDate()?->toDateString(),
            'gender' => $this->gender(),
            'marital_status' => $this->marital(),
            'languages' => $this->languages(),
            'address' => $address,
            'city' => $city,
            'state' => $state,
            'pincode' => $pincode,
            'applied_for' => $this->firstLabel('applied'),
            'qualification' => $qualification[0],
            'qualification_level' => $qualification[1],
            'education' => $education,
            'experience_years' => $years,
            'current_company' => $company,
            'designation' => $designation,
            'experience' => $experience,
            'skills' => $this->skills(),
            'objective' => $this->sectionText('objective', ' ', 1500),
            'hobbies' => $this->hobbies(),
            'details' => $this->details(),
            'sections' => $this->otherSections(),
        ];
    }

    // ---- Lines, headings and labels -------------------------------------------------------------------------

    /**
     * @param  list<list<string>>  $lines
     * @return list<list<string>>
     */
    private function prepare(array $lines): array
    {
        $out = [];
        $headingWords = implode('|', array_map(fn ($h) => str_replace(' AND ', ' (?:AND|&) ', preg_quote(mb_strtoupper($h), '/')), array_merge(...array_values(self::HEADINGS))));
        foreach ($lines as $line) {
            $cells = array_values(array_filter(array_map(fn ($c) => ResumeLines::clean((string) $c), $line), fn ($c) => $c !== ''));
            if (! $cells) {
                continue;
            }
            // A heading in capitals stuck to the end of the line before it ("Bharuch Gujrat EDUCATION").
            if (count($cells) === 1 && preg_match('/^(.*\S)\s+((?:'.$headingWords.'))\s*:?$/u', $cells[0], $m) && mb_strtoupper($m[1]) !== $m[1]) {
                $out[] = [$m[1]];
                $out[] = [$m[2]];

                continue;
            }
            $out[] = $cells;
        }

        return $out;
    }

    private static function headingKey(string $text): string
    {
        $text = mb_strtolower(str_replace('&', ' and ', $text));
        $text = (string) preg_replace('/[^\p{L}\s]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** The section a heading starts, and what follows it on the same line ("Skills: welding"). */
    private static function heading(array $cells): ?array
    {
        static $lookup = null;
        if ($lookup === null) {
            foreach (self::HEADINGS as $section => $phrases) {
                foreach ($phrases as $phrase) {
                    $lookup[$phrase] = $section;
                }
            }
        }
        $cells = array_values(array_filter($cells, fn ($c) => ! preg_match('/^[:\-–—]+$/u', $c)));
        if (count($cells) === 1 && mb_strlen($cells[0]) <= 60 && isset($lookup[self::headingKey($cells[0])])) {
            return [$lookup[self::headingKey($cells[0])], ''];
        }
        if ($cells && preg_match('/^([^:]{3,40}?)\s*[:：]+\s*(.*)$/u', $cells[0], $m) && isset($lookup[self::headingKey($m[1])])) {
            $rest = trim($m[2].' '.implode(' ', array_slice($cells, 1)));

            return [$lookup[self::headingKey($m[1])], $rest];
        }
        // "Skills | welding, fitting" as a table row starts the skills (hobbies and languages rows are labels).
        if (count($cells) === 2 && mb_strlen($cells[0]) <= 40 && isset($lookup[self::headingKey($cells[0])]) && in_array($lookup[self::headingKey($cells[0])], ['skills', 'objective'], true)) {
            return [$lookup[self::headingKey($cells[0])], $cells[1]];
        }

        return null;
    }

    private function sections(): void
    {
        $section = 'top';
        $lines = [];
        foreach ($this->lines as $line) {
            $heading = self::heading($line);
            // "Qualification : B.Com" and "Experience : 5 years" are values, not headings, unless in a section of their own.
            if ($heading !== null && $heading[1] !== '' && in_array($heading[0], ['education', 'experience', 'personal'], true) && count($line) <= 3) {
                $heading = null;
            }
            if ($heading !== null) {
                $section = $heading[0] === 'responsibilities' ? 'experience' : $heading[0];
                $lines[] = $line;
                $this->sectionOf[] = $section;
                $this->isHeading[] = true;
                if ($heading[1] !== '') {
                    $lines[] = [$heading[1]];
                    $this->sectionOf[] = $section;
                    $this->isHeading[] = false;
                }

                continue;
            }
            $lines[] = $line;
            $this->sectionOf[] = $section;
            $this->isHeading[] = false;
        }
        $this->lines = $lines;
    }

    /**
     * "Label : value" pairs on a line; a label needs a colon, a tab or the end of the line after it.
     *
     * @param  list<string>  $cells
     * @return array<string, array{value: string, at: int}>
     */
    private function labels(array $cells): array
    {
        static $pattern = null;
        if ($pattern === null) {
            $alternatives = [];
            foreach (self::LABELS as $field => $regex) {
                $alternatives[] = "(?<{$field}>{$regex})";
            }
            $pattern = '/(?<![\p{L}\p{N}])(?:'.implode('|', $alternatives).')\s*(?:\([^)]{0,20}\))?\s*(?=[:：=\t]|\s[-–]\s|$)/iu';
        }
        $text = implode("\t", $cells);
        if (! preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return [];
        }
        // Where each label starts and its value begins. A label counts at the start of the line or of a cell, or
        // after another label's value ("Mobile No: 98... E-Mail: ..."); not in the middle of running text.
        $starts = [];
        foreach ($matches as $match) {
            $field = null;
            foreach (array_keys(self::LABELS) as $name) {
                if (isset($match[$name]) && $match[$name][1] >= 0 && $match[$name][0] !== '') {
                    $field = $name;
                    break;
                }
            }
            $at = $match[0][1];
            if ($field === null || ($at > 0 && ! $starts && $text[$at - 1] !== "\t")) {
                continue;
            }
            $starts[] = [$field, $at, $at + strlen($match[0][0])];
        }
        $found = [];
        foreach ($starts as $k => [$field, $at, $from]) {
            $to = $starts[$k + 1][1] ?? strlen($text);
            $value = substr($text, $from, max(0, $to - $from));
            // Not a hyphen the value breaks at ("Dis-" / "Jaunpur" on the next line).
            $value = trim((string) preg_replace('/^[\s:：=\-–—.]+|[\s,;:]+$|(?<=\s)[\-–—]+$/u', '', $value));
            $value = trim((string) preg_replace('/\s*\t\s*/u', ' ', $value));
            $found[$field] ??= ['value' => $value, 'at' => $at];
        }

        return $found;
    }

    /** The first value of a label, in any section; with $continued, an address-like value goes on over the next lines. */
    private function firstLabel(string $field, bool $continued = false): ?string
    {
        foreach ($this->labelsOf as $i => $labels) {
            if (! isset($labels[$field])) {
                continue;
            }
            $value = $labels[$field]['value'];
            if ($continued) {
                $parts = $value === '' ? [] : [$value];
                for ($j = $i + 1; $j < count($this->lines) && $j <= $i + 4; $j++) {
                    $next = implode(' ', $this->lines[$j]);
                    if ($this->isHeading[$j] || $this->labelsOf[$j] || count($this->lines[$j]) > 2 || mb_strlen($next) > 120
                        || str_contains($next, '@') || preg_match('/[6-9]\d{9}/', (string) preg_replace('/[\s\-]/', '', $next))) {
                        break;
                    }
                    $parts[] = implode(', ', $this->lines[$j]);
                    if (preg_match('/\b[1-9]\d{2}\s?\d{3}\b/', end($parts)) && count($parts) > 1) {
                        break; // the PIN code ends an address
                    }
                }
                // A line that broke at a hyphen ("Dis-" / "Jaunpur") goes on without a comma.
                $value = '';
                foreach ($parts as $k => $part) {
                    $value .= $k === 0 ? $part : (str_ends_with($value, '-') ? $part : ', '.$part);
                }
            }
            if ($value !== '') {
                return mb_substr($value, 0, 500);
            }
        }

        return null;
    }

    /**
     * Content lines of a section (not its heading, nor "label: value" lines).
     *
     * @return list<list<string>>
     */
    private function sectionLines(string $section, bool $withLabels = false): array
    {
        $out = [];
        foreach ($this->lines as $i => $line) {
            if ($this->sectionOf[$i] === $section && ! $this->isHeading[$i] && ($withLabels || ! $this->labelsOf[$i])) {
                $out[] = $line;
            }
        }

        return $out;
    }

    private function sectionText(string $section, string $glue, int $limit): ?string
    {
        $text = implode($glue, array_map(fn ($line) => implode(' ', $line), $this->sectionLines($section)));
        $text = trim((string) preg_replace('/[ \t]+/u', ' ', $text));

        return $text === '' ? null : mb_substr($text, 0, $limit);
    }

    // ---- Name and contact ----------------------------------------------------------------------------------

    private function name(): ?string
    {
        $labeled = $this->firstLabel('name');
        if ($labeled !== null && ($name = $this->asName($labeled)) !== null) {
            return $name;
        }
        // The first name-like line at the top, before the first section.
        $seen = 0;
        foreach ($this->lines as $i => $line) {
            if ($this->sectionOf[$i] !== 'top' && $seen > 0 || $seen > 14) {
                break;
            }
            $seen++;
            foreach ($line as $cell) {
                if (($name = $this->asName($cell)) !== null) {
                    return $name;
                }
            }
        }
        // A name on the line of a phone number or email, or just above it (a text box read after the rest).
        $contact = '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}|(?<!\d)(?:\+?91[\s\-]*)?[6-9](?:[\s\-]?\d){9}(?!\d)/u';
        foreach ($this->lines as $i => $line) {
            if (! preg_match($contact, implode(' ', $line))) {
                continue;
            }
            foreach ([$line, $this->lines[$i - 1] ?? [], $this->lines[$i - 2] ?? []] as $candidate) {
                foreach ($candidate as $cell) {
                    if (($name = $this->asName($cell)) !== null) {
                        return $name;
                    }
                }
            }
        }
        // From the file name ("RAMESH_PATEL-resume.pdf").
        $base = (string) preg_replace('/[_\-.()\[\]+]+/u', ' ', pathinfo($this->fileName, PATHINFO_FILENAME));
        $brand = array_filter(array_map('mb_strtolower', [config('branding.name'), 'srympex']));
        $words = array_filter(preg_split('/\s+/u', $base) ?: [], fn ($w) => $w !== '' && ! preg_match('/\d/', $w)
            && ! in_array(mb_strtolower($w), [...$brand, 'resume', 'cv', 'biodata', 'updated', 'update', 'new', 'latest', 'final', 'copy', 'profile', 'my', 'doc', 'file'], true));

        return $this->asName(implode(' ', $words));
    }

    /** The text as a person's name, or null when it does not look like one. */
    private function asName(string $text): ?string
    {
        $text = (string) preg_replace('/\S+@\S+|https?:\/\/\S+|www\.\S+/u', ' ', $text);
        $text = (string) preg_replace('/(?:\+?91[\s\-]*)?[6-9](?:[\s\-]?\d){9}|\d+/u', ' ', $text);
        $text = (string) preg_replace('/\([^)]*\)|\[[^\]]*\]/u', ' ', $text);
        $text = (string) preg_replace('/\b(?:resume|curriculum\s*vitae|cv|bio[\s\-]*data|name)\b\s*[:\-]?/iu', ' ', $text);
        $text = (string) preg_replace('/^\s*(?:mr|mrs|ms|miss|shri|shree|smt|kum|dr|er)\.?\s+/iu', '', trim($text));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t.,-:");
        if ($text === '' || mb_strlen($text) > 50 || preg_match('/[,:;\/@&]/u', $text)) {
            return null;
        }
        $words = explode(' ', $text);
        if (count($words) < 2 || count($words) > 5) {
            return null;
        }
        foreach ($words as $word) {
            if (! preg_match('/^\p{L}[\p{L}.\'’]*$/u', $word) || in_array(mb_strtolower(rtrim($word, '.')), self::NOT_NAME, true)) {
                return null;
            }
        }
        if (preg_match(self::JOB_WORDS, $text)) {
            return null;
        }

        return self::titleCase($text);
    }

    private static function titleCase(string $text): string
    {
        if (mb_strtoupper($text) === $text || mb_strtolower($text) === $text) {
            $text = mb_convert_case(mb_strtolower($text), MB_CASE_TITLE);
            // Initials stay capitals: "H. D. Sindha".
            $text = (string) preg_replace_callback('/\b(\p{L})\./u', fn ($m) => mb_strtoupper($m[1]).'.', $text);
        }

        return $text;
    }

    /** @return array{phone: ?string, alternate_phone: ?string, email: ?string} */
    private function contact(): array
    {
        $labeled = implode(' ', array_filter([$this->firstLabel('phone')]));
        $all = $labeled.' '.implode("\n", array_map(fn ($line) => implode('  ', $line), $this->lines));
        preg_match_all('/(?<![\d\/\-.])(?:\+?\s*91[\s\-.]*|0)?([6-9](?:[\s\-.]?\d){9})(?![\d\/])/u', $all, $phones);
        $numbers = array_values(array_unique(array_map(fn ($p) => (string) preg_replace('/\D/', '', $p), $phones[1])));
        preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(?:\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}/u', $all, $email);
        $email = isset($email[0]) ? mb_strtolower(rtrim($email[0], '.')) : null;

        return [
            'phone' => $numbers[0] ?? null,
            'alternate_phone' => $numbers[1] ?? null,
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
        ];
    }

    // ---- Personal details ---------------------------------------------------------------------------------

    private function birthDate(): ?CarbonImmutable
    {
        $values = array_filter([$this->firstLabel('dob')]);
        foreach ($this->lines as $line) {
            $text = implode(' ', $line);
            if (preg_match('/\bbirth|\bd\.?o\.?b\b|\bborn\b/iu', $text)) {
                $values[] = $text;
            }
        }
        foreach ($values as $value) {
            $date = $this->date($value, true);
            if ($date !== null && $date->diffInYears($this->today) >= 14 && $date->diffInYears($this->today) <= 80) {
                return $date;
            }
        }

        return null;
    }

    /** A date written the Indian way (day first): 13/02/1992, 06-06-2003, 6 June 2003, June 6, 2003, 2003-06-06. */
    private function date(string $text, bool $birth = false): ?CarbonImmutable
    {
        $months = self::MONTHS;
        $make = function (int $year, int $month, int $day) use ($birth): ?CarbonImmutable {
            if ($year < 100) {
                $year += ($birth ? $year > (int) $this->today->format('y') - 10 : $year > (int) $this->today->format('y') + 1) ? 1900 : 2000;
            }
            if ($month > 12 && $day <= 12) {
                [$month, $day] = [$day, $month];
            }

            return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : null;
        };
        if (preg_match('/\b(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\b/u', $text, $m)) {
            return $make((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/\b(\d{1,2})\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{4}|\d{2})\b/u', $text, $m)) {
            return $make((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        if (preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?[\s\-\/.,]*('.$months.')[a-z]*\.?[\s\-\/.,\']*(\d{4}|\d{2})\b/iu', $text, $m)) {
            return $make((int) $m[3], self::month($m[2]), (int) $m[1]);
        }
        if (preg_match('/\b('.$months.')[a-z]*\.?\s*(\d{1,2})(?:st|nd|rd|th)?,?\s*(\d{4})\b/iu', $text, $m)) {
            return $make((int) $m[3], self::month($m[1]), (int) $m[2]);
        }

        return null;
    }

    private static function month(string $name): int
    {
        return (int) array_search(mb_substr(mb_strtolower($name), 0, 3), ['', 'jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true);
    }

    private function gender(): ?string
    {
        $value = mb_strtolower((string) $this->firstLabel('gender'));
        if ($value !== '') {
            return match (true) {
                (bool) preg_match('/\b(?:female|woman|f)\b/u', $value) => 'female',
                (bool) preg_match('/\b(?:male|man|m)\b/u', $value) => 'male',
                (bool) preg_match('/\b(?:transgender|other)\b/u', $value) => 'transgender',
                default => null,
            };
        }
        // A lone "Male" or "Female" among the personal details.
        $words = $this->personalWords();

        return in_array('female', $words, true) ? 'female' : (in_array('male', $words, true) ? 'male' : null);
    }

    /** @return list<string> lone words of the personal details ("Male", "Married"), in lower case. */
    private function personalWords(): array
    {
        $words = [];
        foreach ($this->lines as $i => $line) {
            if (in_array($this->sectionOf[$i], ['personal', 'top'], true)) {
                foreach ($line as $cell) {
                    if (mb_strlen($cell) <= 12) {
                        $words[] = mb_strtolower(trim($cell, ' .'));
                    }
                }
            }
        }

        return $words;
    }

    private function marital(): ?string
    {
        $value = mb_strtolower((string) $this->firstLabel('marital'));
        $lone = array_values(array_intersect($this->personalWords(), ['married', 'unmarried', 'single', 'divorced', 'widow', 'widowed', 'widower']));
        foreach (array_filter([$value, $lone[0] ?? '']) as $text) {
            $status = match (true) {
                (bool) preg_match('/\bun-?married\b|\bsingle\b|\bbachelor\b|\bnot\s*married\b/u', $text) => 'single',
                (bool) preg_match('/\bmarried\b/u', $text) => 'married',
                (bool) preg_match('/\bdivorc/u', $text) => 'divorced',
                (bool) preg_match('/\bwidow/u', $text) => 'widowed',
                (bool) preg_match('/\bseparated\b/u', $text) => 'other',
                default => null,
            };
            if ($status !== null) {
                return $status;
            }
        }

        return null;
    }

    private function languages(): ?string
    {
        $text = (string) $this->firstLabel('languages');
        if ($text === '') {
            $text = implode(', ', array_map(fn ($l) => implode(', ', $l), $this->sectionLines('languages')));
        }
        $found = [];
        foreach (preg_split('/[,\/&;|+]|\band\b|\s{2,}|\t/iu', $text) ?: [] as $part) {
            $part = trim((string) preg_replace('/\((?:[^)]*)\)|\b(?:read|write|speak|speaking|writing|reading|fluent|fluently|basic|good|excellent|average|mother\s*tongue|native|r\s*\/\s*w\s*\/\s*s)\b/iu', ' ', $part));
            $words = preg_split('/\s+/u', $part) ?: [];
            $known = array_filter($words, fn ($w) => isset(self::LANGUAGES[mb_strtolower(trim($w, '.'))]));
            if ($known && count($known) === count(array_filter($words))) {
                foreach ($known as $word) {
                    $found[] = self::LANGUAGES[mb_strtolower(trim($word, '.'))];
                }
            } elseif ($part !== '' && mb_strlen($part) <= 15 && preg_match('/^\p{L}+$/u', $part)) {
                $found[] = mb_convert_case($part, MB_CASE_TITLE);
            }
        }
        $found = array_values(array_unique($found));

        return $found ? implode(', ', array_slice($found, 0, 10)) : null;
    }

    private function hobbies(): ?string
    {
        $value = $this->firstLabel('hobbies') ?? $this->sectionText('hobbies', ', ', 300);

        return $value === null ? null : mb_substr($value, 0, 300);
    }

    private function address(): ?string
    {
        $address = $this->firstLabel('address', true);
        if ($address === null) {
            // An unlabelled address near the top: a line with a PIN code or "Dist."/"Ta."/"At & Po".
            foreach ($this->lines as $i => $line) {
                if (! in_array($this->sectionOf[$i], ['top', 'personal'], true)) {
                    continue;
                }
                $text = implode(', ', $line);
                if (mb_strlen($text) < 150 && preg_match('/\b(?:dist|district|ta|tal|taluka|at\s*(?:&|and)?\s*po|at\s*post|vill(?:age)?|po)\b\.?|\b[1-9]\d{2}\s?\d{3}\b(?!\d)/iu', $text)
                    && ! preg_match('/[6-9]\d{9}/', (string) preg_replace('/\D/', '', $text)) && ! str_contains($text, '@')) {
                    $address = $text;
                    break;
                }
            }
        }

        return $address === null ? null : trim((string) preg_replace(['/\.\s*,/u', '/\s*,\s*,+\s*/u'], [',', ', '], $address), ' ,');
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} city or district, state, PIN code */
    private function place(?string $address): array
    {
        if ($address === null) {
            return [null, null, null];
        }
        $pincode = preg_match('/(?<!\d)([1-9]\d{2})\s?(\d{3})(?!\d)/u', $address, $m) ? $m[1].$m[2] : null;

        $state = null;
        foreach (self::STATES as $name => $forms) {
            foreach ($forms as $form) {
                $caps = mb_strtoupper($form) === $form;
                if (preg_match('/(?<![\p{L}])'.preg_quote($form, '/').'(?![\p{L}])/'.($caps ? 'u' : 'iu'), $address)) {
                    $state = $name;
                    break 2;
                }
            }
        }
        if ($state === null && $pincode !== null) {
            $state = self::PIN_STATES[(int) substr($pincode, 0, 2)] ?? null;
        }

        $city = null;
        if (preg_match('/\b(?:dist(?:rict)?|dis|jilla|zilla)\b\.?\s*[:\-.]?\s*(\p{L}{3,}(?:\s+\p{L}{3,})?)/iu', $address, $m)) {
            $city = $m[1];
        } elseif (preg_match('/(\p{L}{3,})[\s,.\-]*[1-9]\d{2}\s?\d{3}(?!\d)/u', $address, $m)) {
            $city = $m[1];
        } else {
            $parts = array_values(array_filter(array_map('trim', preg_split('/[,\n]/u', $address) ?: []), fn ($p) => $p !== ''
                && ! preg_match('/\d/', $p) && ! in_array(mb_strtolower($p), ['india', mb_strtolower((string) $state)], true)));
            $last = end($parts);
            $city = $last !== false && mb_strlen($last) <= 25 ? $last : null;
        }
        if ($city !== null) {
            // Not the state's name, nor two words when the second is the state.
            foreach (self::STATES[$state] ?? [] as $form) {
                $city = trim((string) preg_replace('/\s+'.preg_quote($form, '/').'$/iu', '', $city));
            }
            $city = in_array(mb_strtolower($city), array_map('mb_strtolower', array_merge([(string) $state], self::STATES[$state] ?? [])), true) ? null : mb_convert_case(mb_strtolower($city), MB_CASE_TITLE);
        }

        return [$city ?: null, $state, $pincode];
    }

    /** @return array<string, string> */
    private function details(): array
    {
        $details = [];
        foreach ($this->labelsOf as $i => $labels) {
            foreach ($labels as $field => $label) {
                if (isset(self::DETAIL_LABELS[$field]) && $label['value'] !== '' && ! isset($details[self::DETAIL_LABELS[$field]])) {
                    $details[self::DETAIL_LABELS[$field]] = mb_substr($label['value'], 0, 200);
                }
            }
            // Other "label : value" rows of the personal details (with the colon, so stray table cells are not taken).
            $line = $this->lines[$i];
            if (! $labels && in_array($this->sectionOf[$i], ['personal', 'top'], true) && (in_array(':', $line, true) || str_ends_with($line[0], ':'))) {
                $cells = array_values(array_filter(array_map(fn ($c) => trim($c, ' :'), $line), fn ($c) => $c !== ''));
                if (count($cells) === 2 && mb_strlen($cells[0]) <= 25 && preg_match('/^\p{L}[\p{L}\s.\'’\/]*$/u', $cells[0]) && str_word_count($cells[0]) <= 4
                    && self::levelOf($cells[0]) === null) {
                    $details[mb_convert_case(mb_strtolower(trim($cells[0], ' .:')), MB_CASE_TITLE)] ??= mb_substr($cells[1], 0, 200);
                }
            }
        }

        return array_slice($details, 0, 30, true);
    }

    // ---- Education -------------------------------------------------------------------------------------------

    /** @return list<array{course: string, institute: ?string, board: ?string, score: ?string, year: ?string}> */
    private function education(): array
    {
        $rows = [];
        $columns = null;
        $skipped = 0;
        foreach ($this->lines as $i => $line) {
            $header = count($line) >= 3 ? $this->educationHeader($line) : null;
            if ($header !== null) {
                $columns = $header;
                $skipped = 0;

                continue;
            }
            if ($columns !== null) {
                $text = implode(' ', $line);
                if (count($line) >= 2 && $this->level($line[0]) !== null || count($line) >= 2 && preg_match('/\b(?:19|20)\d{2}\b/', $text) && $this->level($text) !== null) {
                    $skipped = 0;
                    $entry = ['course' => '', 'institute' => null, 'board' => null, 'score' => null, 'year' => null];
                    if (count($line) === count($columns)) {
                        foreach ($line as $k => $cell) {
                            $entry[$columns[$k]] = trim(($entry[$columns[$k]] ?? '').' '.$cell);
                        }
                    } else {
                        // Cells missing or split (a PDF of a table): the course first, the rest by what they look like.
                        $entry = $this->educationLine($line, $text);
                    }
                    if (preg_match('/\b((?:19|20)\d{2})\b(?!.*\b(?:19|20)\d{2}\b)/u', (string) ($entry['year'] ?? $text), $year)) {
                        $entry['year'] = $year[1];
                    }
                    if ($entry['course'] !== '') {
                        $rows[] = $entry;
                    }

                    continue;
                }
                // A cell's text that wrapped onto lines of its own (in a PDF): the table goes on after it.
                if (! $this->isHeading[$i] && mb_strlen($text) <= 80 && ++$skipped <= 6) {
                    continue;
                }
                $columns = null;
            }
            // Without a table: a line naming a qualification and a year, in the education section.
            if ($this->sectionOf[$i] === 'education' && ! $this->isHeading[$i]) {
                $text = implode(' ', $line);
                if ($this->level($text) !== null && preg_match('/\b((?:19|20)\d{2})\b(?!.*\b(?:19|20)\d{2}\b)/u', $text, $year)) {
                    $rows[] = ['year' => $year[1]] + $this->educationLine($line, $text);
                }
            }
        }

        return array_slice($rows, 0, 15);
    }

    /**
     * The column types of an education table's heading row, or null when the line is not one.
     *
     * @param  list<string>  $line
     * @return array<int, string>|null
     */
    private function educationHeader(array $line): ?array
    {
        $types = [];
        foreach ($line as $k => $cell) {
            $types[$k] = match (true) {
                (bool) preg_match('/percent|%|cgpa|cpi|spi|sgpa|grade|marks|result|division|class\s*obtained|score|aggregate|obtained/iu', $cell) => 'score',
                (bool) preg_match('/degree|course|qualification|exam|standard|\bstd\b|education|stream|program|certificate|^class$|^level$/iu', $cell) => 'course',
                (bool) preg_match('/year|passing|passed|session|batch|duration/iu', $cell) => 'year',
                (bool) preg_match('/board|universit/iu', $cell) => 'board',
                (bool) preg_match('/institut|school|college|centre|center|name\s*of/iu', $cell) => 'institute',
                default => null,
            };
            if ($types[$k] === null || mb_strlen($cell) > 40) {
                return null;
            }
        }
        $distinct = array_unique($types);

        return count($distinct) >= 2 && (in_array('course', $distinct, true) || in_array('year', $distinct, true)) ? $types : null;
    }

    /**
     * A course from a line that is not laid out as its table: "S.S.C. from GSEB with 54% in 2018", or a row
     * whose cells moved about.
     *
     * @param  list<string>  $line
     * @return array{course: string, institute: ?string, board: ?string, score: ?string, year: ?string}
     */
    private function educationLine(array $line, string $text): array
    {
        $course = count($line) > 1 ? $line[0] : trim((string) preg_split('/\s+(?:from|with|in|at|passed|-|–)\s+|,/iu', $text)[0]);

        return [
            'course' => mb_substr($course, 0, 120),
            'institute' => $this->cellLike(array_slice($line, 1), '/school|college|institut|vidyalay|vidhyalay|vidyalaya|academy|polytechnic|centre|center/iu'),
            'board' => $this->cellLike(array_slice($line, 1), '/board|universit|\b(?:gseb|gshseb|cbse|icse|ncvt|gcvt|scvt|gtu|msbte|nios)\b/iu'),
            'score' => preg_match('/\d{1,3}(?:\.\d{1,2})?\s*%|\d(?:\.\d{1,2})?\s*(?:cgpa|cpi|spi|sgpa)|\b(?:first|second|third|1st|2nd|3rd|pass)\s*(?:class|division)\b|distinction/iu', $text, $score) ? $score[0] : null,
            'year' => null,
        ];
    }

    /** @param  list<string>  $line */
    private function cellLike(array $line, string $pattern): ?string
    {
        foreach ($line as $cell) {
            if (preg_match($pattern, $cell)) {
                return mb_substr($cell, 0, 150);
            }
        }

        return null;
    }

    /** The qualification level a course name is. */
    public static function levelOf(?string $course): ?string
    {
        if ($course === null || trim($course) === '') {
            return null;
        }
        foreach (self::LEVEL_PATTERNS as $level => $pattern) {
            if (preg_match($pattern, $course)) {
                return $level;
            }
        }

        return null;
    }

    private function level(string $text): ?string
    {
        return self::levelOf($text);
    }

    /**
     * The highest qualification (as written) and its level.
     *
     * @param  list<array{course: string}>  $education
     * @return array{0: ?string, 1: ?string}
     */
    private function highest(array $education): array
    {
        $best = [null, null];
        $rank = -1;
        $candidates = array_map(fn ($row) => $row['course'], $education);
        // Also a "Qualification : B.Com" label, and a degree written next to the name.
        foreach (array_filter([$this->firstLabel('qualification')]) as $value) {
            $candidates[] = $value;
        }
        foreach (array_slice($this->lines, 0, 4) as $line) {
            foreach ($line as $cell) {
                if (preg_match('/\(([^)]{2,60})\)/u', $cell, $m) && self::levelOf($m[1]) !== null) {
                    $candidates[] = $m[1];
                }
            }
        }
        foreach ($candidates as $course) {
            $level = self::levelOf($course);
            if ($level !== null && self::LEVELS[$level][1] > $rank) {
                $rank = self::LEVELS[$level][1];
                $best = [mb_substr(trim($course), 0, 150), $level];
            }
        }

        return $best;
    }

    // ---- Experience ------------------------------------------------------------------------------------------

    /**
     * The jobs, the total years, and the current (or last) company and designation.
     *
     * @return array{0: list<array<string, ?string>>, 1: ?float, 2: ?string, 3: ?string}
     */
    private function experience(): array
    {
        $date = '(?:\d{1,2}[\/\-.]\d{1,2}[\/\-.](?:\d{4}|\d{2})|\d{1,2}[\/\-.](?:19|20)\d{2}|(?:\d{1,2}(?:st|nd|rd|th)?[\s\-\/.,]*)?(?:'.self::MONTHS.')[a-z]*\.?[\s\-\/.,\']*(?:\d{4}|\d{2})|(?:19|20)\d{2})';
        $open = 'till\s*(?:date|now|today)?|to\s*date|todate|present|current(?:ly)?|now|today|continu(?:e|ing)|ongoing|running|still\s*working|working|onwards?';
        $range = '/(?<![\d\/])(?:from\s+|since\s+)?('.$date.')(?:\s*(?:-|–|—|to|till|until|upto|up\s*to|~)\s*('.$date.'|'.$open.'|\d{2}(?![\d\/]))?|\s+(onwards?))(?![\d\/])/iu';

        $entries = [];
        $current = null;
        $preamble = [];
        foreach ($this->lines as $i => $line) {
            if ($this->sectionOf[$i] !== 'experience' || $this->isHeading[$i]) {
                continue;
            }
            $text = implode("\t", $line);
            $labels = $this->labelsOf[$i];
            if (isset($labels['company'])) {
                if ($current !== null && $current['company'] !== null) {
                    $entries[] = $current;
                    $current = null;
                }
                $current ??= self::job();
                $current['company'] = mb_substr($labels['company']['value'], 0, 150) ?: null;
            }
            if (isset($labels['designation'])) {
                $current ??= self::job();
                $current['designation'] ??= mb_substr($labels['designation']['value'], 0, 100) ?: null;
            }
            if (preg_match($range, $text, $m)) {
                if ($current !== null && $current['from'] !== null) {
                    $entries[] = $current;
                    $current = null;
                }
                $current ??= self::job();
                [$from, $to, $isOpen] = $this->period($m[1], $m[2] ?? '', isset($m[3]) && $m[3] !== '');
                $current['period'] = trim((string) preg_replace('/\s+/u', ' ', $m[0]));
                $current['from'] = $from?->toDateString();
                $current['to'] = $isOpen ? 'present' : $to?->toDateString();
                // The line without its dates (cells that were only the dates go).
                $rest = [];
                foreach ($line as $cell) {
                    $left = str_contains($m[0], $cell) ? '' : trim(str_replace($m[0], '', $cell), " \t,;:-–");
                    if ($left !== '' && $left !== '.') {
                        $rest[] = $left;
                    }
                }
                $current['lines'][] = $rest;

                continue;
            }
            if ($current !== null) {
                if (! isset($labels['company']) && ! isset($labels['designation'])) {
                    $current['lines'][] = $line;
                }
            } else {
                $preamble[] = $line;
            }
        }
        if ($current !== null) {
            $entries[] = $current;
        }

        // Each job's company and designation, from its lines.
        $sentences = [];
        foreach ($entries as $k => $entry) {
            foreach ($entry['lines'] as $line) {
                foreach ($line as $cell) {
                    $sentences[] = $cell;
                    if (str_word_count($cell) > 7 || preg_match('/\b(?:working|worked|employed|experience)\b/iu', $cell)) {
                        $entry['designation'] ??= $this->designationIn($cell);
                        $entry['company'] ??= $this->companyIn($cell);
                        $entry['details'][] = $cell;

                        continue;
                    }
                    if ($entry['company'] === null && preg_match(self::COMPANY_WORDS, $cell) && ! preg_match(self::JOB_WORDS, $cell)) {
                        $entry['company'] = mb_substr($cell, 0, 150);
                    } elseif ($entry['designation'] === null && preg_match(self::JOB_WORDS, $cell) && str_word_count($cell) <= 6) {
                        $entry['designation'] = mb_substr($cell, 0, 100);
                    } elseif ($entry['company'] === null && $entry['designation'] === null && str_word_count($cell) <= 8 && ! preg_match('/^(?:responsibilit|duties|role)/iu', $cell)) {
                        $entry['company'] = mb_substr($cell, 0, 150);
                    } else {
                        $entry['details'][] = $cell;
                    }
                }
            }
            $entries[$k] = $entry;
        }
        foreach ($preamble as $line) {
            foreach ($line as $cell) {
                $sentences[] = $cell;
            }
        }

        $jobs = array_map(fn ($e) => [
            'period' => $e['period'],
            'from' => $e['from'],
            'to' => $e['to'],
            'company' => $e['company'],
            'designation' => $e['designation'],
            'details' => $e['details'] ? mb_substr(implode("\n", $e['details']), 0, 1500) : null,
        ], array_slice($entries, 0, 15));

        // Total: the months the jobs cover (overlaps once), or what the resume says ("one year experience").
        $years = $this->coveredYears($jobs);
        $said = $this->saidYears(array_merge($sentences, array_filter([$this->firstLabel('experience')])));
        if ($said !== null && ($years === null || $said > $years)) {
            $years = $said;
        }

        // The current job: one still running; else the latest; else what a "presently working ..." line says.
        $now = null;
        foreach ($jobs as $job) {
            if ($job['to'] === 'present') {
                $now = $job;
            }
        }
        $latest = $jobs ? collect($jobs)->sortByDesc(fn ($j) => $j['to'] === 'present' ? '9999' : ($j['to'] ?? $j['from'] ?? ''))->first() : null;
        $company = $now['company'] ?? $latest['company'] ?? null;
        $designation = $now['designation'] ?? $latest['designation'] ?? collect($jobs)->reverse()->pluck('designation')->filter()->first();
        foreach ($sentences as $sentence) {
            if (preg_match('/\b(?:currently|presently|at\s+present|now)\b/iu', $sentence)) {
                $company ??= $this->companyIn($sentence);
                $designation ??= $this->designationIn($sentence);
            }
        }
        $company ??= $this->firstLabel('company');
        $designation ??= $this->firstLabel('designation');
        foreach ($sentences as $sentence) {
            $designation ??= $this->designationIn($sentence);
        }

        return [$jobs, $years, $company ? mb_substr($company, 0, 150) : null, $designation ? mb_substr($designation, 0, 100) : null];
    }

    /** @return array<string, mixed> */
    private static function job(): array
    {
        return ['period' => null, 'from' => null, 'to' => null, 'company' => null, 'designation' => null, 'details' => [], 'lines' => []];
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: bool} from, to, still running */
    private function period(string $from, string $to, bool $onwards): array
    {
        $start = $this->point($from);
        if ($onwards || $to === '' || preg_match('/^(?:till|to\s*date|todate|present|current|now|today|continu|ongoing|running|still|working|onward)/iu', trim($to))) {
            return [$start, null, $start !== null];
        }
        if (preg_match('/^\d{2}$/', trim($to)) && $start !== null) {
            $end = CarbonImmutable::create((int) floor($start->year / 100) * 100 + (int) $to, 1, 1);
        } else {
            $end = $this->point($to);
        }

        return [$start, $end, false];
    }

    /** A point in time from a date, a month and year, or a year. */
    private function point(string $text): ?CarbonImmutable
    {
        $text = trim($text);
        if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4}|\d{2})$/u', $text, $m)) {
            $year = (int) $m[3] < 100 ? 2000 + (int) $m[3] - ((int) $m[3] > (int) $this->today->format('y') + 1 ? 100 : 0) : (int) $m[3];
            [$day, $month] = (int) $m[2] > 12 && (int) $m[1] <= 12 ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];

            return checkdate($month, $day, $year) ? CarbonImmutable::create($year, $month, $day) : null;
        }
        if (preg_match('/^(\d{1,2})[\/\-.]((?:19|20)\d{2})$/u', $text, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return CarbonImmutable::create((int) $m[2], (int) $m[1], 1);
        }
        if (preg_match('/('.self::MONTHS.')[a-z]*\.?[\s\-\/.,\']*(\d{4}|\d{2})$/iu', $text, $m)) {
            $year = strlen($m[2]) === 2 ? 2000 + (int) $m[2] - ((int) $m[2] > (int) $this->today->format('y') + 1 ? 100 : 0) : (int) $m[2];
            $day = preg_match('/^(\d{1,2})/', $text, $d) ? max(1, min(28, (int) $d[1])) : 1;

            return CarbonImmutable::create($year, self::month($m[1]), $day);
        }
        if (preg_match('/^((?:19|20)\d{2})$/', $text, $m)) {
            return CarbonImmutable::create((int) $m[1], 1, 1);
        }

        return null;
    }

    /** @param  list<array<string, ?string>>  $jobs */
    private function coveredYears(array $jobs): ?float
    {
        $spans = [];
        foreach ($jobs as $job) {
            if ($job['from'] === null) {
                continue;
            }
            $from = CarbonImmutable::parse($job['from']);
            $to = $job['to'] === 'present' || $job['to'] === null ? ($job['to'] === 'present' ? $this->today : null) : CarbonImmutable::parse($job['to']);
            if ($to === null || $to->lessThanOrEqualTo($from)) {
                continue;
            }
            $spans[] = [$from, $to->greaterThan($this->today) ? $this->today : $to];
        }
        if (! $spans) {
            return null;
        }
        usort($spans, fn ($a, $b) => $a[0] <=> $b[0]);
        $days = 0;
        [$start, $end] = $spans[0];
        foreach (array_slice($spans, 1) as [$from, $to]) {
            if ($from->lessThanOrEqualTo($end)) {
                $end = $to->greaterThan($end) ? $to : $end;

                continue;
            }
            $days += $start->diffInDays($end);
            [$start, $end] = [$from, $to];
        }
        $days += $start->diffInDays($end);

        return round(min(50, $days / 365.25), 1);
    }

    /** "one year experience", "5+ years of experience", "Total Experience: 3.5 Years". */
    private function saidYears(array $texts): ?float
    {
        $numbers = ['one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10,
            'eleven' => 11, 'twelve' => 12, 'fifteen' => 15, 'twenty' => 20, 'half' => 0.5];
        $best = null;
        foreach ($texts as $text) {
            if (! preg_match_all('/(\d{1,2}(?:\.\d{1,2})?|'.implode('|', array_keys($numbers)).')\s*\+?\s*(?:years?|yrs?)\b(?:\s*(?:and\s*)?(\d{1,2})\s*months?)?/iu', $text, $all, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($all as $m) {
                if (! preg_match('/experience|exp\b|worked|working|for\s+(?:the\s+)?last/iu', $text) && ! preg_match('/^\s*\d/u', $text)) {
                    continue;
                }
                $value = is_numeric($m[1]) ? (float) $m[1] : $numbers[mb_strtolower($m[1])];
                $value += isset($m[2]) && $m[2] !== '' ? (int) $m[2] / 12 : 0;
                if ($value > 0 && $value <= 50) {
                    $best = max($best ?? 0, round($value, 1));
                }
            }
        }

        return $best;
    }

    /** "... working as a Fitter in ..." */
    private function designationIn(string $text): ?string
    {
        if (preg_match('/\bas\s+(?:an?\s+)?([\p{L}][\p{L}.&\/\-]*(?:\s+[\p{L}.&\/\-]+){0,4}?)(?=\s+(?:in|at|with|from|for|since|under|on|of|and|to)\b|[,;(]|\.(?:\s|$)|$)/iu', $text, $m)
            && preg_match(self::JOB_WORDS, $m[1])) {
            // Not the full stop of the sentence ("... as a Technician."), but "Sr." stays.
            $title = (string) preg_replace('/(?<=\p{L}{4})\.$/u', '', trim($m[1]));

            return preg_match('/\p{Lu}/u', $title) ? $title : mb_convert_case($title, MB_CASE_TITLE);
        }

        return null;
    }

    /** "... working in GACL company ...", "... worked at Tata Chemicals Ltd. as ..." */
    private function companyIn(string $text): ?string
    {
        if (preg_match('/\b(?:working|worked|work|employed|job|serving|served)\b.*?\b(?:in|at|with|for)\s+(?:the\s+|m\/s\.?\s*)?(\p{Lu}[\p{L}\p{N}.&\-]*(?:\s+(?:(?:and|of|&)\s+)?(?:\p{Lu}|\()[\p{L}\p{N}.&\-)]*){0,6})/u', $text, $m)) {
            $company = (string) preg_replace('/(?<=\p{Ll})\.$|,$/u', '', trim($m[1]));
            $company = trim((string) preg_replace('/\s+(?:company|plant)$/iu', '', $company));

            return mb_strlen($company) >= 2 ? $company : null;
        }

        return null;
    }

    // ---- Skills and the rest ------------------------------------------------------------------------------------

    private function skills(): ?string
    {
        $items = [];
        $labeled = $this->firstLabel('skills');
        $lines = $this->sectionLines('skills');
        if ($labeled !== null) {
            array_unshift($lines, [$labeled]);
        }
        foreach ($lines as $line) {
            foreach ($line as $cell) {
                // A list ("Welding, Fitting, Rigging") is split at its commas; a run of text with a comma in it stays whole.
                $parts = preg_split('/\s*,\s*/u', $cell) ?: [];
                $pattern = count($parts) > 1 && max(array_map('mb_strlen', $parts)) <= 40 ? '/\s*[;•|,]\s*|\s{2,}/u' : '/\s*[;•|]\s*|\s{2,}/u';
                foreach (preg_split($pattern, $cell) ?: [] as $item) {
                    $item = trim($item, " \t.,-:");
                    if ($item !== '' && mb_strlen($item) <= 600) {
                        $items[mb_strtolower($item)] ??= $item;
                    }
                }
            }
        }

        return $items ? implode("\n", array_slice(array_values($items), 0, 60)) : null;
    }

    /** @return array<string, string> */
    private function otherSections(): array
    {
        $out = [];
        foreach (self::OTHER_SECTIONS as $section => $label) {
            $text = $this->sectionText($section, "\n", 2000);
            if ($text !== null) {
                $out[$label] = $text;
            }
        }

        return $out;
    }
}
