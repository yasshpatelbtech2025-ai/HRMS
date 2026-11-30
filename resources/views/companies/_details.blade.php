{{--
    A company's details, read-only, shown inside a modal (Company List › View).
    Expects: $company (with employees_count).
--}}
@php
    $rows = [
        __('Client Name') => $company->establishment_name,
        __('GST No') => $company->gst_no,
        __('GST State Code') => $company->gst_state_code,
        __('PO No') => $company->po_no,
        __('PT No') => $company->pt_no,
        __('Bank narration code') => $company->bank_narration_code,
        __('Client org code') => $company->org_code,
        __('Contract') => $company->contract,
        __('Organization size') => trans_choice('{0} No employees|{1} 1 employee|[2,*] :count employees', $company->employees_count),
        __('Address') => collect([$company->address_line_1, $company->address_line_2, $company->village, $company->city, $company->taluka, $company->district, $company->state, $company->country])->filter()->implode(', '),
        __('Pincode') => $company->pincode,
    ];
@endphp

<div class="border-b border-gray-200 px-6 py-4">
    <h2 class="text-lg font-semibold text-gray-900">{{ $company->establishment_name }}</h2>
</div>

<dl class="divide-y divide-gray-100 px-6 py-2 text-sm">
    @foreach ($rows as $label => $text)
        <div class="py-2.5 sm:grid sm:grid-cols-3 sm:gap-4">
            <dt class="font-medium text-gray-500">{{ $label }}</dt>
            <dd class="mt-0.5 text-gray-900 sm:col-span-2 sm:mt-0">{{ filled($text) ? $text : '—' }}</dd>
        </div>
    @endforeach
</dl>

<div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
    <x-secondary-button type="button" x-on:click="$dispatch('close')">{{ __('Close') }}</x-secondary-button>
    @can('admin')
        <x-primary-button type="button" x-on:click="$dispatch('close'); $nextTick(() => $dispatch('open-modal', 'edit-company-{{ $company->uuid }}'))">{{ __('Edit') }}</x-primary-button>
    @endcan
</div>
