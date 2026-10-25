<?php

use App\Models\EmployeeSalaryElement;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary elements get a daily amount beside the monthly one: monthly is
 * daily × 26 working days. Daily-rate employees' elements used to hold the
 * day's amount in "monthly"; that becomes their daily amount.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_salary_elements', function (Blueprint $table) {
            $table->decimal('daily', 12, 4)->default(0)->after('element');
        });

        $days = EmployeeSalaryElement::WORKING_DAYS;
        $elements = array_diff(array_keys(config('employee.gross_elements')), ['bonus']);
        $dailyStaff = DB::table('employees')->where('pay_frequency', 'daily')->pluck('id');

        DB::table('employee_salary_elements')->whereIn('element', $elements)->orderBy('id')->each(function ($row) use ($days, $dailyStaff) {
            $values = $dailyStaff->contains($row->employee_id)
                ? ['daily' => $row->monthly, 'monthly' => round($row->monthly * $days, 2), 'yearly' => round($row->monthly * $days * 12, 2)]
                : ['daily' => round($row->monthly / $days, 4)];
            DB::table('employee_salary_elements')->where('id', $row->id)->update($values);
        });
    }

    public function down(): void
    {
        $dailyStaff = DB::table('employees')->where('pay_frequency', 'daily')->pluck('id');
        DB::table('employee_salary_elements')->whereIn('employee_id', $dailyStaff)->where('daily', '>', 0)
            ->update(['monthly' => DB::raw('daily'), 'yearly' => DB::raw('daily * 12')]);

        Schema::table('employee_salary_elements', function (Blueprint $table) {
            $table->dropColumn('daily');
        });
    }
};
