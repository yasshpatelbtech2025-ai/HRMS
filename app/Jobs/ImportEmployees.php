<?php

namespace App\Jobs;

use App\Actions\SaveEmployee;
use App\Http\Requests\EmployeeRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeImportRun;
use App\Models\Position;
use App\Models\User;
use App\Support\Activity;
use App\Support\CompanyAccess;
use App\Support\EmployeeImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Adds every row of an uploaded employee sheet to its company, in the
 * background (a large sheet is many queries per row). Nothing is saved
 * unless every row is valid; the outcome is recorded on the import run.
 */
class ImportEmployees implements ShouldQueue
{
    use Queueable;

    /** A half-imported sheet is never retried blindly. */
    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public EmployeeImportRun $run) {}

    public function handle(SaveEmployee $save): void
    {
        $run = $this->run;
        $run->update(['status' => 'running']);
        $disk = Storage::disk(config('filesystems.employee_files'));
        $local = \App\Support\TempFile::path('import');

        // Act as the person who uploaded it: company access and the activity log apply as usual.
        $previous = Auth::hasUser() ? Auth::user() : null;
        $uploader = $run->user_id ? User::find($run->user_id) : null;
        $uploader ? Auth::setUser($uploader) : null;
        CompanyAccess::forget();

        try {
            file_put_contents($local, $disk->get($run->path));
            $import = new EmployeeImport($run->company);
            $rows = $import->read($local, str_ends_with(strtolower($run->original_name), '.csv') ? 'csv' : 'xlsx');

            if ($rows === []) {
                $run->update(['status' => 'invalid', 'errors' => [__('The file has no employee rows under the headings.')], 'finished_at' => now()]);

                return;
            }

            if ($errors = $this->invalidRows($rows)) {
                $run->update(['status' => 'invalid', 'errors' => $errors, 'finished_at' => now()]);

                return;
            }

            DB::transaction(function () use ($rows, $save, $run) {
                foreach ($rows as $data) {
                    $save(new Employee, $this->withIds($data, $run->company_id));
                }
            });
            $run->update(['status' => 'done', 'imported' => count($rows), 'errors' => $import->notes ?: null, 'finished_at' => now()]);
            Activity::record('bulk', $run, __('Imported :count employee(s) from :file', ['count' => count($rows), 'file' => $run->original_name]));
        } finally {
            @unlink($local);
            $disk->delete($run->path);
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
            CompanyAccess::forget();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->run->update(['status' => 'failed', 'errors' => [__('The import stopped unexpectedly. Nothing was saved; please upload the file again.')], 'finished_at' => now()]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows  by sheet row number
     * @return list<string>
     */
    private function invalidRows(array $rows): array
    {
        $errors = [];
        $codes = [];
        // Deleted employees keep their EMP code until restored or removed for good, so say so rather than "used for someone else".
        $companyId = collect($rows)->first()['company_id'] ?? null;
        $deleted = \App\Models\Employee::onlyTrashed()->withoutGlobalScopes()->whereNotNull('deleted_at')->where('company_id', $companyId)
            ->whereIn('employee_code', collect($rows)->pluck('employee_code')->filter()->all())->get()->keyBy('employee_code');
        // EMP codes run across all clients (SS1827 is one person), so a code another client's employee has is refused too,
        // unless it is the same person (same Aadhaar) or they were transferred out.
        $wanted = collect($rows)->pluck('employee_code')->filter()->map(fn ($c) => mb_strtolower(trim((string) $c)))->unique()->values();
        $elsewhere = $wanted->isEmpty() ? collect() : \App\Models\Employee::withoutGlobalScopes()->with(['company' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereNull('deleted_at')->whereNull('transferred_to_id')->where('company_id', '!=', $companyId)
            ->whereIn(DB::raw('lower(trim(employee_code))'), $wanted->all())->get()->groupBy(fn ($e) => mb_strtolower(trim($e->employee_code)));
        $digits = fn ($v) => preg_replace('/\D/', '', (string) $v);

        foreach ($rows as $number => $data) {
            $request = (new EmployeeRequest)->merge($data);
            $rules = array_merge($request->rules(), [
                // Scans can't come in a sheet: they are added on each employee later.
                ...array_fill_keys(array_keys(SaveEmployee::FILES), ['nullable']),
                // A sheet often has no email of the employee's own (see EmployeeImport::read()).
                'email' => ['nullable', 'email', 'max:255'],
                'employee_code' => ['nullable', 'string', 'max:20',
                    Rule::unique('employees', 'employee_code')->where('company_id', $data['company_id'])],
                'separation_date' => ['nullable', 'date', 'after_or_equal:date_of_joining'],
                'designation' => ['nullable', 'string', 'max:255'],
                // TEMPORARY (asked 29 Oct 2026): nominee details optional in imports. Remove these two lines to require them again.
                'nominee_name' => ['nullable', 'string', 'max:255'],
                'nominee_relationship' => ['nullable', 'string', 'max:50'],
                'department' => ['nullable', 'string', 'max:255'],
            ]);
            $validator = Validator::make($data, $rules, [], $request->attributes() + ['employee_code' => 'EMP code', 'separation_date' => 'DOL'])->after($request->after());
            $messages = $validator->errors()->all();
            if ($gone = $deleted->get($data['employee_code'] ?? '')) {
                $messages = array_values(array_diff($messages, $validator->errors()->get('employee_code')));
                $messages[] = __('EMP code :code belongs to :name, who was deleted on :date and is in Settings › Recently deleted. An admin can restore them there, or remove them for good and then upload this file again.', ['code' => $gone->employee_code, 'name' => $gone->full_name, 'date' => $gone->deleted_at->format('d-m-Y')]);
            }

            $key = mb_strtolower(trim((string) ($data['employee_code'] ?? '')));
            $other = $key === '' ? null : $elsewhere->get($key, collect())
                ->first(fn ($e) => $digits($e->aadhar_card_no) === '' || $digits($e->aadhar_card_no) !== $digits($data['aadhar_card_no'] ?? null));
            if ($other) {
                $messages[] = __('EMP code :code is already used for :name at :company.', ['code' => $other->employee_code, 'name' => $other->full_name, 'company' => $other->company?->establishment_name]);
            }

            if (filled($data['employee_code']) && in_array($data['employee_code'], $codes, true)) {
                $messages[] = __('The EMP code is used on an earlier row of this file.');
            }
            $codes[] = $data['employee_code'];

            if ($messages) {
                $errors[] = __('Row :row: :errors', ['row' => $number, 'errors' => implode(' ', $messages)]);
            }
        }

        return $errors;
    }

    /**
     * The designation and department named on the row, as ids; ones this
     * company doesn't have yet are added.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withIds(array $data, int $companyId): array
    {
        $find = fn ($query, string $name) => $query->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        if (filled($data['designation'])) {
            $data['position_id'] = ($find(Position::where('company_id', $companyId), $data['designation'])
                ?? Position::create(['company_id' => $companyId, 'name' => $data['designation'], 'details' => __('Added by an Excel import')]))->id;
        }
        if (filled($data['department'])) {
            $data['department_id'] = ($find(Department::where('company_id', $companyId), $data['department'])
                ?? Department::query()->forceCreate(['company_id' => $companyId, 'name' => $data['department']]))->id;
        }

        return Arr::except($data, ['designation', 'department']);
    }
}
