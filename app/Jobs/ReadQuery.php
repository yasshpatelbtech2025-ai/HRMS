<?php

namespace App\Jobs;

use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Query;
use App\Services\Queries\QueryAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Claude reads a query in the background (the page checks back every few seconds): its questions or its
 * understanding are added to the conversation and the status follows. A busy or unreachable API is tried
 * again; anything else leaves the query as "could not be read", with a Try again button.
 */
class ReadQuery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public int $timeout = 300;

    public function __construct(public Query $query) {}

    public function handle(QueryAssistant $assistant): void
    {
        $query = $this->query->fresh(['messages', 'user']);
        if (! $query || $query->status !== 'thinking') {
            return;
        }
        if (! QueryAssistant::configured()) {
            $this->fail($query, __('Claude is not set up on this server yet (no API key), so the director will read this query.'), 'awaiting_approval');

            return;
        }

        try {
            $reading = $assistant->read($query);
        } catch (AuthenticationException $e) {
            $this->fail($query, __('Claude could not be reached: the API key was refused. Tell the director.'));

            return;
        } catch (RateLimitException|APIConnectionException $e) {
            // Busy or unreachable: the queue tries again; the last try leaves it as an error (failed()).
            throw $e;
        } catch (APIStatusException $e) {
            if (($e->status ?? 0) >= 500) {
                throw $e;
            }
            Log::warning('Query reading refused by the API', ['query' => $query->id, 'error' => $e->getMessage()]);
            $this->fail($query, __('Claude could not read this query. Try again, or the director will read it.'));

            return;
        } catch (\RuntimeException $e) {
            $this->fail($query, $e->getMessage().' '.__('Try again, or the director will read it.'));

            return;
        }

        $query->messages()->create(['role' => 'assistant', 'body' => $reading]);
        $query->update($reading['decision'] === 'ask'
            ? ['status' => 'needs_answer']
            : ['status' => 'awaiting_approval', 'summary' => $reading['summary'], 'proposed_change' => $reading['proposed_change'], 'category' => $reading['category']]);
        $this->intimate($query);
    }

    public function failed(?Throwable $e): void
    {
        $query = $this->query->fresh();
        if ($query && $query->status === 'thinking') {
            $this->fail($query, __('Claude is busy or could not be reached. Try again in a few minutes.'));
        }
    }

    private function fail(Query $query, string $text, string $status = 'error'): void
    {
        $query->messages()->create(['role' => 'note', 'body' => ['text' => $text]]);
        $query->update(['status' => $status]);
        $this->intimate($query);
    }

    /** A query waiting for the director: email the director and the admins. */
    private function intimate(Query $query): void
    {
        if ($query->status !== 'awaiting_approval') {
            return;
        }
        $text = (string) ($query->summary ?: $query->description);
        \App\Support\Intimate::approvers(
            __('Query for approval: :title', ['title' => \Illuminate\Support\Str::limit($text, 80)]),
            [
                __(':user asked: :text', ['user' => $query->user?->name, 'text' => \Illuminate\Support\Str::limit($text, 400)]),
                __("It is waiting for the director's approval."),
            ],
            route('queries.show', $query), __('Open the query'),
        );
    }
}
