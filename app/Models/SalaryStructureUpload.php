<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's salary structure sheet as uploaded (Payroll › Salary Structure),
 * with the salaries as they were before it (salaries_before), which deleting the
 * upload puts back.
 */
#[Fillable(['company_id', 'file_name', 'path', 'employees_updated', 'elements', 'notes', 'salaries_before', 'uploaded_by'])]
class SalaryStructureUpload extends Model
{
    use BelongsToCompany, HasUuids;

    protected function casts(): array
    {
        return ['elements' => 'array', 'notes' => 'array', 'salaries_before' => 'array'];
    }

    /** Uploads from before the salaries were kept cannot be undone. */
    public function canUndo(): bool
    {
        return is_array($this->salaries_before) && isset($this->salaries_before['employees']);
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
}
