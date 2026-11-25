<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    private function login(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_guests_cannot_see_companies(): void
    {
        $this->get(route('company.index'))->assertRedirect('/login');
        $this->post(route('company.store'), ['establishment_name' => 'X'])->assertRedirect('/login');
    }

    public function test_index_shows_tabs_columns_and_organization_size_from_employees(): void
    {
        $this->login();
        $company = Company::factory()->create(['establishment_name' => 'PI Industry', 'gst_no' => '08AAACT3910D1ZS', 'contract' => 'WWSS', 'pincode' => '313001']);
        Employee::factory()->count(4)->create(['company_id' => $company->id]);

        $this->get(route('company.index'))
            ->assertOk()
            ->assertSeeInOrder(['Company', 'Devices', 'ID Card Formats', 'Firm', 'Company List'])
            ->assertSeeInOrder(['Sl', 'Client Name', 'GST No', 'Organization size', 'Contract', 'Action'])
            ->assertSeeInOrder(['PI Industry', '08AAACT3910D1ZS', '4', 'WWSS'])
            ->assertDontSee('Connected company');
    }

    public function test_every_company_can_be_viewed_by_users_too(): void
    {
        $company = Company::factory()->create(['establishment_name' => 'PI Industry', 'gst_no' => '08AAACT3910D1ZS', 'contract' => 'WWSS', 'city' => 'Udaipur', 'pincode' => '313001']);
        $this->actingAs(User::factory()->user([$company])->create());

        $this->get(route('company.index'))->assertOk()
            ->assertSee("open-modal', 'view-company-{$company->uuid}'", false)
            ->assertSeeInOrder(['Client Name', 'PI Industry', 'GST No', '08AAACT3910D1ZS', 'Contract', 'WWSS', 'Address', 'Udaipur', 'Pincode', '313001']);
    }

    public function test_index_searches_case_insensitively_and_paginates(): void
    {
        $this->login();
        Company::factory()->create(['establishment_name' => 'Alpha Pharma']);
        Company::factory()->create(['establishment_name' => 'Beta Packaging']);

        $this->get(route('company.index', ['search' => 'alpha']))->assertSee('Alpha Pharma')->assertSee('Showing 1 to 1 of 1 entries');

        Company::factory()->count(10)->create();
        $this->get(route('company.index'))->assertSee('Showing 1 to 10 of 12 entries');
        $this->get(route('company.index', ['per_page' => 25]))->assertSee('Showing 1 to 12 of 12 entries');
    }

    public function test_company_can_be_created_with_gst_and_contract(): void
    {
        $this->login();

        $this->from(route('company.index'))->post(route('company.store'), [
            'establishment_name' => 'Child Works',
            'gst_no' => '24aaacd0097r1zd',
            'pt_no' => 'prc 0123 4567',
            'contract' => 'Direct',
            'state' => 'Gujarat',
            'district' => 'Bharuch',
            'taluka' => 'Ankleshwar',
        ])->assertRedirect(route('company.index'))->assertSessionHas('status');

        $this->assertDatabaseHas('companies', [
            'establishment_name' => 'Child Works', 'gst_no' => '24AAACD0097R1ZD', 'pt_no' => 'PRC01234567', 'contract' => 'Direct', 'parent_company_id' => null,
            'state' => 'Gujarat', 'district' => 'Bharuch', 'taluka' => 'Ankleshwar',
        ]);
    }

    public function test_new_location_values_are_offered_afterwards(): void
    {
        $this->login();
        Company::factory()->create(['district' => 'Kachchh', 'taluka' => 'Gandhidham']);

        $this->get(route('company.index'))->assertSee('<option value="Kachchh">', false)->assertSee('<option value="Gandhidham">', false);
    }

    public function test_name_is_required_and_gst_must_look_right(): void
    {
        $this->login();

        $this->post(route('company.store'), ['establishment_name' => '', 'gst_no' => '24AAACD'])
            ->assertSessionHasErrors(['establishment_name' => 'Please fill in the client name.', 'gst_no']);
        $this->post(route('company.store'), ['establishment_name' => 'X', 'pt_no' => 'PT#12'])->assertSessionHasErrors(['pt_no' => 'The PT No can only have letters, digits, "/" and "-" (no other symbols).']);
        $this->get(route('company.index'))->assertSee('name="pt_no"', false);

        $company = Company::factory()->create();
        $this->put(route('company.update', $company), ['establishment_name' => 'Renamed', 'parent_company_id' => $company->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'establishment_name' => 'Renamed', 'parent_company_id' => null]);
    }

    public function test_failed_validation_reopens_the_modal_that_was_submitted(): void
    {
        $this->login();
        $company = Company::factory()->create();
        $modal = 'edit-company-'.$company->uuid;

        $this->from(route('company.index'))->followingRedirects()
            ->put(route('company.update', $company), ['_modal' => $modal, 'establishment_name' => ''])
            ->assertSee('Please fill in the client name.');
    }

    public function test_company_cannot_be_deleted_while_it_has_connected_companies_or_employees(): void
    {
        $this->login();
        $parent = Company::factory()->create();
        $child = Company::factory()->create(['parent_company_id' => $parent->id]);
        $staffed = Company::factory()->create();
        Employee::factory()->create(['company_id' => $staffed->id]);

        $this->delete(route('company.destroy', $parent))->assertSessionHas('error');
        $this->delete(route('company.destroy', $staffed))->assertSessionHas('error');
        $this->assertNotSoftDeleted($parent);
        $this->assertNotSoftDeleted($staffed);

        $this->delete(route('company.destroy', $child))->assertSessionHas('status');
        $this->assertSoftDeleted($child);
    }

    public function test_export_downloads_filtered_csv(): void
    {
        $this->login();
        Company::factory()->create(['establishment_name' => 'Alpha Pharma']);
        Company::factory()->create(['establishment_name' => 'Beta Packaging']);

        $csv = $this->get(route('company.export', ['search' => 'alpha']))->assertOk()->streamedContent();

        $this->assertStringContainsString('Alpha Pharma', $csv);
        $this->assertStringNotContainsString('Beta Packaging', $csv);
    }
    public function test_a_new_client_is_given_to_the_team_members_ticked(): void
    {
        $this->login();
        $old = Company::factory()->create(['establishment_name' => 'Old Client']);
        $kinjal = User::factory()->user([$old])->create(['name' => 'Kinjal Rohit']);
        $nehal = User::factory()->user([])->create(['name' => 'Nehal']);

        $this->get(route('company.index'))->assertOk()->assertSeeInOrder(['Add company', 'Team access', 'Kinjal Rohit', 'Nehal']);
        $this->from(route('company.index'))->post(route('company.store'), [
            '_modal' => 'create-company', 'establishment_name' => 'New Client', 'state' => 'Gujarat',
            'team_shown' => 1, 'team' => [$kinjal->id],
        ])->assertSessionHas('status');
        $new = Company::where('establishment_name', 'New Client')->sole();
        $this->assertEqualsCanonicalizing([$old->id, $new->id], $kinjal->companies()->pluck('companies.id')->all());
        $this->assertSame([], $nehal->companies()->pluck('companies.id')->all());

        // Editing: Nehal is given it and Kinjal's tick is taken off; her other company stays.
        $this->put(route('company.update', $new), ['_modal' => 'x', 'establishment_name' => 'New Client', 'state' => 'Gujarat', 'team_shown' => 1, 'team' => [$nehal->id]])->assertSessionHas('status');
        $this->assertSame([$old->id], $kinjal->companies()->pluck('companies.id')->all());
        $this->assertSame([$new->id], $nehal->companies()->pluck('companies.id')->all());

        // A team member can't give access.
        $this->actingAs($nehal)->put(route('company.update', $new), ['establishment_name' => 'New Client', 'state' => 'Gujarat', 'team_shown' => 1, 'team' => [$kinjal->id]]);
        $this->assertSame([$old->id], \Illuminate\Support\Facades\DB::table('company_user')->where('user_id', $kinjal->id)->pluck('company_id')->map(fn ($id) => (int) $id)->all());
    }
}
