<?php

namespace App\Actions;

use App\Models\Attendance;
use App\Models\AttendanceDay;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\SalaryAdvance;
use App\Support\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfer an employee to another company from a date. The old record is separated the day
 * before ("transferred to …") and keeps its history with the old company; a copy of the
 * employee starts at the new company on the date, with the same employee code (unless the new
 * company already uses it), their details, documents and salary, and their running loans and
 * advances. Attendance already marked from the date moves with them.
 *
 * @param  array{department_id?: ?int, sub_department_id?: ?int, position_id?: ?int, shift_id?: ?int}  $placement  at the new company
 */
class TransferEmployee
{
    public function __invoke(Employee $employee, Company $to, CarbonImmutable $date, array $placement = []): Employee
    {
        if ($employee->company_id === $to->id) {
            throw ValidationException::withMessages(['company_id' => __(':name already works for :company.', ['name' => $employee->full_name, 'company' => $to->establishment_name])]);
        }
        if ($employee->transferred_to_id) {
            throw ValidationException::withMessages(['company_id' => __(':name has already been transferred.', ['name' => $employee->full_name])]);
        }
        if ($employee->date_of_joining && $date->lte($employee->date_of_joining)) {
            throw ValidationException::withMessages(['transfer_date' => __('The transfer date must be after :name joined (:date).', ['name' => $employee->full_name, 'date' => $employee->date_of_joining->format('d M Y')])]);
        }
        if ($employee->separation_date && $employee->separation_date->lt($date->subDay())) {
            throw ValidationException::withMessages(['transfer_date' => __(':name left on :date, before this transfer date.', ['name' => $employee->full_name, 'date' => $employee->separation_date->format('d M Y')])]);
        }

        $employee->load(['addresses', 'qualifications', 'experiences', 'familyMembers', 'salaryElements']);
        $from = $employee->company;

        $new = DB::transaction(function () use ($employee, $to, $date, $placement) {
            $new = $employee->replicate(['uuid', 'employee_code', 'transferred_from_id', 'transferred_to_id', 'separation_date', 'nfc_card_no', 'id_card_assigned_on',
                ...array_values(SaveEmployee::FILES)]);
            // Not the old record's loaded company, addresses…: the copy loads its own.
            $new->setRelations([]);
            $new->forceFill([
                'company_id' => $to->id,
                'date_of_joining' => $date->toDateString(),
                'department_id' => $placement['department_id'] ?? null,
                'sub_department_id' => $placement['sub_department_id'] ?? null,
                'position_id' => $placement['position_id'] ?? null,
                'shift_id' => $placement['shift_id'] ?? null,
                'reporting_officer_id' => null,
                'transferred_from_id' => $employee->id,
            ]);
            // The same employee code, unless the new company already has it.
            $new->employee_code = Employee::withTrashed()->where('company_id', $to->id)->where('employee_code', $employee->employee_code)->exists()
                ? Employee::nextCodeFor($to->id) : $employee->employee_code;
            $new->save();

            foreach (['addresses', 'qualifications', 'experiences', 'familyMembers', 'salaryElements'] as $relation) {
                foreach ($employee->{$relation} as $row) {
                    $new->{$relation}()->save($row->replicate(['uuid', 'employee_id']));
                }
            }
            // Their documents, copied to the new record's folder.
            foreach (SaveEmployee::FILES as $field => $column) {
                if ($employee->{$column}) {
                    $new->{$column} = SaveEmployee::storeFile("employees/{$new->uuid}", $field, $employee->{$column});
                }
            }
            $new->save();

            // Running loans and advances still to be recovered go with them.
            Loan::where('employee_id', $employee->id)->where('is_active', true)->whereColumn('installments_cleared', '<', 'installment_period')
                ->update(['employee_id' => $new->id, 'company_id' => $to->id]);
            SalaryAdvance::where('employee_id', $employee->id)->where('is_active', true)->whereDate('salary_month', '>=', $date->startOfMonth())
                ->update(['employee_id' => $new->id, 'company_id' => $to->id]);
            // Attendance already marked from the transfer date is the new company's.
            foreach ([AttendanceDay::class, Attendance::class] as $model) {
                $model::where('employee_id', $employee->id)->whereDate('work_date', '>=', $date)->update(['employee_id' => $new->id, 'company_id' => $to->id]);
            }

            $employee->forceFill(['separation_date' => $date->subDay()->toDateString(), 'transferred_to_id' => $new->id])->save();

            return $new;
        });

        Activity::record('updated', $employee, "Transferred {$employee->full_name} ({$employee->employee_code}) from {$from?->establishment_name} to {$to->establishment_name} from {$date->format('d M Y')}");

        return $new;
    }
}
