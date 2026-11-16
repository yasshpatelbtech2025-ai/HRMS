<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuSettingTest extends TestCase
{
    use RefreshDatabase;

    /** Every menu item ticked except the ones given. */
    private function shownExcept(array $hide): array
    {
        $shown = [];
        foreach (\App\Support\Menu::items() as $section => $item) {
            $shown[] = "{$section}.section";
            array_push($shown, ...array_keys($item['tabs']));
        }

        return array_values(array_diff($shown, $hide));
    }

    public function test_admin_hides_sections_and_pages_from_the_menu_and_puts_them_back(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->get(route('configs.menu'))->assertOk()->assertSee('Save menu')->assertSee('always shown');

        $this->get('/dashboard')->assertSee(route('finance.index'), false)->assertSee('Smart attendance');

        $this->put(route('configs.menu.update'), ['show' => $this->shownExcept(['finance.section', 'attendance.smart', 'configs.section', 'configs.menu'])])
            ->assertSessionHas('status');

        $page = $this->get('/dashboard')->assertOk();
        $page->assertDontSee(route('finance.index'), false)->assertDontSee('Smart attendance')->assertSee('Monthly attendance');
        // Settings cannot be hidden.
        $page->assertSee(route('configs.menu'), false);
        // Hidden from the menu only: the page still opens.
        $this->get(route('finance.index'))->assertOk();

        // A user sees the same menu.
        $this->actingAs(User::factory()->user()->create())->get('/dashboard')->assertDontSee('Smart attendance');

        $this->actingAs($admin)->put(route('configs.menu.update'), ['show' => $this->shownExcept([])]);
        $this->get('/dashboard')->assertSee('Smart attendance')->assertSee(route('finance.index'), false);
    }

    public function test_a_section_with_every_page_hidden_leaves_the_menu(): void
    {
        $this->actingAs(User::factory()->create());
        $this->put(route('configs.menu.update'), ['show' => $this->shownExcept(array_map(fn ($k) => $k === '' ? 'reports.index' : "reports.{$k}", array_keys(config('navigation.reports'))))]);

        $this->get('/dashboard')->assertDontSee('aria-controls="nav-reports"', false)->assertSee('aria-controls="nav-payroll"', false);
    }

    public function test_users_cannot_change_the_menu(): void
    {
        $this->actingAs(User::factory()->user()->create());
        $this->get(route('configs.menu'))->assertForbidden();
        $this->put(route('configs.menu.update'), ['show' => []])->assertForbidden();
    }
}
