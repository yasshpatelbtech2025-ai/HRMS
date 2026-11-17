<?php

namespace App\Http\Requests;

use App\Actions\SaveEmployee;
use App\Models\JoiningLink;
use Illuminate\Support\Arr;

/**
 * The public joining form: the Add employee form without what HR fills in
 * (company, joining date, salary and the attendance card), with the same
 * checks.
 */
class JoiningFormRequest extends EmployeeRequest
{
    /** Add employee fields HR fills in, not the new employee. */
    public const HR_FIELDS = [
        'company_id', 'date_of_joining', 'pay_frequency', 'hourly_rate', 'daily_rate', 'daily_hour',
        'tax_regime', 'weekly_leave_day', 'salary', 'nfc_card_no', 'joining_form',
    ];

    /** Permanent address fields the new employee must fill in (Add employee leaves them optional). */
    public const REQUIRED_ADDRESS_FIELDS = ['address_line_1', 'city', 'district', 'state'];

    /** Only through the current joining link. */
    public function authorize(): bool
    {
        return JoiningLink::isValid((string) $this->route('token'));
    }

    public function rules(): array
    {
        $rules = collect(parent::rules())
            ->reject(fn ($rule, string $field) => in_array(strtok($field, '.'), self::HR_FIELDS, true))
            ->all();

        // The permanent address, or the present one when they ticked that it is the same.
        $type = $this->boolean('permanent_address_is_present') ? 'present' : 'permanent';
        foreach (self::REQUIRED_ADDRESS_FIELDS as $field) {
            $rules["addresses.{$type}.{$field}"] = ['required', 'string', 'max:255'];
        }

        // The joining date isn't known here.
        $rules['date_of_exit_prev_org'] = ['nullable', 'date', 'before_or_equal:today'];

        return $rules;
    }

    public function attributes(): array
    {
        $labels = ['address_line_1' => 'address line 1', 'city' => 'city', 'district' => 'district', 'state' => 'state'];

        return parent::attributes() + collect(['present', 'permanent'])->flatMap(fn ($type) => collect($labels)
            ->mapWithKeys(fn ($label, $field) => ["addresses.{$type}.{$field}" => "{$type} address {$label}"]))->all();
    }

    /** Documents saved earlier on this browser's draft (Save) are not asked for again. */
    protected function alreadyStored(): array
    {
        return \App\Models\JoiningDraft::fromRequest($this)?->storedFiles() ?? [];
    }

    public function after(): array
    {
        return [];
    }

    /**
     * The validated fields to keep, without the uploads (stored separately).
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return Arr::except($this->validated(), [...array_keys(SaveEmployee::FILES), 'photo_data']);
    }
}
