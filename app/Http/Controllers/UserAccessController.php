<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Company › User access (admins only): the logins, their role, and the
 * companies each user works on. Seats are capped per role
 * (config/access.php); accounts are deactivated rather than deleted, which
 * frees the seat and keeps their history.
 */
class UserAccessController extends Controller
{
    public function index(): View
    {
        $users = User::with(['companies' => fn ($q) => $q->orderBy('establishment_name')])
            ->orderByRaw("case when role = 'admin' then 0 else 1 end")->orderBy('name')->get();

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
            $user->companies()->sync($data['role'] === 'admin' ? [] : $data['companies']);
        });

        return back()->with('status', __('Login added for :name.', ['name' => $data['name']]));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        // An admin can't lock themselves out; this also keeps an active admin.
        if ($user->is($request->user()) && ($data['role'] !== 'admin' || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => __('You can\'t remove your own admin access or deactivate yourself. Ask the other admin.')]);
        }
        $this->ensureSeat($data['role'], $data['is_active'], $user);

        DB::transaction(function () use ($user, $data) {
            $user->fill(['name' => $data['name'], 'email' => $data['email']] + array_filter(['password' => $data['password']]));
            $user->forceFill(['role' => $data['role'], 'is_active' => $data['is_active'], 'mobile' => $data['mobile']])->save();
            $user->companies()->sync($data['role'] === 'admin' ? [] : $data['companies']);
        });
        CompanyAccess::forget();

        return back()->with('status', __('Access updated for :name.', ['name' => $user->name]));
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
            'companies' => ['array', Rule::requiredIf($request->input('role') !== 'admin')],
            'companies.*' => ['integer', Rule::exists('companies', 'id')->whereNull('deleted_at')],
        ], [
            'companies.required' => __('Pick at least one company for this user.'),
            'mobile.digits' => __('Enter a 10-digit mobile number.'),
            'mobile.unique' => __('Another login already has this mobile number.'),
            'pin.digits' => __('The PIN is 4 digits.'),
        ], ['pin' => 'PIN']);

        if ($site) {
            // Their email is never used: it only keeps logins unique.
            $data['email'] = $user?->isSiteManager() ? $user->email : 'site-'.$data['mobile'].'-'.Str::lower(Str::random(6)).'@site.invalid';
            $data['password'] = $data['pin'] ?? null;
        }

        return ['is_active' => $request->boolean('is_active'), 'companies' => $data['companies'] ?? [], 'password' => $data['password'] ?? null, 'mobile' => $site ? $data['mobile'] : null] + $data;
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
