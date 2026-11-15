<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LetterUuidTest extends TestCase
{
    use RefreshDatabase;

    /** A company value that is not a company id is never looked up (PostgreSQL would fail on it). */
    public function test_others_is_not_looked_up_as_a_company(): void
    {
        $this->actingAs(User::factory()->create());
        DB::enableQueryLog();
        $this->get(route('employees.letters', ['company' => 'others']))->assertOk()->assertSee('not in the HRMS');
        $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($q) => in_array('others', $q['bindings'], true)));
    }
}
