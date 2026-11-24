<?php

namespace Tests\Feature;

use App\Jobs\ReadQuery;
use App\Models\Query;
use App\Models\User;
use App\Services\Queries\QueryAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

/**
 * Query: users ask about the HRMS, Claude reads and asks multiple-choice questions, the director approves.
 * Claude itself is replaced by a fake here (QueryAssistant).
 */
class QueryTest extends TestCase
{
    use RefreshDatabase;

    private const ABOUT = ['section' => 'Compliance', 'sub_section' => 'Forms', 'option' => 'Form 16 - Muster Roll'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.anthropic.key' => 'test-key']);
    }

    /** Claude's readings, in turn. */
    private function claude(array ...$readings): void
    {
        $fake = Mockery::mock(QueryAssistant::class);
        $fake->shouldReceive('read')->andReturn(...array_map(fn ($r) => QueryAssistant::clean($r), $readings));
        $this->app->instance(QueryAssistant::class, $fake);
    }

    private function ask(User $user): Query
    {
        Queue::fake();
        $this->actingAs($user)->post(route('queries.store'), self::ABOUT + ['description' => 'Laxmi muster roll shows 1 to 31 but our cycle is 23 to 22'])
            ->assertRedirect();
        Queue::assertPushed(ReadQuery::class);

        return Query::latest('id')->first();
    }

    private function read(Query $query): void
    {
        app()->call([new ReadQuery($query), 'handle']);
    }

    public function test_a_user_asks_answers_claudes_questions_and_the_director_approves(): void
    {
        $user = User::factory()->user()->create(['name' => 'Saritha', 'permissions' => ['payroll.index' => 'none']]);
        $this->actingAs($user)->get(route('queries.index'))->assertOk()->assertSee('New query')->assertSee('Form 16 - Muster Roll', false);
        $this->get(route('dashboard'))->assertSee(route('queries.index'), false);

        $query = $this->ask($user);
        $this->assertSame(['thinking', 'Compliance › Forms › Form 16 - Muster Roll'], [$query->status, $query->location()]);
        $this->get(route('queries.show', $query))->assertOk()->assertSee('Claude is reading your query');
        $this->getJson(route('queries.state', $query))->assertJson(['status' => 'thinking', 'messages' => 1]);

        $this->claude(
            ['decision' => 'ask', 'questions' => [['question' => 'Which company?', 'options' => ['Laxmi Organic', 'Godrej', 'Other site', 'Other']], ['question' => 'Which month?', 'options' => ['October 2026', 'September 2026']]],
                'summary' => '', 'proposed_change' => '', 'category' => 'bug'],
            ['decision' => 'understood', 'questions' => [], 'summary' => 'Laxmi\'s Form 16 for October shows 1–31 Oct instead of its 23 Sep – 22 Oct pay cycle.',
                'proposed_change' => 'Make the muster rolls follow the company\'s pay cycle.', 'category' => 'bug'],
        );
        $this->read($query);
        $this->assertSame('needs_answer', $query->fresh()->status);
        $this->get(route('queries.show', $query))->assertOk()->assertSee('Which company?')->assertSee('Laxmi Organic')->assertSee('Other (type your answer)');

        // Each question needs an answer: an option, or their own words.
        $this->post(route('queries.answer', $query), ['answers' => [['choice' => 'Laxmi Organic']]])->assertSessionHasErrors('answers.1');
        Queue::fake();
        $this->post(route('queries.answer', $query), ['answers' => [['choice' => 'Laxmi Organic'], ['choice' => '__other', 'other' => 'Both Sep and Oct']]])->assertRedirect();
        Queue::assertPushed(ReadQuery::class);
        $this->assertSame([['question' => 'Which company?', 'answer' => 'Laxmi Organic'], ['question' => 'Which month?', 'answer' => 'Both Sep and Oct']], $query->messages()->reorder('id', 'desc')->first()->body['answers']);

        $this->read($query);
        $query->refresh();
        $this->assertSame(['awaiting_approval', 'bug'], [$query->status, $query->category]);
        $this->get(route('queries.show', $query))->assertSee('Understood:')->assertSee('23 Sep – 22 Oct pay cycle')->assertDontSee('Director: approve this query?');

        // Only the director approves.
        $this->post(route('queries.decide', $query), ['decision' => 'approved'])->assertForbidden();
        $director = User::factory()->create(['role' => 'director']);
        $this->actingAs($director)->get(route('queries.index'))->assertSee('All queries')->assertSee('Saritha');
        $this->get(route('queries.show', $query))->assertSee('Director: approve this query?');
        $this->post(route('queries.decide', $query), ['decision' => 'approved', 'note' => 'Go ahead'])->assertRedirect();
        $this->assertSame(['approved', $director->id, 'Go ahead'], [$query->fresh()->status, $query->fresh()->decided_by, $query->fresh()->note]);

        // The developer's list, and marking it done.
        $this->artisan('queries:todo')->expectsOutputToContain('Compliance › Forms › Form 16 - Muster Roll')->expectsOutputToContain('Make the muster rolls follow')->assertSuccessful();
        $this->artisan('queries:todo', ['--done' => $query->uuid, '--note' => 'Fixed'])->assertSuccessful();
        $this->assertSame('done', $query->fresh()->status);
        $this->actingAs($user)->get(route('queries.show', $query))->assertSee('Done. Fixed');
    }

