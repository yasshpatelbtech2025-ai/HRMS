<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The top-bar company picker. */
class CompanyContextController extends Controller
{
    /** Options, loaded when the picker is first opened. */
    public function index(): JsonResponse
    {
        $current = CurrentCompany::uuid();

        return response()->json(CurrentCompany::accessible()->orderBy('establishment_name')->get(['id', 'uuid', 'establishment_name', 'district'])
            ->map(fn (Company $c) => [
                'id' => $c->uuid,
                'name' => $c->establishment_name,
                'district' => $c->district,
                'initials' => mb_strtoupper(mb_substr($c->establishment_name, 0, 2)),
                'hue' => CurrentCompany::hue($c->id),
                'current' => $c->uuid === $current,
            ]));
    }

    public function update(Request $request): RedirectResponse
    {
        $uuid = $request->validate(['company' => ['nullable', 'string']])['company'] ?? null;

        if ($uuid !== null && ! CurrentCompany::accessible()->where('uuid', $uuid)->exists()) {
            return back()->with('error', __('You do not have access to this company.'));
        }

        CurrentCompany::set($uuid);

        return redirect()->to($this->previousWithCompany($uuid));
    }

    /** Back to the same page, showing the newly picked company (or each page's default for "All"). */
    private function previousWithCompany(?string $uuid): string
    {
        $previous = url()->previous();
        parse_str(parse_url($previous, PHP_URL_QUERY) ?? '', $query);
        $hadId = array_key_exists('company_id', $query);
        unset($query['company'], $query['company_id'], $query['page']);
        $path = strtok($previous, '?');

        // A page with the company in its address (Compliance › Forms): open the same page for the new company.
        try {
            $old = app('router')->getRoutes()->match(Request::create($path))->parameter('company');
            if ($uuid && is_string($old) && $old !== $uuid) {
                $path = preg_replace('~/'.preg_quote($old, '~').'(?=/|$)~', '/'.$uuid, $path, 1);
            }
        } catch (\Throwable) {
            // Not one of the app's pages: just go back to it.
        }

        if ($uuid) {
            $query['company'] = $uuid;
            // Pages that filter by id (the employee list) follow the new company too.
            if ($hadId) {
                $query['company_id'] = (string) Company::where('uuid', $uuid)->value('id');
            }
        }

        return $path.($query ? '?'.http_build_query($query) : '');
    }
}
