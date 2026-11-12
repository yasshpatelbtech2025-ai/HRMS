<x-app-layout>
    <x-slot name="header">{{ __('Payroll') }}</x-slot>

    <x-section-tabs section="payroll" />

    @php
        $structure = \App\Http\Controllers\Payroll\SalaryStructureController::class;
        $labels = $structure::labels();
        $money = fn ($n) => $n === null ? '-' : number_format($n, 2);
    @endphp

    <div>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-2xl font-bold text-gray-900">{{ __('Salary Structure') }}</h2>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('payroll.structure') }}">
                    <select name="company" onchange="this.form.submit()" class="rounded-md border-gray-300 text-sm shadow-sm focus:border-brand-500 focus:ring-brand-500" aria-label="{{ __('Company') }}">
                        @foreach ($companies as $option)
                            <option value="{{ $option->uuid }}" @selected($company?->is($option))>{{ $option->establishment_name }}</option>
                        @endforeach
                    </select>
                </form>
                @if ($company)
                    <button type="button" x-data x-on:click="$dispatch('open-modal', 'upload-structure')"
                            class="inline-flex items-center gap-2 rounded-md bg-brand-600 px-3 py-2 text-sm font-medium text-white shadow-sm hover:bg-brand-700">{{ __('Upload Salary Structure') }}</button>
                @endif
            </div>
        </div>

        <x-import-errors />

        @if ($company)
            <x-stat-strip :items="[
                ['label' => __('Employees'), 'value' => $stats['all']],
                ['label' => __('Salary entered'), 'value' => $stats['set'], 'tone' => 'success'],
                ['label' => __('Salary missing'), 'value' => $stats['all'] - $stats['set'], 'tone' => $stats['all'] > $stats['set'] ? 'warn' : null],
            ]" />
        @endif

        <div class="rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
        @if (! $employees)
            <p class="px-5 py-10 text-center text-sm text-gray-500">{{ __('Add a company first.') }}</p>
        @else
            <x-list-toolbar :action="route('payroll.structure')" :per-page="$perPage" allow-all print />

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left font-semibold text-gray-700">
                        <tr>
                            <x-sort-header column="code" class="whitespace-nowrap px-4 py-3">{{ __('Employee Code') }}</x-sort-header>
                            <x-sort-header column="name" class="whitespace-nowrap px-4 py-3">{{ __('Employee Name') }}</x-sort-header>
                            <th class="whitespace-nowrap px-4 py-3">{{ __('Amounts') }}</th>
                            @foreach ($elements as $element)
                                <th class="whitespace-nowrap px-4 py-3 text-right">{{ __($labels[$element]) }}</th>
                            @endforeach
                            <th class="whitespace-nowrap px-4 py-3 text-right">{{ __('Total Gross') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($employees as $employee)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-mono">{{ $employee->employee_code }}</td>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $employee->full_name }}</td>
                                <td class="px-4 py-3">{{ $employee->pay_frequency === 'daily' ? __('Per day') : __('Per month') }}</td>
                                @foreach ($elements as $element)
                                    @php $amount = $structure::amountFor($employee, $element); @endphp
                                    <td class="whitespace-nowrap px-4 py-3 text-right">{{ $element === 'bonus' ? ($amount === null ? '-' : rtrim(rtrim(number_format($amount, 2), '0'), '.').'%') : $money($amount) }}</td>
                                @endforeach
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold text-gray-900">{{ $money($structure::grossFor($employee, $elements)) }}</td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="4 + count($elements)" icon="inbox">{{ __('No employees in this company.') }}</x-empty-state>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-list-footer :paginator="$employees" />
        @endif
        </div>

        @if ($company && $uploads->isNotEmpty())
            <div class="mt-6 rounded-lg bg-white shadow-sm ring-1 ring-gray-200">
                <h3 class="border-b border-gray-200 px-5 py-3 text-sm font-semibold text-gray-900">{{ __('Uploaded sheets') }}</h3>
                <ul class="divide-y divide-gray-100 text-sm">
                    @foreach ($uploads as $upload)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3">
                            <div>
                                <a href="{{ route('payroll.structure.download', $upload) }}" class="font-medium text-brand-700 hover:underline">{{ $upload->file_name }}</a>
                                <p class="text-xs text-gray-500">
                                    {{ trans_choice('{1} 1 employee|[2,*] :count employees', $upload->employees_updated, ['count' => $upload->employees_updated]) }}
                                    · {{ collect($upload->elements)->map(fn ($e) => __($labels[$e] ?? $e))->implode(', ') }}
                                    @foreach ($upload->notes ?? [] as $note)<br>{{ $note }}@endforeach
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-xs text-gray-500">{{ $upload->created_at->format('d M Y, h:i A') }}@if ($upload->uploader) · {{ $upload->uploader->name }}@endif</span>
                                {{-- The latest upload can be undone: the salaries go back to how they were before it. --}}
                                @if ($loop->first && $upload->canUndo() && auth()->user()->isAdmin())
                                    <form method="POST" action="{{ route('payroll.structure.destroy', $upload) }}"
                                          data-confirm="{{ __('Delete :file and put the salaries back as they were before it was uploaded?', ['file' => $upload->file_name]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-md border border-red-200 px-2.5 py-1 text-xs font-medium text-red-700 hover:bg-red-50">{{ __('Delete & undo') }}</button>
                                    </form>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    @if ($company)
        <x-bulk-upload name="upload-structure" :title="__('Upload Salary Structure (Excel)')" :action="route('payroll.structure.store')"
                       :template="route('payroll.structure.template', $company)" :companies="$companies" :selected="$company->id"
                       :hint="__('One row per employee, found by Employee Code. Each salary column (Basic, DA, HRA, Other Allowance, Bonus %…) replaces that part of the salary; a blank or 0 removes it. Columns left out and employees not in the sheet keep their salary. Amounts are per day for daily-rate employees and per month for others, unless the heading says (e.g. \'Basic Per Day\'). \'Bonus\' is an amount, like the other parts; \'Bonus %\' is a % of basic. A client wage sheet (Form 17) can be uploaded as it is: its per-day structure is read, it is known as monthly (it has \'Days in a month\') or daily, and the company\'s salary basis is set to match. With a sheet per month, the latest month is read. The template has the company\'s employees and their salary now.')" />
    @endif
</x-app-layout>
