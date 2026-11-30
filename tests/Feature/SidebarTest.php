<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_sidebar_items_in_order_and_stat_cards(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard');

        $response->assertOk()->assertSeeInOrder([
            'Dashboard', 'Company', 'Attendance', 'Employee', 'Compliance',
            'Documents', 'Payroll', 'Reports', 'Settings',
        ]);
        $response->assertSee('Total employee')->assertSee('Today presents')
            ->assertSee('Today absents')->assertSee('Today leave');
    }

    public function test_every_section_tab_loads_and_shows_its_sibling_tabs(): void
    {
        // The director has every page but Company › Office computer, which is for admins and users.
        $director = User::factory()->create();
        $director->forceFill(['role' => 'director'])->save();
        $admin = User::factory()->create();

        foreach (config('navigation') as $section => $tabs) {
            foreach (array_keys($tabs) as $key) {
                $route = $section.'.'.($key === '' ? 'index' : $key);
                $user = \App\Support\PageAccess::adminMay($director, $route) ? $director : $admin;
                $response = $this->actingAs($user)->get(route($route))->assertOk();

                $visible = array_values(array_filter($tabs, fn ($k) => \App\Support\PageAccess::adminMay($user, $section.'.'.($k === '' ? 'index' : $k)), ARRAY_FILTER_USE_KEY));
                if (count($visible) > 1) {
                    $response->assertSeeInOrder($visible);
                }
            }
        }
    }

    public function test_the_sections_are_red_and_their_pages_grey(): void
    {
        $html = $this->actingAs(User::factory()->create())->get(route('payroll.index'))->assertOk()->getContent();
        // A section not open (Employees) and the open one (Payroll) in red; the open section's pages stay grey.
        $this->assertMatchesRegularExpression('~text-srympex hover:bg-sunken[^"]*"[^>]*>\s*<x?[^>]*>?.*?Employees~s', $html);
        $this->assertStringContainsString('font-semibold text-srympex', $html);
        $this->assertMatchesRegularExpression('~text-ink-2 hover:bg-sunken hover:text-ink[^"]*"[^>]*>\s*'.preg_quote(__('Manage Employee Salary'), '~').'~', $html);
    }

    public function test_section_pages_require_login(): void
    {
        $this->get('/company')->assertRedirect('/login');
        $this->get('/payroll/loans')->assertRedirect('/login');
    }
}
