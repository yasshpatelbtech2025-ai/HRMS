<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalaryCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_calculator_page_has_the_five_calculators(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('payroll.index'))->assertSee(route('payroll.calculator'), false);
        $this->get(route('payroll.calculator'))->assertOk()
            ->assertSee('Salary Calculator')
            ->assertSeeInOrder(['Only gross', 'Only net payable', 'Excluding bonus', 'Excluding leave', 'Excluding leave'], false)
            ->assertSee('amount: 40000, basicPercent: 50', false);
    }
}
