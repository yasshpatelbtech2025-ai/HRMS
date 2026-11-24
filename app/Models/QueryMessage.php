<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step of a query's conversation. body by role:
 *  - user: {text} (the description or more detail) or {answers: [{question, answer}]}
 *  - assistant: Claude's reading, {decision: ask|understood, questions: [{question, options}], summary, proposed_change, category}
 *  - note: {text} (approved, rejected, done… by the director)
 */
#[Fillable(['query_id', 'user_id', 'role', 'body'])]
class QueryMessage extends Model
{
    protected function casts(): array
    {
        return ['body' => 'array'];
    }

    public function thread(): BelongsTo
    {
        return $this->belongsTo(Query::class, 'query_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
