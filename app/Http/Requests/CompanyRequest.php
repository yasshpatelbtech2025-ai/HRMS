<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompanyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'establishment_name' => ['required', 'string', 'max:255'],
            'gst_no' => ['nullable', 'regex:/^[0-9A-Z]{15}$/'],
            'gst_state_code' => ['nullable', 'regex:/^\d{2}$/'],
            'po_no' => ['nullable', 'string', 'max:50'],
            'pt_no' => ['nullable', 'string', 'max:30', 'regex:~^[0-9A-Z/-]+$~'],
            'bank_narration_code' => ['nullable', 'string', 'max:12', 'regex:~^[A-Z0-9]+$~'],
            'org_code' => ['nullable', 'string', 'max:20'],
            'contract' => ['nullable', 'string', 'max:100'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'village' => ['nullable', 'string', 'max:255'],
            'taluka' => ['nullable', 'string', 'max:255'],
            'district' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'pincode' => ['nullable', 'digits:6'],
            // Default forms (Compliance › Print forms): sent only with the checklist, so other saves keep them.
            'default_forms' => ['sometimes', 'nullable', 'array'],
            'default_forms.*' => [\Illuminate\Validation\Rule::in(\App\Services\Compliance\ComplianceForms::printable()->flatMap(fn ($act) => array_keys($act['forms']))->all())],
        ];
    }

    protected function prepareForValidation(): void
    {
        // The checklist was on the form: nothing ticked clears the defaults.
        if ($this->boolean('default_forms_shown')) {
            $this->merge(['default_forms' => array_values(array_unique((array) $this->input('default_forms', []))) ?: null]);
        }
        if (is_string($this->input('gst_no'))) {
            $this->merge(['gst_no' => strtoupper(str_replace(' ', '', $this->input('gst_no')))]);
        }
        // Left blank: the GST No's first two digits are the state code.
        $code = trim((string) $this->input('gst_state_code'));
        if ($code === '' && preg_match('/^(\d{2})/', (string) $this->input('gst_no'), $m)) {
            $code = $m[1];
        }
        $this->merge(['gst_state_code' => $code === '' ? null : str_pad($code, 2, '0', STR_PAD_LEFT)]);
        if (is_string($this->input('pt_no'))) {
            $this->merge(['pt_no' => strtoupper(str_replace(' ', '', $this->input('pt_no')))]);
        }
        if (is_string($this->input('bank_narration_code'))) {
            $this->merge(['bank_narration_code' => strtoupper(str_replace(' ', '', $this->input('bank_narration_code')))]);
        }
    }

    public function attributes(): array
    {
        return ['establishment_name' => __('client name'), 'gst_no' => __('GST No'), 'gst_state_code' => __('GST State Code'), 'po_no' => __('PO No'), 'pt_no' => __('PT No'), 'bank_narration_code' => __('Bank narration code')];
    }

    public function messages(): array
    {
        return [
            'gst_no.regex' => __('The GST No must be 15 letters and digits, e.g. 24AAACD0097R1ZD.'),
            'gst_state_code.regex' => __('The GST State Code is 2 digits, e.g. 24 for Gujarat.'),
            'pt_no.regex' => __('The PT No can only have letters, digits, "/" and "-" (no other symbols).'),
            'pt_no.max' => __('The PT No is too long: it can be at most 30 characters.'),
            'bank_narration_code.regex' => __('The bank narration code can only have letters and digits, e.g. HINDALCO (no spaces or symbols).'),
            'bank_narration_code.max' => __('The bank narration code can be at most 12 letters, so the narration (e.g. HINDALCOSALSEP26) fits in the bank\'s 20.'),
        ];
    }
}
