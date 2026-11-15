<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One login's day at the office: first sign-in, last sign-out or activity. */
class OfficeAttendance extends Model
{
    protected $fillable = ['user_id', 'date', 'signed_in_at', 'last_seen_at', 'signed_out'];

    protected function casts(): array
    {
        return ['date' => 'date', 'signed_in_at' => 'datetime', 'last_seen_at' => 'datetime', 'signed_out' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
