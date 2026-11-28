<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The company picked on a list or report: one company, or "all" (?company=all) for every company the user
 * can see. With nothing picked, the first company, as before.
 */
trait PicksCompany
{
    /** @return array{0: Collection<int, Company>, 1: ?Company, 2: bool, 3: list<int>} the companies, the one picked, whether all, and the company ids to show */
    protected function pickCompany(Request $request): array
    {
        $companies = Company::with('parent')->orderBy('establishment_name')->get();
        $all = $request->query('company') === 'all';
        $company = $all ? null : ($companies->firstWhere('uuid', $request->query('company')) ?? $companies->first());

        return [$companies, $company, $all, $all ? $companies->pluck('id')->all() : array_filter([$company?->id])];
    }
}
