<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    <div>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Salary adjustment list') }}</h2>
            <div class="flex flex-wrap gap-2">
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'upload-adjustments')"
                        class="inline-flex items-center gap-2 rounded-md border border-brand-300 bg-white px-3 py-2 text-sm font-medium text-brand-700 shadow-sm hover:bg-brand-50">{{ __('Bulk upload') }}</button>
                <x-add-button modal="create-adjustment">{{ __('Add adjustment') }}</x-add-button>
            </div>
        </div>
        <x-stat-strip :items="[
            ['label' => __('Adjustments'), 'value' => $stats['count']],
            ['label' => __('Added to pay'), 'value' => '₹'.number_format($stats['earnings']), 'tone' => 'success'],
            ['label' => __('Deducted from pay'), 'value' => '₹'.number_format($stats['deductions']), 'tone' => $stats['deductions'] ? 'danger' : null],
            ['label' => __('Net effect'), 'value' => '₹'.number_format($stats['earnings'] - $stats['deductions'])],
        ]" />

        <x-import-errors />

        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">

        <x-list-toolbar :action="route('payroll.adjustments')" :per-page="$perPage" :exports="[
            __('CSV') => route('payroll.adjustments.export', ['format' => 'csv'] + request()->only('search')),
            __('Excel') => route('payroll.adjustments.export', ['format' => 'xlsx'] + request()->only('search')),
        ]" />

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                    <tr>
                        <th class="px-4 py-3">{{ __('Sl') }}</th>
                        <x-sort-header column="employee" class="px-4 py-3">{{ __('Employee name') }}</x-sort-header>
                        <x-sort-header column="title" class="px-4 py-3">{{ __('Title') }}</x-sort-header>
                        <x-sort-header column="amount" class="px-4 py-3">{{ __('Amount') }}</x-sort-header>
                        <x-sort-header column="month" class="px-4 py-3">{{ __('Salary month') }}</x-sort-header>
                        <th class="px-4 py-3">{{ __('Adjustment type') }}</th>
                        <th class="px-4 py-3">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($adjustments as $adjustment)
                        @php $modal = 'edit-adjustment-'.$adjustment->uuid; @endphp
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-gray-500">{{ $adjustments->firstItem() + $loop->index }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $adjustment->employee->full_name }} <span class="font-normal text-gray-500">({{ $adjustment->employee->employee_code }})</span></td>
                            <td class="px-4 py-3">{{ $adjustment->title }}</td>
                            <td class="px-4 py-3">{{ number_format((float) $adjustment->amount, 2) }}</td>
                            <td class="px-4 py-3">{{ $adjustment->salary_month->format('Y-m') }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $adjustment->type === 'earning' ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger' }}">{{ \App\Models\SalaryAdjustment::TYPES[$adjustment->type] }}</span></td>
                            <td class="px-4 py-3">
                                <x-row-actions :edit-modal="$modal" :delete-url="route('payroll.adjustments.destroy', $adjustment)" :delete-confirm="__('Delete this adjustment?')" staff-can-delete />
                                <x-modal :name="$modal" :show="old('_modal') === $modal" max-width="2xl">
                                    @include('payroll._adjustment-form')
                                </x-modal>
                            </td>
                        </tr>
                    @empty
                        <x-empty-state colspan="7" icon="inbox">{{ __('No salary adjustments.') }}</x-empty-state>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-list-footer :paginator="$adjustments" />
    </div>
    </div>

    <x-modal name="create-adjustment" :show="old('_modal') === 'create-adjustment'" max-width="2xl">
        @include('payroll._adjustment-form', ['adjustment' => new \App\Models\SalaryAdjustment(['type' => 'deduction']), 'modal' => 'create-adjustment'])
    </x-modal>

    @php $input = 'block w-full rounded-md border-gray-300 shadow-sm focus:border-brand-500 focus:ring-brand-500'; $bulk = old('_modal') === 'upload-adjustments'; @endphp
    <x-bulk-upload name="upload-adjustments" :title="__('Bulk upload salary adjustments (Excel)')" :action="route('payroll.adjustments.upload')"
                   :template="route('payroll.adjustments.template')" template-by-company :companies="$companies" :reopen="['salary_month', 'title', 'type']"
                   :hint="__('One row per employee, found by Employee Code, with the Amount (e.g. each person\'s canteen deduction). A blank or 0 amount is skipped. Uploading again for the same company, month, title and type replaces the earlier amounts, including ones added one by one with that title. The template has the company\'s employees.')">
        <x-form-row :label="__('Salary month')" for="upload-adjustments-month" required :messages="$bulk ? $errors->get('salary_month') : []">
            <input type="hidden" name="_modal" value="upload-adjustments">
            <input type="month" id="upload-adjustments-month" name="salary_month" value="{{ ($bulk ? old('salary_month') : null) ?? now()->subMonthNoOverflow()->format('Y-m') }}" required class="{{ $input }}">
        </x-form-row>
        <x-form-row :label="__('Title')" for="upload-adjustments-title" required :messages="$bulk ? $errors->get('title') : []">
            <input id="upload-adjustments-title" name="title" list="adjustment-titles" value="{{ ($bulk ? old('title') : null) ?? 'Canteen Deduction' }}" required autocomplete="off" class="{{ $input }}">
        </x-form-row>
        <x-form-row :label="__('Adjustment type')" for="upload-adjustments-type" required :messages="$bulk ? $errors->get('type') : []">
            <select id="upload-adjustments-type" name="type" required class="{{ $input }}">
                @foreach (\App\Models\SalaryAdjustment::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected((($bulk ? old('type') : null) ?? 'deduction') === $value)>{{ __($label) }}</option>
                @endforeach
            </select>
        </x-form-row>
    </x-bulk-upload>

    <datalist id="adjustment-titles">@foreach ($titles as $title)<option value="{{ $title }}"></option>@endforeach</datalist>
</x-app-layout>
