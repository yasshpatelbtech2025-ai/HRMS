<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A company's salary structure sheet as uploaded (Payroll › Salary Structure). */
#[Fillable(['company_id', 'file_name', 'path', 'employees_updated', 'elements', 'notes', 'uploaded_by'])]
class SalaryStructureUpload extends Model
{
    use BelongsToCompany, HasUuids;

    protected function casts(): array
    {
        return ['elements' => 'array', 'notes' => 'array'];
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