    public function test_users_see_only_their_own_queries(): void
    {
        $query = $this->ask(User::factory()->user()->create());
        $other = User::factory()->user()->create();
        $this->actingAs($other)->get(route('queries.show', $query))->assertNotFound();
        $this->get(route('queries.index'))->assertSee('My queries')->assertDontSee('Laxmi muster roll');
        $this->post(route('queries.detail', $query), ['text' => 'more'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('queries.show', $query))->assertOk();
    }

    public function test_the_choices_must_come_from_the_lists(): void
    {
        $this->actingAs(User::factory()->user()->create())
            ->post(route('queries.store'), ['section' => 'Payroll', 'sub_section' => 'Forms', 'option' => 'Anything', 'description' => 'Something is wrong here'])
            ->assertSessionHasErrors('option');
        $this->assertSame(0, Query::count());
    }

    public function test_without_an_api_key_the_director_reads_it_and_errors_can_be_retried(): void
    {
        $user = User::factory()->user()->create();
        $query = $this->ask($user);
        config(['services.anthropic.key' => null]);
        $this->read($query);
        $this->assertSame('awaiting_approval', $query->fresh()->status);
        $this->get(route('queries.show', $query))->assertSee('Claude is not set up on this server yet');

        config(['services.anthropic.key' => 'test-key']);
        $query->refresh()->update(['status' => 'thinking']);
        $fake = Mockery::mock(QueryAssistant::class);
        $fake->shouldReceive('read')->andThrow(new \RuntimeException('Claude\'s answer could not be read.'));
        $this->app->instance(QueryAssistant::class, $fake);
        $this->read($query);
        $this->assertSame('error', $query->fresh()->status);
        Queue::fake();
        $this->actingAs($user)->post(route('queries.retry', $query))->assertRedirect();
        $this->assertSame('thinking', $query->fresh()->status);
        Queue::assertPushed(ReadQuery::class);
    }

    public function test_claudes_answer_is_kept_within_bounds(): void
    {
        $many = array_fill(0, 5, ['question' => 'Q?', 'options' => ['a', 'b', 'c', 'd', 'e']]);
        $clean = QueryAssistant::clean(['decision' => 'ask', 'questions' => $many, 'summary' => '', 'proposed_change' => '', 'category' => 'weird']);
        $this->assertCount(3, $clean['questions']);
        $this->assertCount(4, $clean['questions'][0]['options']);
        $this->assertSame('other', $clean['category']);
        // A question with one option can't be answered by choice; with none left it counts as understood.
        $this->assertSame('understood', QueryAssistant::clean(['decision' => 'ask', 'questions' => [['question' => 'Q?', 'options' => ['only']]], 'summary' => 's', 'proposed_change' => '', 'category' => 'bug'])['decision']);
        // After the last round it must settle.
        $this->assertSame('understood', QueryAssistant::clean(['decision' => 'ask', 'questions' => $many, 'summary' => 's', 'proposed_change' => '', 'category' => 'bug'], mustDecide: true)['decision']);
    }
}
