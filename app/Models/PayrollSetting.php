<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's payroll settings (Configs › Payroll).
 */
#[Fillable([
    'company_id', 'probation_period_months', 'notice_period_days', 'salary_structure', 'calculation_method', 'salary_basis', 'bonus_frequency',
    'tax_deduction', 'lwf_paid_by_company', 'pf_effect_on', 'esi_effect_on', 'holiday_work_pay', 'cycle_start_day', 'ot_effect_on', 'ph_effect_on', 'round_earnings', 'round_ot_rate', 'exact_ot', 'round_wages',
])]
class PayrollSetting extends Model
{
    use Auditable, BelongsToCompany;

    protected $attributes = [
        'salary_structure' => 'old',
        'calculation_method' => 'standard',
        'salary_basis' => 'monthly',
        'bonus_frequency' => 'yearly',
        'tax_deduction' => false,
        'lwf_paid_by_company' => false,
        'pf_effect_on' => 'basic',
        'esi_effect_on' => 'gross',
    ];

    protected function casts(): array
    {
        return [
            'probation_period_months' => 'integer',
            'notice_period_days' => 'integer',
            'cycle_start_day' => 'integer',
            'tax_deduction' => 'boolean',
            'lwf_paid_by_company' => 'boolean',
            'round_earnings' => 'boolean',
            'round_ot_rate' => 'boolean',
            'exact_ot' => 'boolean',
            'round_wages' => 'boolean',
        ];
    }

    /** Salary is worked out as on the Form 17 wage register (see PayrollCalculator). */
    public function usesWageRegister(): bool
    {
        return $this->calculation_method === 'wage_register';
    }

    /** The company's salary basis, monthly or daily; what its employees follow unless they have their own. */
    public static function basisFor(int $companyId): string
    {
        return static::where('company_id', $companyId)->value('salary_basis') ?? 'monthly';
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
