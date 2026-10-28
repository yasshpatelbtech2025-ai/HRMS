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

        // The joining date isn't known here.
        $rules['date_of_exit_prev_org'] = ['nullable', 'date', 'before_or_equal:today'];

        return $rules;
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
