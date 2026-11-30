<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanyAccess;
use App\Support\Menu;
use App\Support\PageAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Company › User access (the director's; admins only while there is no director, to
 * make one): the logins, their role, the companies each user works on, and what each
 * user and admin can open per tab (Page access: none / read only / read & write; an admin's
 * set by the director only). Seats are capped per role
 * (config/access.php); accounts are usually deactivated, which
 * frees the seat and keeps their history; only the director can delete one.
 */
class UserAccessController extends Controller
{
    public function index(): View
    {
        $users = User::with(['companies' => fn ($q) => $q->orderBy('establishment_name')])
            ->orderByRaw("case role when 'director' then 0 when 'admin' then 1 else 2 end")->orderBy('name')->get();

        return view('companies.user-access', [
            'users' => $users,
            'companies' => Company::orderBy('establishment_name')->get(['id', 'establishment_name']),
            'seats' => collect(config('access.seats'))->map(fn ($cap, $role) => [
                'used' => $users->where('role', $role)->where('is_active', true)->count(),
                'cap' => $cap,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureSeat($data['role'], $data['is_active']);

        DB::transaction(function () use ($data) {
            $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->forceFill(['role' => $data['role'], 'is_active' => $data['is_active'], 'mobile' => $data['mobile'], 'email_verified_at' => now()])->save();
            $user->companies()->sync(self::allCompanies($data['role']) ? [] : $data['companies']);
        });

        return back()->with('status', __('Login added for :name.', ['name' => $data['name']]));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // Nobody can change their own role or lock themselves out.
        if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => __('You can\'t change your own role or deactivate yourself.')]);
        }
        $this->ensureSeat($data['role'], $data['is_active'], $user);

        // Page access is set for a role (a user's defaults differ from an admin's), so a new role starts from its own.
        $reset = $data['role'] !== $user->role && filled($user->permissions);
        DB::transaction(function () use ($user, $data, $reset) {
            $user->fill(['name' => $data['name'], 'email' => $data['email']] + array_filter(['password' => $data['password']]));
            $user->forceFill(['role' => $data['role'], 'is_active' => $data['is_active'], 'mobile' => $data['mobile']] + ($reset ? ['permissions' => null] : []))->save();
            $user->companies()->sync(self::allCompanies($data['role']) ? [] : $data['companies']);
        });
        CompanyAccess::forget();

        return back()->with('status', __('Access updated for :name.', ['name' => $user->name])
            .($reset ? ' '.__('Their page access is back to the new role\'s defaults; set it again under Page access if needed.') : ''));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        // A site manager signs in to the site attendance app with a mobile number and a 4-digit PIN.
        $site = $request->input('role') === 'site';
        if ($site) {
            $request->merge(['mobile' => SiteAuthController::mobile((string) $request->input('mobile'))]);
        }
        // A new PIN is needed for a new site manager, or one who signed in with a password before.
        $newPin = ! $user || ! $user->isSiteManager();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => $site ? ['exclude'] : ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => $site ? ['exclude'] : [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'mobile' => $site ? ['required', 'digits:10', Rule::unique('users', 'mobile')->ignore($user)] : ['exclude'],
            'pin' => $site ? [$newPin ? 'required' : 'nullable', 'digits:4', 'confirmed'] : ['exclude'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'is_active' => ['boolean'],
            // "No company": a login that works on no client company's data.
            'no_company' => ['boolean'],
            'companies' => ['array', Rule::requiredIf(! self::allCompanies((string) $request->input('role')) && ! $request->boolean('no_company'))],
            'companies.*' => ['integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
        ], [
            'companies.required' => __('Pick at least one company for this user, or tick No company.'),
            'mobile.digits' => __('Enter a 10-digit mobile number.'),
            'mobile.unique' => __('Another login already has this mobile number.'),
            'pin.digits' => __('The PIN is 4 digits.'),
        ], ['pin' => 'PIN']);

        if ($site) {
            // Their email is never used: it only keeps logins unique.
            $data['email'] = $user?->isSiteManager() ? $user->email : 'site-'.$data['mobile'].'-'.Str::lower(Str::random(6)).'@site.invalid';
            $data['password'] = $data['pin'] ?? null;
        }

        return ['is_active' => $request->boolean('is_active'), 'companies' => $request->boolean('no_company') ? [] : ($data['companies'] ?? []), 'password' => $data['password'] ?? null, 'mobile' => $site ? $data['mobile'] : null] + $data;
    }

    /**
     * Delete a login for good (the director only, never themselves). Their name stays on
     * nothing: records they made keep no author, their office computer, requests and office
     * attendance go with them, and any open session is signed out.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isDirector(), 403, __('Only the director can delete a login.'));
        if ($user->is($request->user())) {
            return back()->with('error', __('You can\'t delete your own login.'));
        }

        $name = $user->name;
        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });
        CompanyAccess::forget();
        \App\Support\Activity::record('user-deleted', description: "Login deleted: {$name} ({$user->email}, ".(User::ROLES[$user->role] ?? $user->role).')');

        return back()->with('status', __('Login for :name deleted.', ['name' => $name]));
    }

    /** Admins and the director work on every company. */
    private static function allCompanies(string $role): bool
    {
        return in_array($role, ['admin', 'director'], true);
    }

    /** Page access: what this user or admin can open, per tab (an admin's is set by the director only). */
    public function pages(Request $request, User $user): View
    {
        abort_unless(PageAccess::mayEditPages($request->user(), $user), 404);

        return view('companies.user-pages', [
            'user' => $user,
            // User access, office attendance and their own office computer are fixed, not set per user.
            'tabs' => array_filter(array_map(fn ($tabs) => array_filter($tabs, fn ($tab) => ! PageAccess::fixed($tab), ARRAY_FILTER_USE_KEY), PageAccess::tabs())),
            'levels' => collect(PageAccess::tabs())->flatMap(fn ($tabs) => $tabs)->map(fn ($label, $tab) => PageAccess::levelOnTab($user, $tab))->all(),
            'sections' => Menu::SECTIONS,
        ]);
    }

    public function savePages(Request $request, User $user): RedirectResponse
    {
        abort_unless(PageAccess::mayEditPages($request->user(), $user), 404);
        $tabs = collect(PageAccess::tabs())->flatMap(fn ($tabs) => $tabs)->keys()->reject(fn ($tab) => PageAccess::fixed($tab));
        $data = $request->validate([
            'levels' => ['required', 'array'],
            'levels.*' => [Rule::in(array_keys(PageAccess::LEVELS))],
            'grants' => ['nullable', 'array'],
            'grants.*' => [Rule::in(array_keys(PageAccess::GRANTS))],
        ]);
        // Only what differs from a tab's default (for this role) is kept, so new tabs get their default.
        $permissions = $tabs->mapWithKeys(fn ($tab) => [$tab => $data['levels'][$tab] ?? PageAccess::default($tab, $user)])
            ->reject(fn ($level, $tab) => $level === PageAccess::default($tab, $user))->all();
        // Deletes given to a user one by one (admins may delete anyway); only the director gives or takes them.
        $grants = $user->role === 'user' && $request->user()->isDirector()
            ? array_values(array_unique($data['grants'] ?? []))
            : (array) ($user->permissions['grants'] ?? []);
        if ($user->role === 'user' && $grants) {
            $permissions['grants'] = $grants;
        }
        $user->forceFill(['permissions' => $permissions ?: null])->save();

        return redirect()->route('company.user-access')->with('status', __('Page access updated for :name.', ['name' => $user->name]));
    }

    /**
     * Refuse an active account beyond the role's seat cap.
     */
    private function ensureSeat(string $role, bool $active, ?User $user = null): void
    {
        $cap = config("access.seats.{$role}");
        if (! $active || $cap === null) {
            return;
        }

        $used = User::where('role', $role)->where('is_active', true)->when($user, fn ($q) => $q->whereKeyNot($user->id))->count();
        if ($used >= $cap) {
            throw ValidationException::withMessages(['role' => trans_choice(
                'All :count :role seat is taken. Deactivate a login first.|All :count :role seats are taken. Deactivate a login first.',
                $cap, ['role' => strtolower(User::ROLES[$role])],
            )]);
        }
    }
}
