{{-- Row problems from a bulk upload (session "import_errors"); nothing was saved. --}}
@if (session('import_errors'))
    <div role="alert" class="mb-4 rounded-lg border border-danger bg-danger-soft p-4 text-sm text-danger print:hidden">
        <p class="font-semibold">{{ __('Nothing was imported. Fix these rows and upload the file again:') }}</p>
        <ul class="mt-2 list-disc space-y-1 ps-5">
            @foreach (array_slice(session('import_errors'), 0, 50) as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
        @if (count(session('import_errors')) > 50)
            <p class="mt-2">{{ __('…and :count more.', ['count' => count(session('import_errors')) - 50]) }}</p>
        @endif
    </div>
@endif
{{-- Some files of a bulk upload were saved and these were not (Import Invoices: each invoice stands alone). --}}
@if (session('import_partial'))
    <div role="alert" class="mb-4 rounded-lg border border-danger bg-danger-soft p-4 text-sm text-danger print:hidden">
        <p class="font-semibold">{{ __('These were not imported. Fix them and upload just these files again:') }}</p>
        <ul class="mt-2 list-disc space-y-1 ps-5">
            @foreach (session('import_partial') as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
{{-- Imported, but to be checked (an invoice whose charges and tax don't add up to the sheet's grand total). --}}
@if (session('import_check'))
    <div role="status" class="mb-4 rounded-lg border border-warn/40 bg-warn-soft p-4 text-sm text-warn print:hidden">
        <p class="font-semibold">{{ __('Imported, but please check these:') }}</p>
        <ul class="mt-2 list-disc space-y-1 ps-5">
            @foreach (session('import_check') as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- People on an attendance sheet who are not in the company (e.g. left): the rest was imported, their rows were not. --}}
@if (session('import_skipped'))
    <div role="status" class="mb-4 rounded-lg border border-warn/40 bg-warn-soft p-4 text-sm text-warn print:hidden">
        <p class="font-semibold">{{ trans_choice('{1} The rest was imported, but 1 person on the sheet is not an employee of this company, so their attendance was not imported:|[2,*] The rest was imported, but :count people on the sheet are not employees of this company, so their attendance was not imported:', count(session('import_skipped')), ['count' => count(session('import_skipped'))]) }}</p>
        <ul class="mt-2 list-disc space-y-1 ps-5">
            @foreach (session('import_skipped') as $person)
                <li>{{ $person }}</li>
            @endforeach
        </ul>
        <p class="mt-2">{{ __('If they still work here, add them under Employees (or check the code on the sheet) and import the file again.') }}</p>
    </div>
@endif
