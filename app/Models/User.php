<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A login. Admins see and do everything; users see only their assigned
 * companies and cannot delete (config/access.php). The role and active flag
 * are set by an admin in Company › User access, never mass-assigned.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    /** A site manager only marks the attendance of their sites on the site attendance app. */
    public const ROLES = ['director' => 'Director', 'admin' => 'Admin', 'user' => 'User', 'site' => 'Site manager'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => 'array',
            'is_active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'is_demo' => 'boolean',
            'last_login_at' => 'datetime',
            'permissions' => 'array',
        ];
    }

    /** The reset email goes out from the queue. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordQueued($token));
    }

    /** Signs in with a code from an authenticator app as well as the password. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Whether this account must set up two-step sign-in (config auth.two_factor.roles). */
    public function mustUseTwoFactor(): bool
    {
        return in_array($this->role, config('auth.two_factor.roles', []), true);
    }

    /** Admins and the director: every company and every page. */
    public function isAdmin(): bool
    {
        return $this->role === 'admin' || $this->role === 'director';
    }

    /** Also sets what each user can open (Company › User access). */
    public function isDirector(): bool
    {
        return $this->role === 'director';
    }

    public function isSiteManager(): bool
    {
        return $this->role === 'site';
    }

    /** The firm's own office staff member this account belongs to (Company › Firm › Office attendance). */
    public function employee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    /** The companies a user works on (admins have all). */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }
}
