{{--
    The Add / Edit employee form, also served to new employees as the public
    joining form ($public: no company, joining date, salary or attendance card).
    Expects the EmployeeController form data; optional $public, $token (the
    joining link), $joining (the joining form an employee is being added from).
--}}
    @php
        $e = $employee;
        $editing = $e->exists;
        $public ??= false;
        $joining ??= null;
        // The joining form saved part-way on this browser (Save): the documents already attached.
        $draftFiles ??= [];
        $draftSavedAt ??= null;
        // A file already stored for this employee, or sent on their joining form.
        // Adding a new joiner: only what HR fills in shows, plus any of their sections that failed a check.
        $hasErrorIn = fn (array $fields) => collect($errors->keys())->contains(fn ($key) => collect($fields)->contains(fn ($field) => $key === $field || str_starts_with($key, $field.'.')));
        $shows = fn (array $fields) => ! $joining || $hasErrorIn($fields);
        $basicFields = ['first_name', 'middle_name', 'last_name', 'gender', 'email', 'phone', 'alternate_phone', 'date_of_birth', 'marital_status', 'country'];
        // A new employee's documents are mandatory, unless sent on their joining form.
        $needsFile = fn (string $field) => ! $editing && ! isset($joining?->files[$field]) && ! isset($draftFiles[$field]);
        $fileUrl = fn (string $field) => match (true) {
            (bool) $e->{\App\Actions\SaveEmployee::FILES[$field]} => route('employees.file', [$e, $field]),
            isset($joining?->files[$field]) => route('employees.joiners.file', [$joining, $field]),
            $public && isset($draftFiles[$field]) => route('joining.draft-file', [$token, $field]),
            default => null,
        };
        $addressTypes = config('employee.address_types');
        $grossLabels = config('employee.gross_elements');
        $savedSalary = $e->relationLoaded('salaryElements') ? $e->salaryElements->keyBy('element') : collect();
        $salary = collect($grossLabels)->map(fn ($label, $key) => [
            'daily' => old("salary.{$key}.daily", (float) ($savedSalary[$key]->daily ?? 0) ? (string) (float) $savedSalary[$key]->daily : ''),
            'monthly' => old("salary.{$key}.monthly", $savedSalary[$key]->monthly ?? ''),
            'yearly' => old("salary.{$key}.yearly", $key === 'bonus' ? '' : ($savedSalary[$key]->yearly ?? '')),
        ]);
        $hasAmount = fn ($key) => filled($salary[$key]['monthly']) && (float) $salary[$key]['monthly'] > 0;
        $addresses = collect($addressTypes)->map(fn ($label, $type) => collect(['address_line_1', 'address_line_2', 'city', 'village', 'taluka', 'district', 'state', 'country'])
            ->mapWithKeys(fn ($field) => [$field => old("addresses.{$type}.{$field}", $editing ? $e->address($type)?->{$field} : '') ?? '']));
        $experiences = old('experiences', $editing ? $e->experiences->map->only(['company_name', 'designation', 'salary', 'total_years_worked', 'reason_of_leaving'])->values()->all() : []);
        $qualification = fn ($level, $field) => old("qualifications.{$level}.{$field}", $editing ? $e->qualifications->firstWhere('level', $level)?->{$field} : null);
        $family = fn ($relation) => $editing ? $e->familyMembers->firstWhere('relation', $relation) : null;

        $state = [
            'company' => (string) old('company_id', $e->company_id ?? ''),
            'department' => (string) old('department_id', $e->department_id ?? ''),
            'subDepartment' => (string) old('sub_department_id', $e->sub_department_id ?? ''),
            'position' => (string) old('position_id', $e->position_id ?? ''),
            'officer' => (string) old('reporting_officer_id', $e->reporting_officer_id ?? ''),
            'shift' => (string) old('shift_id', $e->shift_id ?? ''),
            'payFrequency' => old('pay_frequency', ($e->follows_company_basis ?? true) ? '' : $e->pay_frequency),
            'hourlyRate' => old('hourly_rate', $e->hourly_rate ?? ''),
            'isDisabled' => (string) (int) old('is_disabled', $e->is_disabled ?? 0),
            'permanentSame' => (bool) old('permanent_address_is_present', $e->permanent_address_is_present ?? false),
            'addresses' => $addresses,
            'experiences' => array_values($experiences ?: [['company_name' => '', 'designation' => '', 'salary' => '', 'total_years_worked' => '', 'reason_of_leaving' => '']]),
            'salary' => $salary,
            'grossShown' => collect($grossLabels)->keys()->reject(fn ($k) => $k === 'basic')->filter($hasAmount)->values(),
        ];
        $lookups = [
            'companies' => $companies->map(fn ($c) => ['id' => $c->id, 'employees_count' => $c->employees_count, 'structure' => $c->payrollSetting?->salary_structure ?? 'old', 'basis' => $c->payrollSetting?->salary_basis ?? 'monthly']),
            'departments' => $departments,
            'subDepartments' => $subDepartments,
            'positions' => $positions,
            'shifts' => $shifts,
            'officers' => $officers->map(fn ($o) => ['id' => $o->id, 'company_id' => $o->company_id, 'label' => "{$o->employee_code} - {$o->full_name}"]),
        ];
        $yesNo = ['1' => __('Yes'), '0' => __('No')];
        $select = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
        $cell = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500';
    @endphp

    @if ($errors->any())
        <div role="alert" class="mb-4 rounded-lg bg-danger-soft px-4 py-3 text-sm text-danger ring-1 ring-red-200">
            <p class="font-semibold">{{ trans_choice('Not saved yet: :count thing needs fixing first.|Not saved yet: :count things need fixing first.', count($errors->all())) }}</p>
            <ul class="mt-1.5 list-disc space-y-0.5 ps-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
            <p class="mt-1.5">{{ __('The sections with a problem are marked with ! below, and each message is shown under its field. Any files you attached need attaching again.') }}</p>
        </div>
    @endif

    <form method="POST" action="{{ $public ? route('joining.store', $token) : ($editing ? route('employees.update', $e) : route('employees.store')) }}" enctype="multipart/form-data" novalidate
          x-data="employeeForm(@js(['state' => $state, 'lookups' => $lookups, 'grossLabels' => $grossLabels, 'grossSalaryElements' => config('employee.gross_salary_elements')]))"
          class="space-y-4">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif
        @if ($joining)
            <input type="hidden" name="joining_form" value="{{ $joining->uuid }}">
        @endif

        {{-- Steps (like the first version): adding goes one section at a time; editing shows every section with a jump list. --}}
        <div x-data="formSteps({ stepped: @js(! $editing), remember: @js(! $editing && ! $public) })" class="grid gap-6 pb-24 lg:grid-cols-[14rem_1fr]">
            <nav aria-label="{{ __('Form sections') }}" class="lg:sticky lg:top-[calc(var(--topbar-h)+1.5rem)] lg:self-start">
                {{-- Phones: a progress bar --}}
                <div class="lg:hidden" x-show="stepped">
                    <div class="mb-1.5 flex items-center justify-between text-13">
                        <span class="font-medium text-ink" x-text="steps[step]?.title"></span>
                        <span class="text-ink-3">{{ __('Step') }} <span x-text="step + 1"></span> {{ __('of') }} <span x-text="steps.length"></span></span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-sunken" role="progressbar" aria-valuemin="1" :aria-valuenow="step + 1" :aria-valuemax="steps.length">
                        <div class="h-full rounded-full bg-primary transition-all duration-300" :style="`width: ${(step + 1) / steps.length * 100}%`"></div>
                    </div>
                </div>

                <ol class="space-y-0.5 max-lg:hidden">
                    <template x-for="(s, i) in steps" :key="i">
                        <li>
                            <button type="button" @click="go(i)" :aria-current="stepped && step === i ? 'step' : null"
                                    :class="stepped && step === i ? 'border-line bg-surface shadow-hairline' : 'border-transparent hover:bg-sunken'"
                                    class="flex w-full items-center gap-3 rounded-md border px-2.5 py-1.5 text-start transition-colors">
                                <span class="flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-medium transition-colors"
                                      :class="{
                                          'border-danger bg-danger-soft text-danger': state(i) === 'error',
                                          'border-primary bg-primary text-white': state(i) === 'current',
                                          'border-primary/30 bg-primary-soft text-primary': state(i) === 'done',
                                          'border-line-strong text-ink-3': state(i) === 'todo',
                                      }">
                                    <template x-if="state(i) === 'done'"><x-icon name="check" class="size-3.5" stroke="2.5" /></template>
                                    <template x-if="state(i) === 'error'"><span>!</span></template>
                                    <template x-if="! ['done', 'error'].includes(state(i))"><span x-text="i + 1"></span></template>
                                </span>
                                <span class="min-w-0 truncate text-sm" :class="stepped && step === i ? 'font-medium text-ink' : 'text-ink-2'" x-text="s.title"></span>
                                <span x-show="s.required" class="ms-auto text-danger" aria-hidden="true">*</span>
                            </button>
                        </li>
                    </template>
                </ol>

                @unless ($editing)
                    <label class="mt-4 flex cursor-pointer items-center gap-2 px-2.5 text-13 text-ink-3 max-lg:hidden">
                        <input type="checkbox" class="size-4 rounded border-line-strong text-primary focus:ring-primary/30" :checked="! stepped" @change="stepped = ! $event.target.checked">
                        {{ __('Show all sections on one page') }}
                    </label>
                @endunless
            </nav>

            <div class="flex min-w-0 flex-col gap-4">

        {{-- 1. Basic info --}}
        <x-form-section :title="$shows($basicFields) ? __('Basic Info') : __('Company and joining date')" required open :fields="['first_name', 'middle_name', 'last_name', 'gender', 'email', 'phone', 'alternate_phone', 'date_of_birth', 'marital_status', 'country', 'company_id', 'date_of_joining']">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @if ($shows($basicFields))
                <x-field name="first_name" :label="__('First Name')" required :value="$e->first_name" />
                <x-field name="middle_name" :label="__('Middle Name')" :value="$e->middle_name" />
                <x-field name="last_name" :label="__('Last Name')" required :value="$e->last_name" />
                <x-select-field name="gender" :label="__('Gender')" required :value="$e->gender" :placeholder="__('Select Gender')"
                                :options="collect(\App\Enums\Gender::cases())->reverse()->mapWithKeys(fn ($g) => [$g->value => $g->label()])->all()" />
                <x-field name="email" type="email" :label="__('Email')" :required="! $editing" :value="$e->email" />
                <x-field name="phone" type="tel" :label="__('Phone')" required :value="$e->phone" />
                <x-field name="alternate_phone" type="tel" :label="__('Alternate Phone')" :value="$e->alternate_phone" />
                <x-field name="date_of_birth" type="date" :label="__('Date of Birth')" required :value="$e->date_of_birth" />
                <x-select-field name="marital_status" :label="__('Marital Status')" :value="$e->marital_status" :placeholder="__('Select marital status')" :options="config('employee.marital_statuses')" />
                <x-select-field name="country" :label="__('Country')" required :value="$e->country ?? 'India'"
                                :options="array_combine(config('employee.countries'), config('employee.countries'))" />
                @endif
                @unless ($public)
                @if ($editing)
                    {{-- Another company: Transfer, which ends this record and starts one there, so each company keeps its history. --}}
                    <div>
                        <span class="block text-sm font-medium text-gray-700">{{ __('Company') }}</span>
                        <input type="hidden" name="company_id" value="{{ $e->company_id }}">
                        <p class="mt-2 text-sm text-gray-900">{{ $e->company?->establishment_name }}</p>
                        @unless ($e->transferred_to_id)
                            <a href="{{ route('employees.transfer', $e) }}" class="text-xs text-brand-600 hover:underline">{{ __('Transfer to another company') }}</a>
                        @endunless
                        <x-input-error class="mt-1" :messages="$errors->get('company_id')" />
                    </div>
                @else
                <x-select-field name="company_id" :label="__('Company')" required :placeholder="__('Select company')" x-model="company" x-on:change="companyChanged()">
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}">{{ $company->label }}</option>
                    @endforeach
                </x-select-field>
                @endif
                <x-field name="date_of_joining" type="date" :label="__('Joining Date')" required :value="$e->date_of_joining" />
                <x-select-field name="skill_category" :label="__('Category (Skilled / Semi-Skilled / Unskilled)')" :value="$e->skill_category" :placeholder="__('Select category')"
                                :options="array_map(fn ($label) => __($label), \App\Models\Employee::SKILL_CATEGORIES)" />
                @endunless
            </div>
        </x-form-section>

        {{-- 3. Address info --}}
        @if ($shows(['addresses.present', 'addresses.permanent', 'permanent_address_is_present']))
        <x-form-section :title="__('Address info')" :required="$public" :fields="['addresses.present', 'addresses.permanent', 'permanent_address_is_present']">
            @foreach (['present', 'permanent'] as $type)
                <div @class(['mt-6 border-t border-gray-100 pt-5' => $type === 'permanent'])>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-gray-900">{{ __($addressTypes[$type]) }}:</h3>
                        @if ($type === 'permanent')
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="hidden" name="permanent_address_is_present" value="0">
                                <input type="checkbox" name="permanent_address_is_present" value="1" x-model="permanentSame" class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                                {{ __('Present Address Is Permanent Address') }}
                            </label>
                        @endif
                    </div>
                    {{-- The joining form needs the permanent address: the present one's fields when it is the same. --}}
                    @include('employees._address-fields', ['type' => $type, 'readonly' => $type === 'permanent' ? 'permanentSame' : 'false',
                        'required' => $public ? \App\Http\Requests\JoiningFormRequest::REQUIRED_ADDRESS_FIELDS : [], 'requiredWhen' => $type === 'present' ? 'permanentSame' : '! permanentSame'])
                </div>
            @endforeach
        </x-form-section>
        @endif

        {{-- 4. Employee docs: the statutory numbers, the scans and photo, the PF declaration (Form 11), then passport and licence. --}}
        {{-- Every statutory field is mandatory when adding an employee. --}}
        @php
            $docFields = ['aadhar_card_no', 'pan_card_no', 'uan_code', 'uan_document', 'ip_number', 'nominee_name', 'nominee_relationship', 'nominee_document',
                'aadhar_attachment', 'pan_attachment', 'photo', 'photo_data', 'pf_declaration', 'passport_no', 'driving_license_no'];
            // Only digits, and no more than the number has (Aadhar and UAN 12, ESIC 10).
            $digitsOnly = fn (int $length) => "this.value = this.value.replace(/\\D/g, '').slice(0, {$length})";
        @endphp
        @if ($shows($docFields))
        <x-form-section :title="__('Employee Docs')" :required="! $editing" :fields="$docFields">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="aadhar_card_no" :label="__('Aadhar No')" :required="! $editing" :value="$e->aadhar_card_no" inputmode="numeric" maxlength="12" minlength="12" pattern="[0-9]{12}" :title="__('12 digits')" :oninput="$digitsOnly(12)" :hint="__('12 digits')" />
                <x-field name="pan_card_no" :label="__('PAN No')" :required="! $editing" :value="$e->pan_card_no" class="uppercase" maxlength="10" />
                <x-field name="uan_code" :label="__('UAN No')" :required="! $editing" :value="$e->uan_code" inputmode="numeric" maxlength="12" minlength="12" pattern="[0-9]{12}" :title="__('12 digits')" :oninput="$digitsOnly(12)" :hint="__('12 digits')" />
                <x-field name="ip_number" :label="__('ESIC No')" :required="! $editing" :value="$e->ip_number" inputmode="numeric" maxlength="10" minlength="10" pattern="[0-9]{10}" :title="__('10 digits')" :oninput="$digitsOnly(10)" :hint="__('10 digits')" />
                <x-field name="nominee_name" :label="__('Nominee Name')" :required="! $editing" :value="$e->nominee_name" />
                <x-field name="nominee_relationship" :label="__('Nominee Relationship')" :required="! $editing" :value="$e->nominee_relationship" list="nominee-relationships" autocomplete="off" />
            </div>
            <datalist id="nominee-relationships">@foreach (['Father', 'Mother', 'Spouse', 'Son', 'Daughter', 'Brother', 'Sister'] as $relation)<option value="{{ __($relation) }}"></option>@endforeach</datalist>

            <div class="mt-6 grid grid-cols-1 gap-4 border-t border-gray-100 pt-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (['aadhar_attachment' => 'Aadhar (attachment)', 'pan_attachment' => 'PAN (attachment)'] as $field => $label)
                    <div>
                        <x-field :name="$field" type="file" :label="__($label)" :required="$needsFile($field)" accept=".pdf,.jpg,.jpeg,.png" :hint="__('PDF, JPG or PNG, up to 5 MB.')" />
                        @if ($fileUrl($field))
                            <a href="{{ $fileUrl($field) }}" target="_blank" class="text-xs text-brand-600 hover:underline">{{ __('View current file') }}</a>
                        @endif
                    </div>
                @endforeach
                {{-- Not asked for when adding an employee; one already on file stays and can be replaced. --}}
                @if ($editing)
                    @include('employees._file-field', ['field' => 'uan_document', 'label' => 'UAN Document (attachment)', 'required' => false])
                @endif
                @include('employees._file-field', ['field' => 'nominee_document', 'label' => 'Nominee Document (attachment)', 'required' => $needsFile('nominee_document')])
            </div>


            <div class="mt-6 border-t border-gray-100 pt-5" x-data="photoCapture(@js($fileUrl('photo')))">
                <span class="block text-sm font-medium text-gray-700">{{ __('Profile image') }} @if ($needsFile('photo'))<span class="text-danger" aria-hidden="true">*</span>@endif</span>
                <div class="mt-2 flex flex-wrap items-start gap-5">
                    <div class="flex h-32 w-32 items-center justify-center overflow-hidden rounded-lg bg-gray-100 ring-1 ring-gray-200">
                        <img x-show="preview && ! stream" :src="preview" alt="{{ __('Profile image preview') }}" class="h-full w-full object-cover">
                        <video x-ref="video" x-show="stream" autoplay playsinline muted class="h-full w-full object-cover"></video>
                        <span x-show="! preview && ! stream" class="text-xs text-gray-400">{{ __('No photo') }}</span>
                    </div>
                    <div class="space-y-2">
                        <div class="flex flex-wrap gap-2">
                            <label class="cursor-pointer rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                {{ __('Choose File') }}
                                <input type="file" accept="image/*" class="sr-only" x-on:change="chooseFile($event)">
                            </label>
                            <button type="button" x-show="! stream" x-on:click="openCamera()" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Open Camera') }}</button>
                            <button type="button" x-show="stream" x-on:click="capture()" class="rounded-md bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-700">{{ __('Capture') }}</button>
                            <button type="button" x-show="data" x-on:click="openCamera()" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('Retake') }}</button>
                            <button type="button" x-show="data || stream" x-on:click="clear()" class="rounded-md px-3 py-1.5 text-sm text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</button>
                        </div>
                        <select x-show="cameras.length > 1" x-model.number="cameraIndex" x-on:change="stream && startCamera()" class="rounded-md border-gray-300 text-sm" aria-label="{{ __('Select Camera') }}">
                            <template x-for="(camera, index) in cameras" :key="camera.deviceId"><option :value="index" x-text="camera.label || ('Camera ' + (index + 1))"></option></template>
                        </select>
                        <p class="text-xs text-gray-500" x-text="info || @js(__('Photos are resized to fit in 30 KB.'))"></p>
                        <p class="text-xs text-red-600" x-show="error" x-text="error"></p>
                        <x-input-error :messages="array_merge($errors->get('photo'), $errors->get('photo_data'))" />
                    </div>
                </div>
                <input type="hidden" name="photo_data" :value="data">
            </div>

            {{-- PF declaration (EPF Form 11): the answers only the employee knows; the rest of the form comes from their details. Printed from the employee (or, for a joiner, after sending). --}}
            @php $declaration = (array) $e->pf_declaration; @endphp
            <details class="mt-6 rounded-md border border-gray-200" @if ($hasErrorIn(['pf_declaration']) || ! $editing) open @endif>
                <summary class="flex cursor-pointer flex-wrap items-center gap-2 px-4 py-3 text-sm font-semibold text-gray-900">
                    {{ __('PF Declaration (Form 11)') }}
                    <span class="font-normal text-gray-500">{{ __('Your name, date of birth, UAN, bank, Aadhar and PAN are filled in from this form. Answer the questions below.') }}</span>
                </summary>
                <div class="grid grid-cols-1 gap-4 border-t border-gray-100 px-4 py-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (\App\Support\PfDeclaration::FIELDS as $key => [$label, $type])
                        @if ($type === 'yesno')
                            @php $current = old("pf_declaration.{$key}", $declaration[$key] ?? ''); @endphp
                            <div>
                                <label for="field-pf-declaration-{{ $key }}" class="block text-13 font-medium text-ink-2">{{ __($label) }}</label>
                                <select id="field-pf-declaration-{{ $key }}" name="pf_declaration[{{ $key }}]" class="mt-1.5 block w-full rounded-md border-line-strong bg-surface text-sm text-ink focus:border-primary focus:ring-2 focus:ring-primary/20">
                                    <option value="">{{ __('Choose') }}</option>
                                    @foreach (['Yes', 'No'] as $answer)<option value="{{ $answer }}" @selected($current === $answer)>{{ __($answer) }}</option>@endforeach
                                </select>
                                <x-input-error class="mt-1" :messages="$errors->get('pf_declaration.'.$key)" />
                            </div>
                        @else
                            <x-field name="pf_declaration.{{ $key }}" :type="$type" :label="__($label)" :value="$declaration[$key] ?? ''" :step="$type === 'number' ? 'any' : null" />
                        @endif
                    @endforeach
                </div>
                <div class="flex flex-wrap items-center gap-3 border-t border-gray-100 px-4 py-3 text-sm">
                    @if ($editing)
                        <a href="{{ route('employees.pf-form-11', $e) }}" target="_blank" class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50">{{ __('Print Form 11') }}</a>
                        <span class="text-gray-500">{{ __('Prints what is saved: press Update first after changing it.') }}</span>
                    @elseif ($public)
                        <span class="text-gray-500">{{ __('You can print the filled Form 11 after you submit.') }}</span>
                    @else
                        <span class="text-gray-500">{{ __('Print it from the employee once saved.') }}</span>
                    @endif
                </div>
            </details>

            <div class="mt-6 grid grid-cols-1 gap-4 border-t border-gray-100 pt-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="passport_no" :label="__('Passport No')" :value="$e->passport_no" />
                <x-field name="driving_license_no" :label="__('Driving License No')" :value="$e->driving_license_no" />
            </div>
        </x-form-section>
        @endif

        {{-- 6. Bank info --}}
        @if ($shows(['bank_name', 'account_number', 'ifsc_code', 'branch_address', 'micr_code', 'bank_passbook']))
        <x-form-section :title="__('Bank Info')" required :fields="['bank_name', 'account_number', 'ifsc_code', 'branch_address', 'micr_code', 'bank_passbook']">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="bank_name" :label="__('Bank Name')" required :value="$e->bank_name" />
                <x-field name="account_number" :label="__('Account Number')" required :value="$e->account_number" inputmode="numeric" />
                <x-field name="ifsc_code" :label="__('IFSC Code')" required :value="$e->ifsc_code" class="uppercase" maxlength="11" />
                <x-field name="branch_address" :label="__('Branch Address')" :value="$e->branch_address" />
                <x-field name="micr_code" :label="__('MICR Code')" :value="$e->micr_code" inputmode="numeric" maxlength="9" />
                @include('employees._file-field', ['field' => 'bank_passbook', 'label' => 'Bank Passbook (attachment)', 'required' => $needsFile('bank_passbook')])
            </div>
            {{-- A changed account number or IFSC waits for the director (App\Models\BankDetailChange). --}}
            @if ($e->exists && filled($e->account_number) && ! auth()->user()?->isDirector())
                <p class="mt-3 text-xs text-ink-3">{{ __('A new account number or IFSC is used only once the director approves it; until then the salary goes to the current account.') }}</p>
            @endif
            @auth
                @include('employees._bank-change', ['spacing' => 'mt-3'])
            @endauth
        </x-form-section>
        @endif

        {{-- 6. Medical info --}}
        @if ($shows(['blood_group', 'health_condition', 'is_disabled', 'disability_description']))
        <x-form-section :title="__('Medical Info')" :fields="['blood_group', 'health_condition', 'is_disabled', 'disability_description']">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3" x-data="{ disabled: @js((string) (int) old('is_disabled', $e->is_disabled ?? 0)) }">
                <x-select-field name="blood_group" :label="__('Blood Group')" :value="$e->blood_group" :placeholder="__('Select blood group')"
                                :options="array_combine(config('employee.blood_groups'), config('employee.blood_groups'))" />
                <x-field name="health_condition" :label="__('Health Condition')" :value="$e->health_condition" />
                <fieldset>
                    <legend class="block text-sm font-medium text-gray-700">{{ __('Is Disable') }}</legend>
                    <div class="mt-2 flex gap-6 text-sm text-gray-700">
                        <label class="inline-flex items-center gap-2"><input type="radio" name="is_disabled" value="1" x-model="disabled" class="text-brand-600 focus:ring-brand-500"> {{ __('Yes') }}</label>
                        <label class="inline-flex items-center gap-2"><input type="radio" name="is_disabled" value="0" x-model="disabled" class="text-brand-600 focus:ring-brand-500"> {{ __('No') }}</label>
                    </div>
                </fieldset>
                <div x-show="disabled === '1'" class="sm:col-span-2 lg:col-span-3">
                    <x-field name="disability_description" :label="__('Disabilities Desc')" :value="$e->disability_description" />
                </div>
            </div>
        </x-form-section>
        @endif

        {{-- 7. Qualification details --}}
        @if ($shows(['qualifications', 'job_status']))
        <x-form-section :title="__('Qualification details')" :fields="['qualifications', 'job_status']">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="px-3 py-2">{{ __('Qualification details') }}</th>
                            <th class="px-3 py-2">{{ __('School name') }}</th>
                            <th class="px-3 py-2">{{ __('Tenure of the course') }}</th>
                            <th class="px-3 py-2">{{ __('Yrs of passing') }}</th>
                            <th class="px-3 py-2">{{ __('Percentage') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach (config('employee.qualification_levels') as $level => $label)
                            <tr>
                                <th scope="row" class="px-3 py-2 text-left font-medium text-gray-700">{{ __($label) }}</th>
                                @foreach (['school', 'tenure', 'passing_year', 'percentage'] as $field)
                                    <td class="px-3 py-2">
                                        <input name="qualifications[{{ $level }}][{{ $field }}]" value="{{ $qualification($level, $field) }}" class="{{ $cell }}"
                                               aria-label="{{ __($label) }} {{ str_replace('_', ' ', $field) }}">
                                        <x-input-error class="mt-1" :messages="$errors->get('qualifications.'.$level.'.'.$field)" />
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4 max-w-xs">
                <x-select-field name="job_status" :label="__('Job status')" :value="$e->job_status" :placeholder="__('Select job status')" :options="config('employee.job_statuses')" />
            </div>
        </x-form-section>
        @endif

        {{-- 8. Experience --}}
        @if ($shows(['experiences', 'date_of_exit_prev_org']))
        <x-form-section :title="__('Experience details (in case of experience)')" :fields="['experiences', 'date_of_exit_prev_org']">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <th class="px-3 py-2">{{ __('Company name') }}</th>
                            <th class="px-3 py-2">{{ __('Designation') }}</th>
                            <th class="px-3 py-2">{{ __('Salary') }}</th>
                            <th class="px-3 py-2">{{ __('Total yrs worked') }}</th>
                            <th class="px-3 py-2">{{ __('Reason of leaving') }}</th>
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Action') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="(experience, index) in experiences" :key="index">
                            <tr>
                                @foreach (['company_name', 'designation', 'salary', 'total_years_worked', 'reason_of_leaving'] as $field)
                                    <td class="px-3 py-2"><input :name="`experiences[${index}][{{ $field }}]`" x-model="experience.{{ $field }}" class="{{ $cell }}" aria-label="{{ str_replace('_', ' ', $field) }}"></td>
                                @endforeach
                                <td class="px-3 py-2"><button type="button" x-on:click="removeExperience(index)" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-700">{{ __('Delete') }}</button></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <x-input-error class="mt-2" :messages="collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'experiences.'))->flatten()->all()" />
            <button type="button" x-on:click="addExperience()" class="mt-3 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">+ {{ __('Add another experience') }}</button>
            <div class="mt-4 max-w-xs">
                <x-field name="date_of_exit_prev_org" type="date" :label="__('Date of exit from the previous organisation (if exp)')" :value="$e->date_of_exit_prev_org" />
            </div>
        </x-form-section>
        @endif

        {{-- 9. Salary info --}}
        @unless ($public)
            @include('employees._salary-section')
        @endunless

        {{-- 10. Family detail --}}
        @if ($shows(['family', 'addresses.nominee_permanent', 'addresses.nominee_current']))
        <x-form-section :title="__('Family Detail')" :fields="['family', 'addresses.nominee_permanent', 'addresses.nominee_current']">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                @foreach (config('employee.family_relations') as $relation => $label)
                    @php $member = $family($relation); @endphp
                    <fieldset class="rounded-md border border-gray-200 p-4">
                        <legend class="px-1 text-sm font-semibold text-gray-900">{{ __(':relation detail', ['relation' => $label]) }}</legend>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-field name="family.{{ $relation }}.full_name" :label="__('Full name')" :value="$member?->full_name" />
                            <x-field name="family.{{ $relation }}.date_of_birth" type="date" :label="__('Date Of Birth')" :value="$member?->date_of_birth" />
                            <x-field name="family.{{ $relation }}.aadhar_card_no" :label="__('Aadhar Card No')" :value="$member?->aadhar_card_no" inputmode="numeric" maxlength="12" pattern="[0-9]{12}" :title="__('12 digits')" :oninput="$digitsOnly(12)" />
                        </div>
                    </fieldset>
                @endforeach
            </div>

            <label class="mt-6 inline-flex items-center gap-2 text-sm text-gray-700">
                <input type="checkbox" x-on:change="copyNomineeAddresses($event.target.checked)" class="rounded border-gray-300 text-brand-600 focus:ring-brand-500">
                {{ __('Nominee address is employee address') }}
            </label>

            @foreach (['nominee_permanent', 'nominee_current'] as $type)
                <div class="mt-5 border-t border-gray-100 pt-5">
                    <h3 class="mb-3 text-sm font-semibold text-gray-900">{{ __($addressTypes[$type]) }}</h3>
                    @include('employees._address-fields', ['type' => $type, 'readonly' => 'false'])
                </div>
            @endforeach
        </x-form-section>
        @endif

        {{-- 11. Attendance card --}}
        @unless ($public)
        <x-form-section :title="__('Attendance card')" :fields="['nfc_card_no']">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-field name="nfc_card_no" :label="__('Nfc card no')" :value="$e->nfc_card_no" />
            </div>
            <p class="mt-3 text-xs text-gray-500">{{ __('Employee self-service logins (email and password) will be added with the employee portal.') }}</p>
        </x-form-section>
        @endunless

            </div>

            {{-- Sticky action bar: Save is always one click away. --}}
            <div class="{{ $public ? '' : 'app-main' }} fixed inset-x-0 bottom-0 z-20 border-t border-line bg-surface/95 backdrop-blur print:hidden">
                <div class="mx-auto flex max-w-[1600px] flex-wrap items-center gap-2 px-4 py-3 sm:px-6 lg:px-8">
                    @unless ($public)
                        <a href="{{ route('employees.index') }}" class="rounded-md px-3 py-2 text-sm font-medium text-ink-2 hover:bg-sunken hover:text-ink">{{ __('Cancel') }}</a>
                    @endunless
                    <span class="flex-1"></span>
                    @if ($public)
                        {{-- Save: what is filled in so far is kept for this browser; Next saves too. --}}
                        <span class="text-xs text-ink-3" id="joining-save-status" role="status">@if ($draftSavedAt){{ __('Saved :time', ['time' => $draftSavedAt->timezone(config('app.timezone'))->format('d M, H:i')]) }}@endif</span>
                        <x-secondary-button type="button" x-on:click="window.saveJoiningDraft($el.closest('form'))">{{ __('Save') }}</x-secondary-button>
                    @endif
                    <x-secondary-button x-show="stepped && step > 0" x-on:click="back()"><x-icon name="chevron-left" class="size-4" />{{ __('Back') }}</x-secondary-button>
                    <x-primary-button type="button" x-show="stepped && ! last" x-on:click="{{ $public ? 'window.saveJoiningDraft($el.closest(\'form\'), true); ' : '' }}next()">{{ __('Next') }}<x-icon name="chevron-right" class="size-4" /></x-primary-button>
                    <x-primary-button x-show="! stepped || last">{{ $editing ? __('Update') : __('Submit') }}</x-primary-button>
                </div>
            </div>
        </div>

        {{-- Suggestions for the address fields; any new value can be typed. --}}
        <datalist id="employee-cities">@foreach ($cities as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
        <datalist id="employee-talukas">@foreach ($talukas as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
        <datalist id="employee-districts">@foreach ($districts as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
        <datalist id="employee-states">@foreach ($states as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
        <datalist id="employee-countries">@foreach ($countries as $option)<option value="{{ $option }}"></option>@endforeach</datalist>
    </form>
