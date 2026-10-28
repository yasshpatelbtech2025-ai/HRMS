<?php

namespace App\Models;

use App\Actions\SaveEmployee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A new employee's own details, sent from the public joining form. Pending
 * until HR adds them as an employee (Employee › New joiners).
 */
class JoiningForm extends Model
{
    use HasUuids;

    protected $guarded = ['id', 'uuid'];

    protected function casts(): array
    {
        return [
            // Aadhar, PAN and bank numbers are in here, so all of it is encrypted at rest.
            'data' => 'encrypted:array',
            'files' => 'array',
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

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopePending(Builder $query): void
    {
        $query->whereNull('employee_id');
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->data['middle_name'] ?? null, $this->last_name])));
    }

    public function directory(): string
    {
        return "joining/{$this->uuid}";
    }

    /**
     * The files the employee sent, as SaveEmployee takes them (field => stored path).
     *
     * @return array<string, string>
     */
    public function storedFiles(): array
    {
        return array_intersect_key($this->files ?? [], SaveEmployee::FILES);
    }

    /** Once added as an employee, their copies of the files are no longer needed. */
    public function markAdded(Employee $employee): void
    {
        $this->deleteFiles();
        $this->update(['employee_id' => $employee->id, 'files' => []]);
    }

    public function deleteFiles(): void
    {
        Storage::disk(config('filesystems.employee_files'))->deleteDirectory($this->directory());
    }
}
