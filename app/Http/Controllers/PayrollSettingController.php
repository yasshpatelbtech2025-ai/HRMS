<?php

namespace App\Http\Controllers;

use App\Rules\AccessibleCompany;
use App\Models\Company;
use App\Models\Employee;
use App\Models\PayrollRule;
use App\Models\PayrollSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Configs › Payroll: a company's payroll settings and its payroll rules
 * ("Create setting" → New rule), e.g. a month's variable bonus.
 */
class PayrollSettingController extends Controller
{
    public const STRUCTURES = ['old' => 'Old Structure', 'new' => 'New Structure'];

    public const BONUS_FREQUENCIES = ['yearly' => 'Yearly', 'monthly' => 'Monthly'];

    public const SALARY_BASES = ['monthly' => 'Monthly', 'daily' => 'Daily'];

    /** How a public holiday worked is paid (PayrollCalculator). */
    public const HOLIDAY_WORK_PAY = ['ot' => 'Present + 8 hrs OT', 'double' => 'Two presents (gross)'];

    public function index(Request $request): View
    {
        $companies = Company::with('parent')->orderBy('establishment_name')->get();
        $company = $companies->firstWhere('uuid', $request->query('company')) ?? $companies->first();
        $methods = PayrollSetting::whereIn('company_id', $companies->pluck('id'))->pluck('calculation_method', 'company_id');

        return view('configs.payroll', [
            'companies' => $companies,
            'company' => $company,
            'setting' => $company ? PayrollSetting::firstOrNew(['company_id' => $company->id]) : null,
            // Which companies use each salary calculation method (no setting yet = standard).
            'methodCompanies' => $companies->groupBy(fn (Company $c) => $methods[$c->id] ?? 'standard')->map->pluck('establishment_name'),
            'rules' => $company ? PayrollRule::where('company_id', $company->id)->orderByDesc('month')->orderBy('name')->get() : collect(),
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'probation_period_months' => ['nullable', 'integer', 'min:0', 'max:60'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'salary_structure' => ['required', Rule::in(array_keys(self::STRUCTURES))],
            'calculation_method' => ['sometimes', 'required', Rule::in(array_keys(config('salary_methods.methods')))],
            'salary_basis' => ['sometimes', 'required', Rule::in(array_keys(self::SALARY_BASES))],
            'bonus_frequency' => ['required', Rule::in(array_keys(self::BONUS_FREQUENCIES))],
            'tax_deduction' => ['required', 'boolean'],
            'lwf_paid_by_company' => ['required', 'boolean'],
            'pf_effect_on' => ['required', Rule::in(array_keys(config('attendance.effect_on')))],
            'esi_effect_on' => ['required', Rule::in(array_keys(config('attendance.effect_on')))],
            'holiday_work_pay' => ['sometimes', 'required', Rule::in(array_keys(self::HOLIDAY_WORK_PAY))],
            'ot_effect_on' => ['sometimes', 'required', Rule::in(['basic', 'gross'])],
            'ph_effect_on' => ['sometimes', 'required', Rule::in(['basic', 'gross'])],
            'round_earnings' => ['sometimes', 'required', 'boolean'],
            'round_ot_rate' => ['sometimes', 'required', 'boolean'],
            'exact_ot' => ['sometimes', 'required', 'boolean'],
            'round_wages' => ['sometimes', 'required', 'boolean'],
        ], [], ['probation_period_months' => 'probation period', 'notice_period_days' => 'notice period']);

        $setting = PayrollSetting::updateOrCreate(['company_id' => $company->id], $data);

        // Employees without a pay frequency of their own follow the company's salary basis.
        Employee::where('company_id', $company->id)->where('follows_company_basis', true)
            ->where('pay_frequency', '!=', $setting->salary_basis)->update(['pay_frequency' => $setting->salary_basis]);

        return redirect()->route('configs.payroll', ['company' => $company->uuid])
            ->with('status', __('Payroll settings for :company saved.', ['company' => $company->establishment_name]));
    }

    public function storeRule(Request $request): RedirectResponse
    {
        PayrollRule::create($this->validatedRule($request));

        return back()->with('status', __('Payroll rule added.'));
    }

    public function updateRule(Request $request, PayrollRule $rule): RedirectResponse
    {
        $rule->update($this->validatedRule($request));

        return back()->with('status', __('Payroll rule updated.'));
    }

    public function destroyRule(PayrollRule $rule): RedirectResponse
    {
        $rule->delete();

        return $this->deleted($rule, __('Payroll rule deleted.'));
    }

    private function validatedRule(Request $request): array
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer', new AccessibleCompany('id'), Rule::exists('companies', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::in(array_keys(PayrollRule::TYPES))],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', $request->boolean('is_percent') ? 'max:100' : 'max:9999999999'],
            'month' => ['required', 'date_format:Y-m'],
            'is_percent' => ['required', 'boolean'],
            'effect_on' => ['required', Rule::in(array_keys(config('attendance.effect_on')))],
            'is_active' => ['required', 'boolean'],
        ], ['amount.max' => __('A percentage cannot be more than 100.')]);

        return ['month' => $data['month'].'-01'] + $data;
    }
}
