{{-- Upload an annexure from Excel: the form fills in from it, to check and save. Expects $companies and optionally $company, $month. --}}
@php $input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-primary focus:ring-primary'; @endphp
<x-modal name="upload-annexure" max-width="lg">
    <form method="POST" action="{{ route('finance.annexures.upload') }}" enctype="multipart/form-data">
        @csrf
        <div class="border-b border-gray-200 px-6 py-4">
            <h2 class="text-lg font-semibold text-gray-900">{{ __('Upload annexure (Excel)') }}</h2>
        </div>
        <div class="space-y-4 px-6 py-5">
            <p class="text-sm text-gray-600">{{ __('The WWSS Manpower annexure format (Sr No, Employee Name, Present Days, CTC, Remarks, then arrears, Total and Service Charge), the Guest House format (Description, Amount), or an annexure downloaded from here. The annexure fills in from it for you to check, then save.') }}</p>
            <label class="block text-sm font-medium text-gray-700">{{ __('Company') }}
                <select name="company" class="{{ $input }}">
                    <option value="">{{ __('From the site in the file') }}</option>
                    @foreach ($companies as $option)
                        <option value="{{ $option->uuid }}" @selected(($company ?? null)?->is($option))>{{ $option->establishment_name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-medium text-gray-700">{{ __('Month') }}
                <input type="month" name="month" value="{{ ($month ?? null)?->format('Y-m') ?? now()->subMonthNoOverflow()->format('Y-m') }}" class="{{ $input }}">
            </label>
            <label class="block text-sm font-medium text-gray-700">{{ __('Excel File') }}
                <input type="file" name="file" accept=".xlsx,.csv" required
                       class="mt-1 block w-full text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
            </label>
        </div>
        <div class="flex justify-end gap-3 border-t border-gray-200 bg-gray-50 px-6 py-4">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Close') }}</x-secondary-button>
            <x-primary-button>{{ __('Upload') }}</x-primary-button>
        </div>
    </form>
</x-modal>
