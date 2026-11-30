<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Interview › Interview: the interview call letter, every detail typed in, printed on A4; nothing saved. */
class InterviewLetterTest extends TestCase
{
    use RefreshDatabase;

    private function details(array $changes = []): array
    {
        return $changes + [
            'title' => 'Mr.', 'name' => 'Virendrasinh Raj', 'applied_with' => 'UPL -12, Dahej', 'date' => '2026-11-30', 'time' => '10:30',
            'venue' => 'United Phosphorus Ltd. Unit No. 12, GIDC-III, Bharuch', 'contact' => 'Ms. Devanshi', 'consultancy' => 'Srympex Staffing Pvt. Ltd.', 'signed' => 'Team Recruitment',
        ];
    }

    public function test_the_letter_is_filled_in_and_printed_as_the_firms(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('interview.index'))->assertOk()
            ->assertSeeInOrder(['Interview call letter', 'Candidate name', 'Application with (company and site)', 'Date of interview', 'Venue', 'Contact person', 'Open letter'])
            ->assertSee('Team Recruitment');

        $this->post(route('interview.letter'), $this->details())->assertOk()
            ->assertSee('<body class="lh">', false)->assertSee('images/srympex-letterhead.png')
            ->assertSeeInOrder(['INTERVIEW CALL LETTER', 'Dear Mr. Virendrasinh Raj,', 'With reference to your application with UPL -12, Dahej kindly attend for interview',
                'Date of Interview', '30.11.2026 (Monday)', 'Time of Interview', '10.30 AM', 'Venue', 'United Phosphorus', 'Contact Person', 'Ms. Devanshi',
                'Consultancy Name', 'Srympex Staffing Pvt. Ltd.', 'With warm regards,', 'Team Recruitment']);
        // Plain paper, without a contact person.
        $this->post(route('interview.letter'), $this->details(['paper' => 'plain', 'contact' => '', 'time' => '14:00']))->assertOk()
            ->assertSee('<body class="">', false)->assertSee('02.00 PM')->assertDontSee('Contact Person');
        // What the letter needs.
        $this->post(route('interview.letter'), $this->details(['name' => '', 'date' => 'soon']))->assertSessionHasErrors(['name', 'date']);
    }

    public function test_it_has_its_own_section_and_users_need_access(): void
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->assertSee(route('interview.index'), false);
        $this->actingAs(User::factory()->user()->create())->get(route('interview.index'))->assertForbidden();
    }
}
