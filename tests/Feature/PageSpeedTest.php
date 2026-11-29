<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ComplianceTask;
use App\Models\Firm;
use App\Models\User;
use App\Support\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pages don't repeat the same lookups: what every page reads is read once, and slow syncs run in the background. */
class PageSpeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_menu_settings_and_the_firm_are_read_once_per_request(): void
    {
        Firm::query()->create(['establishment_name' => 'Test Firm']);
        $this->actingAs(User::factory()->create());
        $reads = ['menu' => 0, 'firm' => 0];
        DB::listen(function ($query) use (&$reads) {
            $reads['menu'] += str_contains($query->sql, '"app_settings"') || str_contains($query->sql, 'app-settings:menu') ? 1 : 0;
            $reads['firm'] += str_contains($query->sql, 'from "firms"') ? 1 : 0;
        });

        $this->get(route('employees.index'))->assertOk();
        $this->assertLessThanOrEqual(1, $reads['menu']);
        foreach (range(1, 5) as $i) {
            Firm::current();
        }
        $this->assertLessThanOrEqual(1 + 1, $reads['firm']);

        // Hiding a menu item, or saving the firm, is seen at once.
        Menu::hide(['documents.section']);
        $this->assertTrue(Menu::sectionHidden('documents'));
        Firm::current()->forceFill(['establishment_name' => 'Renamed Firm'])->save();
        $this->assertSame('Renamed Firm', Firm::current()->establishment_name);
    }

    public function test_the_dashboard_leaves_every_companys_compliance_sync_to_the_scheduler(): void
    {
        Company::factory()->count(3)->create();
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
        $this->assertSame(0, ComplianceTask::count());

        $this->artisan('schedule:list')->expectsOutputToContain('compliance-tasks-refresh')->assertSuccessful();
    }
}
