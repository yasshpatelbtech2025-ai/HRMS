<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\Trashable;
use App\Support\Resumes\ResumeParser;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * A candidate's resume (Recruitment › Resume): the file, kept private and opened through the app, and the
 * details read from it (App\Support\Resumes\ResumeImport), which can be corrected by hand. Recruitment is
 * the firm's own, so a resume belongs to no company; the demo login sees only the ones it added.
 */
#[Fillable([
    'name', 'phone', 'alternate_phone', 'email', 'date_of_birth', 'gender', 'marital_status', 'languages', 'address', 'city', 'state',
    'pincode', 'applied_for', 'qualification', 'qualification_level', 'education', 'experience_years', 'current_company', 'designation',
    'experience', 'skills', 'objective', 'hobbies', 'details', 'notes', 'current_ctc', 'expected_ctc', 'notice_period', 'resume_link',
])]
class Resume extends Model
{
    use Auditable, HasUuids, Trashable;

    /** How well the file was read. */
    public const STATUSES = ['read' => 'Read', 'check' => 'Check the details', 'unreadable' => 'Not read'];

    public const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'doc' => 'application/msword',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    /** All the text of the file: searched, shown on request, not logged. */
    protected $hidden = ['text'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'education' => 'array',
            'experience' => 'array',
            'details' => 'array',
            'sections' => 'array',
            'experience_years' => 'float', 'current_ctc' => 'float', 'expected_ctc' => 'float',
            'size' => 'integer',
        ];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** A link only opens a resume its viewer may see (the demo login: the ones it added). */
    public function resolveRouteBinding($value, $field = null)
    {
        return static::query()->visibleTo(auth()->user())->where($field ?? $this->getRouteKeyName(), $value)->firstOrFail();
    }

    /** JSON with Gujarati, Hindi and the like written as they are, so they can be searched. */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * The demo login sees only the resumes it added (made up); every other login sees all but those.
     */
    public function scopeVisibleTo(Builder $query, ?User $user): void
    {
        if ($user?->is_demo) {
            $query->where('uploaded_by', $user->getKey());

            return;
        }
        $query->where(fn (Builder $q) => $q->whereNull('uploaded_by')
            ->orWhereNotIn('uploaded_by', User::query()->where('is_demo', true)->select('id')));
    }

    /** When the record is finally removed (30 days after deletion), so is the file. */
    public function pruning(): void
    {
        if ($this->path) {
            Storage::disk(config('filesystems.employee_files'))->delete($this->path);
        }
    }

    /** Whether a resume file was added (a candidate from the Candidates sheet may have none, or only a link). */
    public function hasFile(): bool
    {
        return filled($this->path);
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    /** @return list<string> */
    public function skillList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->skills) ?: []), fn ($s) => $s !== ''));
    }

    public function levelLabel(): ?string
    {
        return ResumeParser::LEVELS[$this->qualification_level][0] ?? null;
    }

    /** The name for the file when it is downloaded. */
    public function downloadName(): string
    {
        return (Str::slug($this->name ?: pathinfo($this->original_name, PATHINFO_FILENAME)) ?: 'resume').'-resume.'.$this->file_type;
    }

    /** PDFs and photos open in the browser; Word files are downloaded. */
    public function opensInBrowser(): bool
    {
        return $this->hasFile() && in_array($this->file_type, ['pdf', 'jpg', 'png'], true);
    }

    /**
     * Other resumes with the same phone or email: the same person sent again, most likely.
     *
     * @return Collection<int, self>
     */
    public function sameCandidate(?User $viewer): Collection
    {
        if (! $this->phone && ! $this->email) {
            return collect();
        }

        return static::query()->visibleTo($viewer)->whereKeyNot($this->getKey())
            ->where(fn (Builder $q) => $q->when($this->phone, fn ($w) => $w->orWhere('phone', $this->phone)->orWhere('alternate_phone', $this->phone))
                ->when($this->email, fn ($w) => $w->orWhere('email', $this->email)))
            ->latest()->limit(10)->get(['id', 'uuid', 'name', 'created_at']);
    }
}
