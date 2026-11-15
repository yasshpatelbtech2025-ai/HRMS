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
}
