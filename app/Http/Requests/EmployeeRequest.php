<?php

namespace App\Http\Requests;

use App\Rules\AccessibleCompany;
use App\Enums\Gender;
use App\Models\JoiningForm;
use App\Models\PayrollSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The Add / Edit employee form. Field names follow the old HRMS form;
 * repeating groups (addresses, qualifications, experience, family, salary)
 * are nested arrays.
 */
class EmployeeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $digits = fn ($value) => is_string($value) ? preg_replace('/\s+/', '', $value) : $value;
        $upper = fn ($value) => is_string($value) ? strtoupper(trim($value)) : $value;

        // Adding a new joiner, the form only has what HR fills in: the rest is what they sent.
        if ($joining = $this->joiningForm()) {
            $this->merge(array_replace_recursive($joining->data, $this->input()));
        }

        $this->merge([
            'aadhar_card_no' => $digits($this->input('aadhar_card_no')),
            'uan_code' => $digits($this->input('uan_code')),
            'ip_number' => $digits($this->input('ip_number')),
            'account_number' => $digits($this->input('account_number')),
            'pan_card_no' => $upper($this->input('pan_card_no')),
            'ifsc_code' => $upper($this->input('ifsc_code')),
            'permanent_address_is_present' => $this->boolean('permanent_address_is_present'),
            'is_disabled' => $this->boolean('is_disabled'),
            'family' => collect($this->input('family', []))
                ->map(fn ($member) => is_array($member) ? ['aadhar_card_no' => $digits($member['aadhar_card_no'] ?? null)] + $member : $member)
                ->all(),
        ]);
    }

    public function rules(): array
    {
        $employee = $this->route('employee');
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999'];
        $text = ['nullable', 'string', 'max:255'];
        $document = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];
        $statutory = $employee ? 'nullable' : 'required';
        // A new employee's documents are mandatory, unless already sent on their joining form.
        $newFile = fn (string $field) => $employee || isset($this->alreadyStored()[$field]) ? 'nullable' : 'required';

        $rules = [
            // Basic info
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => $text,
            'last_name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::enum(Gender::class)],
            // Required when adding; an imported employee may have none yet (see EmployeeImport).
            // Unique among current employees: someone transferred or rejoining has an earlier, separated record with it.
            'email' => [$employee ? 'nullable' : 'required', 'email', 'max:255', Rule::unique('employees', 'email')->ignore($employee)
                ->whereNull('deleted_at')->where(fn ($q) => $q->whereNull('separation_date')->orWhereDate('separation_date', '>', today()))],
            'phone' => ['required', 'string', 'max:20'],
            'alternate_phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'marital_status' => ['nullable', Rule::in(array_keys(config('employee.marital_statuses')))],
            'country' => ['required', Rule::in(config('employee.countries'))],
            // An employee changes company only by Transfer, which keeps each company's history.
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at'), ...($employee ? [Rule::in([$employee->company_id])] : [])],
            'date_of_joining' => ['required', 'date'],
            'skill_category' => ['nullable', Rule::in(array_keys(\App\Models\Employee::SKILL_CATEGORIES))],

            // Addresses
            'permanent_address_is_present' => ['boolean'],
            'addresses' => ['nullable', 'array:'.implode(',', array_keys(config('employee.address_types')))],

            // Documents
            'passport_no' => ['nullable', 'string', 'max:20'],
            'driving_license_no' => ['nullable', 'string', 'max:30'],
            'photo' => [$newFile('photo') === 'required' ? 'required_without:photo_data' : 'nullable', 'image', 'max:2048'],
            'photo_data' => ['nullable', 'string', 'max:2000000', 'regex:/^data:image\/(jpeg|png|webp);base64,[A-Za-z0-9+\/=]+$/',
                // The bytes themselves must be a picture, not just labelled as one.
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (\App\Actions\SaveEmployee::photoExtension((string) $value) === null) {
                        $fail(__('The captured photo could not be read. Please capture or choose it again.'));
                    }
                }],
            'aadhar_attachment' => [$newFile('aadhar_attachment'), ...array_slice($document, 1)],
            'pan_attachment' => [$newFile('pan_attachment'), ...array_slice($document, 1)],

            // Statutory: every field is mandatory when adding an employee.
            'aadhar_card_no' => [$statutory, 'digits:12'],
            'pan_card_no' => [$statutory, 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'uan_code' => [$statutory, 'digits:12'],
            // Not asked for when adding an employee (Employee Docs); one already on file can still be replaced.
            'uan_document' => $document,
            'ip_number' => [$statutory, 'digits:10'],
            'nominee_name' => [$statutory, ...array_slice($text, 1)],
            'nominee_relationship' => [$statutory, 'string', 'max:50'],
            'nominee_document' => [$newFile('nominee_document'), ...array_slice($document, 1)],

            // Bank
            'bank_name' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'regex:/^[0-9]{6,20}$/'],
            'ifsc_code' => ['required', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'branch_address' => $text,
            'micr_code' => ['nullable', 'digits:9'],
            'bank_passbook' => [$newFile('bank_passbook'), ...array_slice($document, 1)],

            // Medical
            'blood_group' => ['nullable', Rule::in(config('employee.blood_groups'))],
            'health_condition' => $text,
            'is_disabled' => ['nullable', 'boolean'],
            'disability_description' => ['nullable', 'required_if:is_disabled,1', 'string', 'max:255'],

            // Qualification and experience
            'qualifications' => ['nullable', 'array:'.implode(',', array_keys(config('employee.qualification_levels')))],
            'qualifications.*.school' => $text,
            'qualifications.*.tenure' => ['nullable', 'string', 'max:50'],
            'qualifications.*.passing_year' => ['nullable', 'string', 'max:10'],
            'qualifications.*.percentage' => ['nullable', 'string', 'max:20'],
            'job_status' => ['nullable', Rule::in(array_keys(config('employee.job_statuses')))],
            'experiences' => ['nullable', 'array', 'max:20'],
            'experiences.*.company_name' => $text,
            'experiences.*.designation' => $text,
            'experiences.*.salary' => ['nullable', 'string', 'max:50'],
            'experiences.*.total_years_worked' => ['nullable', 'string', 'max:20'],
            'experiences.*.reason_of_leaving' => $text,
            'date_of_exit_prev_org' => ['nullable', 'date', 'before_or_equal:date_of_joining'],

            // Salary info: nothing is mandatory (blank pay frequency / tax regime fall back to their defaults).
            'pay_frequency' => ['nullable', Rule::in(array_keys(config('employee.pay_frequencies')))],
            'hourly_rate' => $money,
            'daily_rate' => $money,
            'daily_hour' => ['nullable', 'numeric', 'min:0', 'max:24'],
            'tax_regime' => ['nullable', Rule::in(array_keys(config('employee.tax_regimes')))],
            'weekly_leave_day' => ['nullable', Rule::in(array_keys(config('employee.weekdays')))],
            'salary' => ['nullable', 'array:'.implode(',', array_keys($this->salaryElements()))],

            // Family
            'family' => ['nullable', 'array:'.implode(',', array_keys(config('employee.family_relations')))],
            'family.*.full_name' => $text,
            'family.*.date_of_birth' => ['nullable', 'date', 'before:today'],
            'family.*.aadhar_card_no' => ['nullable', 'digits:12'],

            'nfc_card_no' => ['nullable', 'string', 'max:50'],

            // Adding a new joiner: their joining form (Employee › New joiners).
            'joining_form' => ['nullable', 'uuid', Rule::exists('joining_forms', 'uuid')->whereNull('employee_id')],
        ];

        $rules += \App\Support\PfDeclaration::rules();

        foreach (array_keys(config('employee.address_types')) as $type) {
            foreach (['address_line_1', 'address_line_2', 'city', 'village', 'taluka', 'district', 'state', 'country'] as $field) {
                $rules["addresses.{$type}.{$field}"] = $text;
            }
        }

        foreach (array_keys($this->salaryElements()) as $element) {
            $rules["salary.{$element}.daily"] = $money;
            $rules["salary.{$element}.monthly"] ??= $money;
            $rules["salary.{$element}.yearly"] = $money;
        }

        return $rules;
    }

    /**
     * A "New Structure" company (Configs › Payroll) only pays basic,
     * allowance and bonus.
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $structure = PayrollSetting::where('company_id', $this->integer('company_id'))->value('salary_structure');

            if ($structure !== 'new') {
                return;
            }

            foreach (array_diff(array_keys(config('employee.gross_elements')), ['basic', 'allowance', 'bonus']) as $element) {
                if ((float) $this->input("salary.{$element}.monthly") > 0 || (float) $this->input("salary.{$element}.yearly") > 0) {
                    $validator->errors()->add("salary.{$element}.monthly", __('This company uses the New Structure, which only has Basic, Allowance and Bonus.'));
                }
            }
        }];
    }

    /** The names the error messages use, as the fields are labelled on the form. */
    public function attributes(): array
    {
        $names = [
            'first_name' => 'first name', 'middle_name' => 'middle name', 'last_name' => 'last name', 'gender' => 'gender',
            'email' => 'email address', 'phone' => 'mobile number', 'alternate_phone' => 'alternate mobile number',
            'date_of_birth' => 'date of birth', 'marital_status' => 'marital status', 'country' => 'country',
            'company_id' => 'company', 'date_of_joining' => 'joining date',
            'department_id' => 'department', 'sub_department_id' => 'sub department', 'position_id' => 'position',
            'reporting_officer_id' => 'reporting officer', 'shift_id' => 'shift',
            'passport_no' => 'Passport No', 'driving_license_no' => 'Driving License No',
            'photo' => 'profile photo', 'photo_data' => 'profile photo',
            'aadhar_attachment' => 'Aadhar attachment (scan of the Aadhar card)', 'pan_attachment' => 'PAN attachment (scan of the PAN card)',
            'aadhar_card_no' => 'Aadhar No', 'pan_card_no' => 'PAN No', 'uan_code' => 'UAN No', 'ip_number' => 'ESIC No',
            'uan_document' => 'UAN document (attachment)', 'nominee_name' => 'nominee name', 'nominee_relationship' => 'nominee relationship',
            'nominee_document' => 'nominee document (attachment)',
            'bank_name' => 'bank name', 'account_number' => 'bank account number', 'ifsc_code' => 'IFSC code', 'branch_address' => 'branch address',
            'micr_code' => 'MICR code', 'bank_passbook' => 'bank passbook / cancelled cheque (attachment)',
            'blood_group' => 'blood group', 'health_condition' => 'health condition', 'is_disabled' => '"Disabled?"',
            'disability_description' => 'disability description', 'job_status' => 'fresher / experienced',
            'date_of_exit_prev_org' => 'date you left your previous job',
            'pay_frequency' => 'pay frequency', 'hourly_rate' => 'hourly rate', 'daily_rate' => 'daily rate', 'daily_hour' => 'working hours per day',
            'tax_regime' => 'tax regime', 'weekly_leave_day' => 'weekly off day', 'nfc_card_no' => 'NFC card no',
            'experiences.*.company_name' => 'company name of a previous job', 'experiences.*.designation' => 'designation in a previous job',
            'experiences.*.salary' => 'salary in a previous job', 'experiences.*.total_years_worked' => 'years worked in a previous job',
            'experiences.*.reason_of_leaving' => 'reason for leaving a previous job',
        ];

        $address = ['address_line_1' => 'address line 1', 'address_line_2' => 'address line 2', 'city' => 'city', 'village' => 'village',
            'taluka' => 'taluka', 'district' => 'district', 'state' => 'state', 'country' => 'country'];
        foreach (config('employee.address_types') as $type => $label) {
            foreach ($address as $field => $name) {
                $names["addresses.{$type}.{$field}"] = $name.' in "'.str_replace(' Info', '', $label).'"';
            }
        }
        foreach (config('employee.family_relations') as $relation => $label) {
            foreach (['full_name' => 'full name', 'date_of_birth' => 'date of birth', 'aadhar_card_no' => 'Aadhar card no'] as $field => $name) {
                $names["family.{$relation}.{$field}"] = "{$label}'s {$name}";
            }
        }
        foreach (config('employee.qualification_levels') as $level => $label) {
            foreach (['school' => 'school / university', 'tenure' => 'tenure', 'passing_year' => 'passing year', 'percentage' => 'percentage'] as $field => $name) {
                $names["qualifications.{$level}.{$field}"] = "{$name} for {$label}";
            }
        }
        foreach (config('employee.gross_elements') as $element => $label) {
            foreach (['daily', 'monthly', 'yearly'] as $period) {
                $names["salary.{$element}.{$period}"] = ucfirst(strtolower($label))." ({$period} amount)";
            }
        }

        return $names + \App\Support\PfDeclaration::attributes();
    }

    public function messages(): array
    {
        $file = 'must be a PDF, JPG or PNG file of 5 MB or less. Photos of the document from a phone camera work.';

        return [
            'company_id.in' => 'To move an employee to another company, use Transfer on their page: it keeps the history of both companies.',
            'email.unique' => 'This email address is already used for another employee. Each employee needs their own email address.',
            'phone.max' => 'The mobile number is too long. Type the 10-digit mobile number only.',
            'date_of_birth.before' => 'The date of birth must be before today. Please check the year.',
            'pan_card_no.regex' => 'The PAN No is not right. It has 10 characters: 5 letters, 4 digits, then 1 letter, e.g. ABCDE1234F.',
            'ifsc_code.regex' => 'The IFSC code is not right. It has 11 characters: 4 letters, a zero, then 6 letters or digits, e.g. SBIN0001234. It is printed on the cheque book or passbook.',
            'account_number.regex' => 'The bank account number must be 6 to 20 digits, numbers only (no spaces, letters or symbols).',
            'micr_code.digits' => 'The MICR code must be exactly 9 digits. It is printed at the bottom of a cheque.',
            'aadhar_card_no.digits' => 'The Aadhar No must be exactly 12 digits. Please check the number on the Aadhar card: a digit is missing or extra.',
            'family.*.aadhar_card_no.digits' => 'The :attribute must be exactly 12 digits. Please check the number on their Aadhar card.',
            'uan_code.digits' => 'The UAN No must be exactly 12 digits. It is on the PF slip or the UAN card; a digit is missing or extra.',
            'ip_number.digits' => 'The ESIC No (IP number) must be exactly 10 digits. It is on the ESIC card (e-Pehchan); a digit is missing or extra.',
            'photo.required_without' => 'Please add a profile photo: take one with the camera or choose a picture file.',
            'photo.image' => 'The profile photo must be a picture (JPG, PNG or WebP), not a PDF or other file.',
            'photo.max' => 'The profile photo is too big. It must be 2 MB or less.',
            'photo_data.regex' => 'The captured photo could not be read. Please capture or choose it again.',
            'aadhar_attachment.mimes' => 'The Aadhar attachment '.$file, 'aadhar_attachment.max' => 'The Aadhar attachment '.$file,
            'pan_attachment.mimes' => 'The PAN attachment '.$file, 'pan_attachment.max' => 'The PAN attachment '.$file,
            'uan_document.mimes' => 'The UAN document '.$file, 'uan_document.max' => 'The UAN document '.$file,
            'nominee_document.mimes' => 'The nominee document '.$file, 'nominee_document.max' => 'The nominee document '.$file,
            'bank_passbook.mimes' => 'The bank passbook '.$file, 'bank_passbook.max' => 'The bank passbook '.$file,
            'disability_description.required_if' => 'You chose that the employee is disabled: please describe the disability.',
            'date_of_exit_prev_org.before_or_equal' => 'The date you left your previous job cannot be after the joining date here.',
            'experiences.max' => 'You can add at most 20 previous jobs.',
            'pf_declaration.*.in' => 'Please choose Yes or No for :attribute.',
        ];
    }

    /**
     * The uploaded files, for SaveEmployee.
     *
     * @return array<string, \Illuminate\Http\UploadedFile|string>
     */
    public function uploads(): array
    {
        $files = collect(\App\Actions\SaveEmployee::FILES)->keys()
            ->filter(fn ($field) => $this->hasFile($field))
            ->mapWithKeys(fn ($field) => [$field => $this->file($field)])
            ->all();

        // A photo taken with the camera (or resized in the browser) wins over a raw upload.
        if ($this->filled('photo_data')) {
            $files['photo'] = $this->input('photo_data');
        }

        return $files;
    }

    /**
     * Documents already stored for this form (field => path): the joining form's, when adding a joiner.
     *
     * @return array<string, string>
     */
    protected function alreadyStored(): array
    {
        return $this->joiningForm()?->storedFiles() ?? [];
    }

    /**
     * The pending joining form this employee is being added from, if any.
     */
    public function joiningForm(): ?JoiningForm
    {
        $uuid = $this->input('joining_form');

        return once(fn () => is_string($uuid) && \Illuminate\Support\Str::isUuid($uuid) && ! $this->route('employee')
            ? JoiningForm::visibleTo($this->user())->pending()->where('uuid', $uuid)->first()
            : null);
    }

    /**
     * @return array<string, string> salary element key => label
     */
    private function salaryElements(): array
    {
        return config('employee.gross_elements') + config('employee.deduction_elements');
    }
}
