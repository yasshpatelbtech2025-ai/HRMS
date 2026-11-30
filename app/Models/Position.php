<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\Trashable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'name', 'details', 'minimum_wage', 'skill_category', 'is_active'])]
class Position extends Model
{
    use Auditable, BelongsToCompany, HasFactory, HasUuids, Trashable;

    /** Skill categories under the Minimum Wages Act, as the TOESL wages sheet shows them. */
    public const SKILLS = ['HSK' => 'Highly skilled', 'SK' => 'Skilled', 'SSK' => 'Semi-skilled', 'USK' => 'Unskilled'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'minimum_wage' => 'decimal:2'];
    }

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }
}
