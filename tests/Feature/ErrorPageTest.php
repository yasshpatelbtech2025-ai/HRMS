<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Error pages say what went wrong and why (App\Support\ErrorExplanation).
 */
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->group(function () {
            Route::get('/test-errors/in-use', function () {
                $pdo = new \PDOException('SQLSTATE[23001]: Restrict violation: 7 ERROR:  update or delete on table "payslips" violates RESTRICT setting of foreign key constraint "x" on table "bank_payment_lines"');
                $pdo->errorInfo = ['23001', 7, 'restrict'];
                throw new QueryException('pgsql', 'delete from "payslips"', [], $pdo);
            })->name('payroll.generate-test');
            Route::get('/test-errors/plain', fn () => throw new \RuntimeException('Something exploded in the code'));
            Route::get('/test-errors/denied', fn () => abort(403, 'This page is not for your login.'));
        });
    }

    public function test_an_error_page_says_what_went_wrong_and_why(): void
    {
        $this->actingAs(User::factory()->create()); // an admin
        $this->get('/test-errors/in-use')->assertStatus(500)
            ->assertSee('This record is still in use')
            ->assertSee('a Bank Transfer file (Finance › Bank Transfer) still refers to it')
            ->assertSee('While: Payroll › Generate Test')
            ->assertSee('Technical details (for admins)')
            ->assertSee('Reference ');

        // A user sees the plain reason, not the technical message.
        $this->actingAs(User::factory()->user([])->create());
        $this->get('/test-errors/plain')->assertStatus(500)
            ->assertSee('Something went wrong')->assertSee('It has been logged with the reference below.')
            ->assertDontSee('Something exploded in the code')->assertDontSee('Technical details');
    }

    public function test_a_refused_page_says_why(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/test-errors/denied')->assertForbidden()->assertSee('Why')->assertSee('This page is not for your login.');
    }
}
