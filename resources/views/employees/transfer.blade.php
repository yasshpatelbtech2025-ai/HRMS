<x-app-layout>
    <x-slot name="header">{{ __('Employee') }}</x-slot>

    <x-section-tabs section="employees" />

    @php
        $select = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $label = 'block text-sm font-medium text-gray-700';
    @endphp

    <div class="mx-auto max-w-3xl">
        <a href="{{ route('employees.show', $employee) }}" class="text-sm text-gray-600 hover:text-gray-900">← {{ __('Back to :name', ['name' => $employee->full_name]) }}</a>
        <h2 class="mt-3 text-2xl font-bold text-gray-900">{{ __('Transfer to another company') }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ __(':name (:code) works at :company.', ['name' => $employee->full_name, 'code' => $employee->employee_code, 'company' => $employee->company?->establishment_name]) }}
            {{ __('From the transfer date they work at the new company: their record here ends the day before (it stays with this company\'s attendance, salary and registers), and a new record starts there with the same employee ID, their details, documents and salary, and any running loan or advance. Attendance already marked from that date moves with them.') }}
        </p>

        <form method="POST" action="{{ route('employees.transfer.store', $employee) }}" class="mt-5 space-y-5 rounded-lg bg-white p-6 shadow-sm ring-1 ring-gray-200"
              data-confirm="{{ __('Transfer :name? Their record at this company ends the day before the transfer date.', ['name' => $employee->full_name]) }}"
              x-data="{ company: @js((string) old('company_id', '')), department: @js((string) old('department_id', '')),
                        departments: @js($departments), subDepartments: @js($subDepartments), positions: @js($positions), shifts: @js($shifts) }">
            @csrf
            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="company_id" class="{{ $label }}">{{ __('New company') }} <span class="text-red-600">*</span></label>
                    <select id="company_id" name="company_id" required x-model="company" x-on:change="department = ''" class="{{ $select }}">
                        <option value="">{{ __('Select company') }}</option>
                        @foreach ($companies as $company)
                            <option value="{{ $company->id }}">{{ $company->establishment_name }}</option>
                        @endforeach
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('company_id')" />
                </div>
                <div>
                    <label for="transfer_date" class="{{ $label }}">{{ __('Transfer date (first day at the new company)') }} <span class="text-red-600">*</span></label>
                    <input type="date" id="transfer_date" name="transfer_date" required value="{{ old('transfer_date', now()->addMonthNoOverflow()->startOfMonth()->toDateString()) }}" class="{{ $select }}">
                    <x-input-error class="mt-1" :messages="$errors->get('transfer_date')" />
                </div>
                <div>
                    <label for="department_id" class="{{ $label }}">{{ __('Department') }}</label>
                    <select id="department_id" name="department_id" x-model="department" class="{{ $select }}">
                        <option value="">{{ __('None') }}</option>
                        <template x-for="d in departments.filter(d => String(d.company_id) === company)" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('department_id')" />
                </div>
                <div>
                    <label for="sub_department_id" class="{{ $label }}">{{ __('Sub department') }}</label>
                    <select id="sub_department_id" name="sub_department_id" class="{{ $select }}">
                        <option value="">{{ __('None') }}</option>
                        <template x-for="s in subDepartments.filter(s => String(s.department_id) === department)" :key="s.id"><option :value="s.id" x-text="s.name"></option></template>
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('sub_department_id')" />
                </div>
                <div>
                    <label for="position_id" class="{{ $label }}">{{ __('Designation') }}</label>
                    <select id="position_id" name="position_id" class="{{ $select }}">
                        <option value="">{{ __('None') }}</option>
                        <template x-for="p in positions.filter(p => String(p.company_id) === company)" :key="p.id"><option :value="p.id" x-text="p.name"></option></template>
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('position_id')" />
                </div>
                <div>
                    <label for="shift_id" class="{{ $label }}">{{ __('Shift') }}</label>
                    <select id="shift_id" name="shift_id" class="{{ $select }}">
                        <option value="">{{ __('None') }}</option>
                        <template x-for="s in shifts.filter(s => String(s.company_id) === company)" :key="s.id"><option :value="s.id" x-text="s.name"></option></template>
                    </select>
                    <x-input-error class="mt-1" :messages="$errors->get('shift_id')" />
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-gray-100 pt-4">
                <a href="{{ route('employees.show', $employee) }}" class="rounded-md px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100">{{ __('Cancel') }}</a>
                <x-primary-button>{{ __('Transfer') }}</x-primary-button>
            </div>
        </form>
    </div>
</x-app-layout>
