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
            'po_no' => ['nullable', 'string', 'max:50'],
            'pt_no' => ['nullable', 'string', 'max:30', 'regex:~^[0-9A-Z/-]+$~'],
            'bank_narration_code' => ['nullable', 'string', 'max:12', 'regex:~^[A-Z0-9]+$~'],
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
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('gst_no'))) {
            $this->merge(['gst_no' => strtoupper(str_replace(' ', '', $this->input('gst_no')))]);
        }
        if (is_string($this->input('pt_no'))) {
            $this->merge(['pt_no' => strtoupper(str_replace(' ', '', $this->input('pt_no')))]);
        }
        if (is_string($this->input('bank_narration_code'))) {
            $this->merge(['bank_narration_code' => strtoupper(str_replace(' ', '', $this->input('bank_narration_code')))]);
        }
    }

    public function attributes(): array
    {
        return ['establishment_name' => __('client name'), 'gst_no' => __('GST No'), 'po_no' => __('PO No'), 'pt_no' => __('PT No'), 'bank_narration_code' => __('Bank narration code')];
    }

    public function messages(): array
    {
        return [
            'gst_no.regex' => __('The GST No must be 15 letters and digits, e.g. 24AAACD0097R1ZD.'),
            'pt_no.regex' => __('The PT No can only have letters, digits, "/" and "-" (no other symbols).'),
            'pt_no.max' => __('The PT No is too long: it can be at most 30 characters.'),
            'bank_narration_code.regex' => __('The bank narration code can only have letters and digits, e.g. HINDALCO (no spaces or symbols).'),
            'bank_narration_code.max' => __('The bank narration code can be at most 12 letters, so the narration (e.g. HINDALCOSALSEP26) fits in the bank\'s 20.'),
        ];
    }
}
