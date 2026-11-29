<?php

namespace App\Services\Payroll;

use App\Models\Firm;
use App\Models\Payslip;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * A payslip laid out as the statutory Wage Slip (Form V, Wage Code central and
 * state rules; Form XVI, OSH rule 72(2)): issued by the firm, with the wage
 * rates, attendance, overtime, bonus, gross, each deduction and net wages.
 */
class WageSlip
{
    /** Shorter names for the rate and deduction lines. */
    private const NAMES = [
        'basic' => 'Basic + DA', 'hra' => 'HRA', 'conveyance' => 'Conveyance', 'allowance' => 'Allowance',
        'medical_allowance' => 'Medical allowance', 'special_allowance' => 'Special allowance', 'education_allowance' => 'Education allowance',
        'washing_allowance' => 'Washing allowance', 'leave' => 'Leave', 'pf' => 'PF', 'esi' => 'ESIC', 'pt' => 'PT', 'lwf' => 'LWF', 'tds' => 'TDS',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(Payslip $payslip): array
    {
        $payslip->loadMissing(['employee.position', 'employee.familyMembers', 'employee.salaryElements', 'sheet']);
        $employee = $payslip->employee;
        $firm = Firm::query()->first();

        $relative = collect(['father', 'spouse', 'mother'])
            ->map(fn ($relation) => $employee->familyMembers->firstWhere('relation', $relation)?->full_name)
            ->first(fn ($name) => filled($name));

        return [
            'issued' => ($payslip->sheet->paid_date ?? now())->format('d/m/Y'),
            'firm' => $firm?->establishment_name ?? $payslip->company->establishment_name,
            'address' => $firm?->address() ?? '',
            'period' => \App\Support\PayCycle::label($payslip->company_id, $payslip->month),
            'employee' => $employee->full_name,
            'relative' => $relative,
            'designation' => $employee->position?->name,
            'uan' => $employee->uan_code,
            'account' => $employee->account_number,
            'rates' => self::rates($payslip),
            'attendance' => (float) ($payslip->attendance['paid_days'] ?? 0),
            'overtime' => $payslip->amount('earnings', 'overtime'),
            'bonus' => $payslip->amount('earnings', 'bonus_amount') + $payslip->amount('earnings', 'bonus'),
            'gross' => (float) $payslip->gross_earnings,
            'deductions' => collect($payslip->deductions)->map(fn ($line) => ['label' => self::NAMES[$line['key'] ?? ''] ?? $line['label'], 'amount' => (float) $line['amount']])->all(),
            'total_deductions' => (float) $payslip->total_deductions,
            'net' => (float) $payslip->net_pay,
            'signature' => $firm ? self::signature($firm) : null,
        ];
    }

    /**
     * The employee's wage rates (per day for daily wages, else per month): Basic + DA, HRA, … ;
     * the total also counts the bonus.
     *
     * @return array{per: string, total: float, lines: list<array{label: string, amount: float}>}
     */
    public static function rates(Payslip $payslip): array
    {
        $column = $payslip->pay_frequency === 'daily' ? 'daily' : 'monthly';
        $elements = $payslip->employee->salaryElements->mapWithKeys(fn ($e) => [$e->element => (float) $e->{$column}]);

        $lines = [];
        foreach (config('employee.gross_salary_elements') as $element) {
            $amount = $elements[$element] ?? 0;
            if ($element === 'basic') {
                $amount += $elements['da'] ?? 0;
            } elseif ($element === 'da') {
                continue;
            }
            if ($amount > 0) {
                $lines[] = ['label' => self::NAMES[$element] ?? config('employee.gross_elements')[$element], 'amount' => $amount];
            }
        }
        // Bonus is a fixed amount, or a % of basic.
        $bonus = ($elements['bonus_amount'] ?? 0) + ($elements['basic'] ?? 0) * ($payslip->employee->salaryElements->firstWhere('element', 'bonus')?->monthly ?? 0) / 100;

        return ['per' => $column === 'daily' ? __('per day') : __('per month'), 'total' => array_sum(array_column($lines, 'amount')) + $bonus, 'lines' => $lines];
    }

    /** The firm's stamp and signature (or either) as an inline image, for the PDF and the page alike. */
    private static function signature(Firm $firm): ?string
    {
        // Not for the shared demo login (Firm::signsFor).
        if (! Firm::signsFor(Auth::user())) {
            return null;
        }
        $disk = Storage::disk(config('filesystems.employee_files'));
        foreach (['stamp_signature_path', 'signature_path', 'stamp_path'] as $column) {
            if ($firm->{$column} && $disk->exists($firm->{$column})) {
                return 'data:'.($disk->mimeType($firm->{$column}) ?: 'image/png').';base64,'.base64_encode($disk->get($firm->{$column}));
            }
        }

        return null;
    }
}
