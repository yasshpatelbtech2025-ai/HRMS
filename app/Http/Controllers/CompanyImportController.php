<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Scopes\CompanyAccessScope;
use App\Support\Activity;
use App\Support\CompanyAccess;
use App\Support\SheetImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Import companies": adds every row of a filled-in sheet as a company.
 * Companies that already exist (same name) are skipped, so a list can be
 * uploaded again. Nothing is saved unless every row is valid. A user (not
 * an admin) gets access to the companies they import.
 */
class CompanyImportController extends Controller
{
    private const HEADINGS = [
        'Establishment Name *', 'Connected company', 'Address Line 1', 'Address Line 2', 'City', 'Village', 'Taluka', 'District', 'State', 'Country', 'Pincode',
    ];

    private const FIELDS = [
        'establishment_name', 'parent', 'address_line_1', 'address_line_2', 'city', 'village', 'taluka', 'district', 'state', 'country', 'pincode',
    ];

    public function template(): StreamedResponse
    {
        return SheetImport::template('companies-template.xlsx', self::HEADINGS, [['Example Industries Pvt Ltd', '', '12 Main Road', '', 'Surat', 'Example Village', 'Choryasi', 'Surat', 'Gujarat', 'India', '395006']]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $file = $request->file('file');
        $sheet = SheetImport::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', self::HEADINGS);

        if ($sheet === []) {
            return back()->withErrors(['file' => __('The file has no company rows. The heading row needs an "Establishment Name" column.')]);
        }

        $key = fn (string $name) => mb_strtolower($name);
        // Every company, including ones this user can't see, so none is added twice.
        $existing = Company::withoutGlobalScope(CompanyAccessScope::class)->pluck('id', 'establishment_name')
            ->mapWithKeys(fn ($id, $name) => [$key(self::clean($name)) => $id]);
        $visible = Company::pluck('id')->all();
        $errors = [];
        $rows = [];
        $skipped = [];

        foreach ($sheet as $number => $row) {
            $data = array_map(self::clean(...), array_combine(self::FIELDS, array_values($row)));
            $data['pincode'] = str_replace(' ', '', $data['pincode']);
            $name = $key($data['establishment_name']);

            if ($name === '') {
                $errors[] = __('Row :row: the establishment name is required.', ['row' => $number]);
            } elseif (mb_strlen($data['establishment_name']) > 255) {
                $errors[] = __('Row :row: the establishment name is too long.', ['row' => $number]);
            } elseif ($existing->has($name) || isset($rows[$name])) {
                $skipped[] = $data['establishment_name'];

                continue;
            }

            if ($data['pincode'] !== '' && ! preg_match('/^\d{6}$/', $data['pincode'])) {
                $errors[] = __('Row :row: the pincode ":pincode" must be 6 digits.', ['row' => $number, 'pincode' => $data['pincode']]);
            }

            $rows[$name] = ['row' => $number] + $data;
        }

        foreach ($rows as $data) {
            $parent = $key($data['parent']);
            if ($parent !== '' && ! isset($rows[$parent]) && ! in_array($existing->get($parent), $visible, true)) {
                $errors[] = __('Row :row: the connected company ":name" does not exist.', ['row' => $data['row'], 'name' => $data['parent']]);
            }
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }

        DB::transaction(function () use ($rows, $existing, $key, $request) {
            $ids = collect($rows)->map(fn ($data) => Company::create(collect($data)->except('row', 'parent')->map(fn ($v) => $v === '' ? null : $v)->all())->id);

            if (! $request->user()->isAdmin()) {
                $request->user()->companies()->syncWithoutDetaching($ids->values()->all());
                CompanyAccess::forget();
            }

            foreach ($rows as $name => $data) {
                if ($data['parent'] !== '') {
                    $parent = $key($data['parent']);
                    Company::whereKey($ids[$name])->update(['parent_company_id' => $ids[$parent] ?? $existing[$parent]]);
                }
            }
        });

        if ($rows) {
            Activity::record('bulk', description: __('Imported :count company(ies) from :file', ['count' => count($rows), 'file' => $file->getClientOriginalName()]));
        }

        $status = trans_choice('{0} No new companies.|{1} 1 company imported.|[2,*] :count companies imported.', count($rows), ['count' => count($rows)]);
        if ($skipped) {
            $status .= ' '.trans_choice('{1} Already in the list, so skipped: :names|[2,*] :count already in the list, so skipped: :names', count($skipped), ['count' => count($skipped), 'names' => implode(', ', $skipped)]);
        }

        return back()->with('status', $status);
    }

    /** Trimmed, with runs of spaces made one ("Tata Chemicals  Limited "). */
    private static function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }
}
