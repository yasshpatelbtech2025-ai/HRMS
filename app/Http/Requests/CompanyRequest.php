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
    }

    public function attributes(): array
    {
        return ['establishment_name' => __('client name'), 'gst_no' => __('GST No')];
    }

    public function messages(): array
    {
        return ['gst_no.regex' => __('The GST No must be 15 letters and digits, e.g. 24AAACD0097R1ZD.')];
    }
}
