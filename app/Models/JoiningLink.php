<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The public joining form link (Employee › New joiners). Only the latest
 * one works; a new link replaces it.
 */
#[Fillable(['token', 'created_by'])]
class JoiningLink extends Model
{
    public static function current(): ?self
    {
        return static::latest('id')->first();
    }

    public static function isValid(string $token): bool
    {
        $current = static::current();

        return $current !== null && hash_equals($current->token, $token);
    }

    public static function renew(?int $userId): self
    {
        static::query()->delete();

        return static::create(['token' => Str::random(40), 'created_by' => $userId]);
    }
}
