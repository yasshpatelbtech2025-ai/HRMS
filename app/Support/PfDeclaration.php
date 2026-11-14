<?php

namespace App\Support;

use App\Models\Company;
use App\Models\ComplianceFormValue;
use App\Models\Employee;
use App\Models\EmployeeAddress;
use App\Models\EmployeeFamilyMember;
use App\Models\Firm;
use App\Models\JoiningForm;
use Illuminate\Support\Arr;

/**
 * EPF Form 11 (declaration by a person taking up employment). The name, birth date,
 * UAN, KYC and so on come from the employee record; the answers only the employee
 * knows (earlier PF / pension membership, withdrawals) are typed in on the joining or
 * employee form and saved on the employee (pf_declaration). The Compliance Form 11
 * uses them too, unless HR typed something else there.
 */
class PfDeclaration
{
    /** Field => [label, type: yesno | text | date | number]. Keys match the Compliance Form 11 fields. */
    public const FIELDS = [
        'earlier_epf' => ['7. Were you a member of the Employees\' Provident Fund (EPF) before?', 'yesno'],
        'earlier_eps' => ['8. Were you a member of the Employees\' Pension Scheme (EPS) before?', 'yesno'],
        'previous_pf_no' => ['9b. Previous PF account number', 'text'],
        'scheme_certificate_no' => ['9d. Scheme certificate no (if issued)', 'text'],
        'ppo_no' => ['9e. Pension Payment Order (PPO) no (if issued)', 'text'],
        'passport_validity' => ['10d. Passport valid from – to (international workers only)', 'text'],
        'first_enrolled_on' => ['12. Date you first joined EPF', 'date'],
        'first_epf_wages' => ['12. EPF wages in your first job', 'number'],
        'member_before_2014' => ['12. Were you an EPF member before 01/09/2014?', 'yesno'],
        'epf_withdrawn' => ['12. If yes, did you withdraw the PF amount?', 'yesno'],
        'eps_withdrawn' => ['12. If yes, did you withdraw the pension (EPS) amount?', 'yesno'],
        'eps_withdrawn_after_2014' => ['12. Pension earned after Sep 2014: withdrawn before joining here?', 'yesno'],
        'place' => ['Place (where you sign)', 'text'],
    ];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = ['pf_declaration' => ['nullable', 'array:'.implode(',', array_keys(self::FIELDS))]];
        foreach (self::FIELDS as $key => [, $type]) {
            $rules["pf_declaration.{$key}"] = match ($type) {
                'yesno' => ['nullable', 'in:Yes,No'],
                'date' => ['nullable', 'date', 'before_or_equal:today'],
                'number' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                default => ['nullable', 'string', 'max:100'],
            };
        }

        return $rules;
    }

    /** @return array<string, string> plain names for the error messages */
    public static function attributes(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($f, $key) => ["pf_declaration.{$key}" => 'Form 11 "'.preg_replace('/^[0-9a-z]+\. /', '', $f[0]).'"'])->all();
    }

    /** What is saved: blank answers dropped, null when nothing was typed. */
    public static function clean(?array $answers): ?array
    {
        $answers = array_filter(Arr::only((array) $answers, array_keys(self::FIELDS)), fn ($v) => filled($v));

        return $answers ?: null;
    }

    /** The Form 11 fill-in values: what HR typed on the Compliance form, the employee's answers where HR left it blank. */
    public static function values(Employee $e, ?ComplianceFormValue $typed = null): ComplianceFormValue
    {
        $typed ??= new ComplianceFormValue;
        $values = $typed->replicate();
        $values->data = array_merge((array) $e->pf_declaration, array_filter((array) $typed->data, fn ($v) => filled($v)));

        return $values;
    }

    /** What the Form 11 sheet needs to print for one employee. */
    public static function sheet(Employee $e, ?Company $company): array
    {
        $firm = Firm::query()->first();
        $company ??= new Company;
        $typed = $company->exists ? ComplianceFormValue::where(['company_id' => $company->id, 'form' => 'pf-form-11', 'period' => 'employee:'.$e->id])->first() : null;

        return [
            'employee' => $e, 'company' => $company, 'form' => 'pf-form-11', 'printing' => true,
            'values' => self::values($e, $typed),
            'firmName' => $firm?->establishment_name ?: ($company->parent?->establishment_name ?? $company->establishment_name ?? ''),
        ];
    }

    /** An unsaved employee made from what a joiner sent, to print their Form 11. */
    public static function fromJoining(JoiningForm $form): Employee
    {
        $data = $form->data;
        $e = new Employee(Arr::only($data, ['first_name', 'middle_name', 'last_name', 'gender', 'date_of_birth', 'marital_status', 'email', 'phone',
            'uan_code', 'name_as_per_uan', 'date_of_exit_prev_org', 'country', 'passport_no', 'account_number', 'ifsc_code', 'aadhar_card_no', 'pan_card_no']));
        $e->pf_declaration = self::clean($data['pf_declaration'] ?? null);

        $addresses = collect($data['addresses'] ?? [])->map(fn ($fields, $type) => new EmployeeAddress(
            ['type' => $type] + Arr::only((array) $fields, ['address_line_1', 'address_line_2', 'city', 'village', 'taluka', 'district', 'state', 'country'])));
        $e->setRelation('addresses', $addresses->values());
        $e->setRelation('familyMembers', collect($data['family'] ?? [])->map(fn ($fields, $relation) => new EmployeeFamilyMember(
            ['relation' => $relation] + Arr::only((array) $fields, ['full_name', 'date_of_birth'])))->values());

        return $e;
    }
}
