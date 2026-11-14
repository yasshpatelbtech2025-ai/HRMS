<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Scopes\CompanyAccessScope;
use App\Support\Activity;
use App\Support\CompanyAccess;
use App\Support\SheetImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Import companies": adds every row of a filled-in sheet as a company.
 *
 * The sheet with the most of the columns below is the list of companies;
 * other sheets with a client name column only add details (GST No…) to the
 * companies of the same name. A company already added is not added again,
 * but its empty details are filled in, so a list can be uploaded again with
 * more columns. Nothing is saved unless every row is valid. A user (not an
 * admin) gets access to the companies they import.
 */
class CompanyImportController extends Controller
{
    /** Field => the column's names: the first is the template heading, the others are also recognised. */
    private const COLUMNS = [
        'establishment_name' => ['Client Name *', 'Clients Name', 'Establishment Name', 'Company Name'],
        'gst_no' => ['GST No', 'GST', 'GSTIN', 'GST Number'],
        'pt_no' => ['PT No', 'PT', 'PT Number', 'Professional Tax No', 'PTRC No'],
        'contract' => ['Contract', 'Contract Name', 'Contract Type'],
        'address_line_1' => ['Address Line 1', 'Address'],
        'address_line_2' => ['Address Line 2'],
        'city' => ['City'],
        'village' => ['Village'],
        'taluka' => ['Taluka'],
        'district' => ['District'],
        'state' => ['State'],
        'country' => ['Country'],
        'pincode' => ['Pincode', 'Pin Code', 'PIN'],
    ];

    public function template(): StreamedResponse
    {
        return SheetImport::template('companies-template.xlsx', array_column(self::COLUMNS, 0), [
            ['Example Industries Pvt Ltd', '24AAACE1234F1Z5', '', 'Direct', '12 Main Road', '', 'Surat', 'Example Village', 'Choryasi', 'Surat', 'Gujarat', 'India', '395006'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
        ], ['file.mimes' => __('The file must be an .xlsx or .csv file. Save .xls files as .xlsx first.')]);

        $file = $request->file('file');
        $sheets = collect(SheetImport::sheets($file->getRealPath(), strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx', array_values(self::COLUMNS)))
            ->filter(fn ($sheet) => $sheet['rows'] !== [])
            ->sortByDesc('matched')->values(); // stable: the first sheet wins a tie

        if ($sheets->isEmpty()) {
            return back()->withErrors(['file' => __('The file has no company rows. The heading row needs a "Client Name" column.')]);
        }

        $errors = [];
        $notFound = [];
        $rows = [];

        foreach ($sheets as $i => $sheet) {
            foreach ($sheet['rows'] as $number => $row) {
                $data = array_map(self::clean(...), array_combine(array_keys(self::COLUMNS), array_values($row)));
                $data['gst_no'] = strtoupper(str_replace(' ', '', $data['gst_no']));
                $data['pt_no'] = strtoupper(str_replace(' ', '', $data['pt_no']));
                $data['pincode'] = str_replace(' ', '', $data['pincode']);
                $where = $sheets->count() > 1 ? __(':sheet row :row', ['sheet' => $sheet['name'], 'row' => $number]) : __('Row :row', ['row' => $number]);
                $name = self::key($data['establishment_name']);

                if ($name === '') {
                    if ($i === 0) {
                        $errors[] = __(':where: the client name is required.', ['where' => $where]);
                    }

                    continue;
                }
                if (mb_strlen($data['establishment_name']) > 255) {
                    $errors[] = __(':where: the client name is too long.', ['where' => $where]);
                }
                if ($data['gst_no'] !== '' && ! preg_match('/^[0-9A-Z]{15}$/', $data['gst_no'])) {
                    $errors[] = __(':where: the GST No ":gst" must be 15 letters and digits.', ['where' => $where, 'gst' => $data['gst_no']]);
                }
                if ($data['pincode'] !== '' && ! preg_match('/^\d{6}$/', $data['pincode'])) {
                    $errors[] = __(':where: the pincode ":pincode" must be 6 digits.', ['where' => $where, 'pincode' => $data['pincode']]);
                }
                $data['contract'] = mb_substr($data['contract'], 0, 100);
                $filled = array_filter($data, fn ($value) => $value !== '');

                if (isset($rows[$name])) {
                    $rows[$name] += $filled; // a repeat, or another sheet's details for the same company: only fills gaps
                } elseif ($i === 0) {
                    $rows[$name] = $filled;
                } else {
                    $notFound[] = $data['establishment_name'];
                }
            }
        }

        if ($errors) {
            return back()->with('import_errors', $errors);
        }

        [$added, $updated, $unchanged] = DB::transaction(fn () => $this->save($rows, $request));

        if ($added || $updated) {
            Activity::record('bulk', description: __('Imported :added new and updated :updated company(ies) from :file', ['added' => count($added), 'updated' => count($updated), 'file' => $file->getClientOriginalName()]));
        }

        return back()->with('status', collect([
            trans_choice('{0} No new companies.|{1} 1 company imported.|[2,*] :count companies imported.', count($added), ['count' => count($added)]),
            $updated ? trans_choice('{1} 1 already in the list had its empty details filled in: :names.|[2,*] :count already in the list had their empty details filled in.', count($updated), ['count' => count($updated), 'names' => implode(', ', $updated)]) : null,
            $unchanged ? trans_choice('{1} 1 already in the list had nothing new: :names.|[2,*] :count already in the list had nothing new.', count($unchanged), ['count' => count($unchanged), 'names' => implode(', ', $unchanged)]) : null,
            $notFound ? __('Not found in the company list sheet, so left out: :names.', ['names' => implode(', ', $notFound)]) : null,
        ])->filter()->implode(' '));
    }

    /**
     * Add the new companies and fill in the empty details of existing ones
     * (never overwriting). Every company is checked, including ones this
     * user can't see, so none is added twice; those are left as they are.
     *
     * @param  array<string, array<string, string>>  $rows
     * @return array{list<string>, list<string>, list<string>} names added, filled in, left as they were
     */
    private function save(array $rows, Request $request): array
    {
        $existing = Company::withoutGlobalScope(CompanyAccessScope::class)->get()->keyBy(fn (Company $c) => self::key($c->establishment_name));
        $visible = Company::pluck('id')->all();
        $added = $updated = $unchanged = [];
        $newIds = [];

        foreach ($rows as $name => $data) {
            $company = $existing->get($name);

            if (! $company) {
                $newIds[] = Company::create($data)->id;
                $added[] = $data['establishment_name'];

                continue;
            }

            $gaps = collect($data)->except('establishment_name')->filter(fn ($value, string $field) => blank($company->{$field}));
            if ($gaps->isNotEmpty() && in_array($company->id, $visible, true)) {
                $company->update($gaps->all());
                $updated[] = $company->establishment_name;
            } else {
                $unchanged[] = $company->establishment_name;
            }
        }

        if ($newIds && ! $request->user()->isAdmin()) {
            $request->user()->companies()->syncWithoutDetaching($newIds);
            CompanyAccess::forget();
        }

        return [$added, $updated, $unchanged];
    }

    /** Trimmed, with runs of spaces made one ("Tata Chemicals  Limited "). */
    private static function clean(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /** For matching names: letters and digits only ("Alkalies&Chemicals" is "Alkalies & Chemicals"). */
    private static function key(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($name));
    }
}
