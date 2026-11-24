<?php

namespace App\Console\Commands;

use App\Models\Query;
use Illuminate\Console\Command;

/**
 * The developer's to-do from the Query section: the queries the director approved, each with the whole
 * conversation; and, with --done, marking one done with a note the user sees.
 *
 *   php artisan queries:todo
 *   php artisan queries:todo --done=<uuid> --note="Fixed: Form 16 follows the pay cycle."
 */
class QueryTodo extends Command
{
    protected $signature = 'queries:todo {--done= : Mark this query (uuid) done} {--note= : Note for the user when marking done} {--all : Also list queries waiting for approval}';

    protected $description = 'List the approved queries to work on, or mark one done';

    public function handle(): int
    {
        if ($uuid = $this->option('done')) {
            $query = Query::where('uuid', $uuid)->first();
            if (! $query || $query->status !== 'approved') {
                $this->error('No approved query with that id.');

                return self::FAILURE;
            }
            $note = trim((string) $this->option('note'));
            $query->update(['status' => 'done', 'done_at' => now(), 'note' => $note ?: $query->note]);
            $query->messages()->create(['role' => 'note', 'body' => ['text' => trim('Done. '.$note)]]);
            $this->info("Marked done: {$query->location()}");

            return self::SUCCESS;
        }

        $queries = Query::with(['messages', 'user', 'decider'])
            ->whereIn('status', $this->option('all') ? ['approved', 'awaiting_approval'] : ['approved'])->orderBy('decided_at')->orderBy('id')->get();
        if ($queries->isEmpty()) {
            $this->line('Nothing approved to work on.');

            return self::SUCCESS;
        }
        foreach ($queries as $q) {
            $this->line(str_repeat('=', 80));
            $this->line("{$q->uuid}  [{$q->status}]  {$q->location()}");
            $this->line("Asked by {$q->user?->name} on {$q->created_at->timezone('Asia/Kolkata')->format('d M Y H:i')}"
                .($q->decided_at ? "; approved by {$q->decider?->name} on {$q->decided_at->timezone('Asia/Kolkata')->format('d M Y H:i')}" : ''));
            if ($q->note) {
                $this->line("Director's note: {$q->note}");
            }
            foreach ($q->messages as $m) {
                $this->line('');
                $this->line(match ($m->role) {
                    'user' => isset($m->body['answers'])
                        ? "ANSWERS:\n".collect($m->body['answers'])->map(fn ($a) => "  Q: {$a['question']}\n  A: {$a['answer']}")->implode("\n")
                        : "USER: {$m->body['text']}",
                    'assistant' => ($m->body['decision'] ?? '') === 'ask'
                        ? "CLAUDE ASKED:\n".collect($m->body['questions'] ?? [])->map(fn ($x) => '  - '.$x['question'].' ['.implode(' / ', $x['options']).']')->implode("\n")
                        : "CLAUDE UNDERSTOOD ({$m->body['category']}):\n  {$m->body['summary']}\n  Change: {$m->body['proposed_change']}",
                    default => "NOTE: {$m->body['text']}",
                });
            }
        }

        return self::SUCCESS;
    }
}
