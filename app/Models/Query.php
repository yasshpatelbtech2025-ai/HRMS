<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A query about the HRMS: what it is about (section › sub-section › option), the user's words, the conversation
 * with Claude (questions and answers) and where it stands. See QueryController.
 */
#[Fillable(['user_id', 'section', 'sub_section', 'option', 'description', 'status', 'category', 'summary', 'proposed_change', 'note', 'decided_by', 'decided_at', 'done_at'])]
class Query extends Model
{
    use HasUuids;

    /** Status => label shown on the page. */
    public const STATUSES = [
        'thinking' => 'Claude is reading',
        'needs_answer' => 'Waiting for your answers',
        'awaiting_approval' => 'Waiting for director approval',
        'approved' => 'Approved – being worked on',
        'done' => 'Done',
        'rejected' => 'Not taken up',
        'error' => 'Could not be read',
    ];

    public const CATEGORIES = ['bug' => 'Something is wrong', 'change' => 'Change to how it works', 'new_feature' => 'New feature', 'data_correction' => 'Data to correct', 'how_to' => 'How to do something', 'other' => 'Other'];

    /** Questions Claude may ask before it has to settle on what it understood. */
    public const MAX_ROUNDS = 3;

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(QueryMessage::class)->orderBy('id');
    }

    /** The open questions from Claude, while they wait for answers. */
    public function openQuestions(): array
    {
        if ($this->status !== 'needs_answer') {
            return [];
        }
        $last = $this->messages->last();

        return $last && $last->role === 'assistant' ? ($last->body['questions'] ?? []) : [];
    }

    /** Rounds of questions Claude has asked so far. */
    public function rounds(): int
    {
        return $this->messages->where('role', 'assistant')->filter(fn ($m) => ($m->body['decision'] ?? '') === 'ask')->count();
    }

    public function location(): string
    {
        return "{$this->section} › {$this->sub_section} › {$this->option}";
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['thinking', 'needs_answer', 'awaiting_approval', 'error'], true);
    }
}
