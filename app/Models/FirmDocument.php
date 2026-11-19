<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * One of the firm's own certificates or registrations (Firm › Firm documents).
 */
#[Fillable(['title', 'document_no', 'valid_until', 'path', 'original_name', 'mime_type', 'size', 'uploaded_by'])]
class FirmDocument extends Model
{
    use Auditable, HasUuids, Trashable;

    /** Titles offered when adding one. */
    public const TITLES = [
        'Certificate of Incorporation', 'PAN Card', 'TIN No', 'GST Certificate', 'PF Certificate', 'ESIC Certificate',
        'PT Certificate (PTEC) - Company', 'Shop and Establishment Certificate', 'Udyam Registration Certificate',
        'Labour Licence', 'Cancelled Cheque',
    ];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'size' => 'integer'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** When the record is finally removed (30 days after deletion), so is the file. */
    public function pruning(): void
    {
        Storage::disk(config('filesystems.employee_files'))->delete($this->path);
    }

    public function expired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->isPast() && ! $this->valid_until->isToday();
    }

    /** Expires within the next 30 days. */
    public function expiringSoon(): bool
    {
        return $this->valid_until !== null && ! $this->expired() && $this->valid_until->lte(today()->addDays(30));
    }
}
