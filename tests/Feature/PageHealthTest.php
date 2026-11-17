<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ComplianceTask;
use App\Models\Employee;
use App\Models\User;
use App\Services\Compliance\ComplianceTasks;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pages found broken by a crawl of the live site.
 */
class PageHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_to_do_and_dashboard_open_after_a_company_with_tasks_is_deleted(): void
    {
        $this->actingAs(User::factory()->create());
        $gone = Company::factory()->create();
        Employee::factory()->create(['company_id' => $gone->id]);
        app(ComplianceTasks::class)->sync($gone);
        $this->assertGreaterThan(0, ComplianceTask::where('company_id', $gone->id)->count());
        $gone->delete();

        $this->get(route('compliance.to-do'))->assertOk();
        $this->get(route('compliance.to-do', ['status' => 'all']))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_every_task_link_opens_a_form_that_exists(): void
    {
        $company = Company::factory()->create();
        foreach (array_keys(config('compliance.tasks')) as $type) {
            $link = ComplianceTasks::link(new ComplianceTask(['company_id' => $company->id, 'type' => $type, 'period' => '2026-10']));
            if ($link) {
                $route = Route::getRoutes()->match(\Illuminate\Http\Request::create($link));
                if ($route->getName() === 'compliance.forms.show') {
                    $form = $route->bind(\Illuminate\Http\Request::create($link))->parameter('form');
                    $this->assertTrue(collect(config('compliance.acts'))->contains(fn ($act) => isset($act['forms'][$form])), "Task $type links to missing form $form");
                }
            }
        }
    }

    public function test_activity_log_opens_with_a_company_picked_in_the_top_bar(): void
    {
        $this->actingAs(User::factory()->create());
        $company = Company::factory()->create();
        $this->withSession([CurrentCompany::SESSION_KEY => $company->uuid]);

        $this->get(route('configs.activity-log'))->assertOk();
        $this->get(route('configs.activity-log', ['company_id' => $company->id, 'page' => 2]))->assertOk();
    }
}
