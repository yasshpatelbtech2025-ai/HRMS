<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Hold admins and users to their office computer (App\Http\Middleware\OfficeComputerOnly); off except in its own tests. */
    protected bool $officeComputers = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! $this->officeComputers) {
            $this->withoutMiddleware(\App\Http\Middleware\OfficeComputerOnly::class);
        }
    }

    /**
     * Acting as someone is a fresh sign-in: the session forgets the password it was opened with, which
     * AuthenticateSession would otherwise hold against the new login (a real switch signs out first).
     */
    public function actingAs(\Illuminate\Contracts\Auth\Authenticatable $user, $guard = null)
    {
        if ($this->app->resolved('session.store')) {
            $this->app['session.store']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));
        }

        return parent::actingAs($user, $guard);
    }
}
