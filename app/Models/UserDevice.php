<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A login's office computer (App\Support\OfficeComputer). */
class UserDevice extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'name', 'approved_by', 'last_used_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
