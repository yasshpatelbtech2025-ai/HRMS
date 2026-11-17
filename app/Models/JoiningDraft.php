<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A joining form saved part-way: what the new employee has filled in and attached so far,
 * for their browser only (the joining_draft cookie). Sending the form uses it and removes it;
 * one not touched for 30 days is removed with its files (model:prune, daily).
 */
class JoiningDraft extends Model
{
    use HasUuids, Prunable;

    public const COOKIE = 'joining_draft';

    /** Days the browser keeps the cookie, and the draft is kept. */
    public const DAYS = 30;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            // Aadhar, PAN and bank numbers may be in here, as on the joining form.
            'data' => 'encrypted:array',
            'files' => 'array',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** This browser's draft, if it has one. */
    public static function fromRequest(Request $request): ?self
    {
        $uuid = $request->cookie(self::COOKIE);

        return is_string($uuid) && Str::isUuid($uuid) ? self::where('uuid', $uuid)->first() : null;
    }

    public function directory(): string
    {
        return "joining-drafts/{$this->uuid}";
    }

    /**
     * The files saved so far, as SaveEmployee takes them (field => stored path).
     *
     * @return array<string, string>
     */
    public function storedFiles(): array
    {
        return collect($this->files ?? [])->map(fn ($file) => $file['path'] ?? null)->filter()->all();
    }

    /** @return array<string, string> field => the file's name as attached */
    public function fileNames(): array
    {
        return collect($this->files ?? [])->map(fn ($file) => $file['name'] ?? __('saved'))->all();
    }

    public function deleteWithFiles(): void
    {
        Storage::disk(config('filesystems.employee_files'))->deleteDirectory($this->directory());
        $this->delete();
    }

    public function prunable(): Builder
    {
        return static::where('updated_at', '<', now()->subDays(self::DAYS));
    }

    protected function pruning(): void
    {
        Storage::disk(config('filesystems.employee_files'))->deleteDirectory($this->directory());
    }
}
