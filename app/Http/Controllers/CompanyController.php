<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ListsRecords;
use App\Http\Requests\CompanyRequest;
use App\Models\Company;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    use ListsRecords;

    /**
     * Offered in the State dropdown alongside any state already in use.
     */
    public const STATES = [
        'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Goa', 'Gujarat',
        'Haryana', 'Himachal Pradesh', 'Jharkhand', 'Karnataka', 'Kerala', 'Madhya Pradesh',
        'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab',
        'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh',
        'Uttarakhand', 'West Bengal', 'Andaman and Nicobar Islands', 'Chandigarh',
        'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Jammu and Kashmir', 'Ladakh',
        'Lakshadweep', 'Puducherry',
    ];

    public function index(Request $request): View
    {
        $perPage = $this->perPage($request);

        $companies = $this->filtered($request)->paginate($perPage)->withQueryString();

        return view('companies.index', [
            'employeeCount' => \App\Models\Employee::current()->count(),
            'companies' => $companies,
            'perPage' => $perPage,
            'cities' => $this->choices('city'),
            'talukas' => $this->choices('taluka'),
            'districts' => $this->choices('district'),
            'states' => $this->choices('state', self::STATES),
            'countries' => $this->choices('country', config('employee.countries')),
            'contracts' => $this->choices('contract'),
            // Team members whose access is given here (admin and director see every company).
            'team' => $request->user()->isAdmin() ? self::team()->load('companies:id') : collect(),
        ]);
    }

    public function store(CompanyRequest $request): RedirectResponse
    {
        $company = Company::create($request->validated());
        $this->giveAccess($request, $company);

        return back()->with('status', __('Company added.'));
    }

    public function update(CompanyRequest $request, Company $company): RedirectResponse
    {
        $company->update($request->validated());
        $this->giveAccess($request, $company);

        return back()->with('status', __('Company updated.'));
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\User> */
    private static function team(): \Illuminate\Support\Collection
    {
        return \App\Models\User::whereNotIn('role', ['admin', 'director'])->orderBy('name')->get(['id', 'name', 'role']);
    }

    /** The team members ticked on the form get this company; the others don't. Admin and director only. */
    private function giveAccess(Request $request, Company $company): void
    {
        if (! $request->user()->isAdmin() || ! $request->boolean('team_shown')) {
            return;
        }
        $team = self::team()->pluck('id');
        $ticked = $team->intersect(array_map('intval', (array) $request->input('team', [])));
        $company->users()->detach($team->diff($ticked)->all());
        $company->users()->syncWithoutDetaching($ticked->all());
        \App\Support\CompanyAccess::forget();
    }

    public function destroy(Company $company): RedirectResponse
    {
        if ($company->children()->exists()) {
            return back()->with('error', __('This company has connected companies. Reassign or delete them first.'));
        }

        if ($company->employees()->exists()) {
            return back()->with('error', __('This company has employees. Move or remove them first.'));
        }

        $company->delete();

        return $this->deleted($company, __('Company deleted.'));
    }

    public function export(Request $request): StreamedResponse
    {
        $companies = $this->filtered($request)->get();

        return TableExport::download('csv', 'companies',
            ['Sl', 'Client Name', 'GST No', 'Contract', 'Organization size', 'Address Line 1', 'Address Line 2', 'City', 'Village', 'Taluka', 'District', 'State', 'Country', 'Pincode'],
            $companies->map(fn (Company $company, int $i) => [
                $i + 1, $company->establishment_name, $company->gst_no, $company->contract, $company->employees_count,
                $company->address_line_1, $company->address_line_2, $company->city, $company->village, $company->taluka, $company->district, $company->state, $company->country, $company->pincode,
            ]),
        );
    }

    /**
     * Companies matching the list's search and sort, with organization size
     * (the number of employees).
     */
    private function filtered(Request $request): Builder
    {
        $direction = $request->query('direction') === 'desc' ? 'desc' : 'asc';

        return Company::withCount('employees')
            ->tap(fn (Builder $query) => $this->search($query, $request, ['establishment_name', 'gst_no']))
            ->when(
                $request->query('sort') === 'size',
                fn (Builder $q) => $q->orderBy('employees_count', $direction)->orderBy('establishment_name'),
                fn (Builder $q) => $q->orderBy('establishment_name', $direction),
            );
    }

    /**
     * Values for a dropdown that also accepts new entries: the defaults plus
     * every distinct value already saved on a company.
     */
    private function choices(string $column, array $defaults = []): array
    {
        return collect($defaults)
            ->merge(Company::whereNotNull($column)->distinct()->pluck($column))
            ->map(fn ($value) => trim($value))
            ->filter()
            ->unique(fn ($value) => mb_strtolower($value))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
