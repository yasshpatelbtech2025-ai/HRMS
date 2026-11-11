<?php

/*
|--------------------------------------------------------------------------
| Salary calculation methods
|--------------------------------------------------------------------------
|
| Each company's salary is worked out by one of these methods (Configs ›
| Payroll › Salary calculation method; PayrollCalculator does the work).
| Every method describes the same rules, in plain words, so the payroll
| page can set them side by side and show HR how they differ. A method
| reproduced from a client's Excel wage sheet names that sheet.
|
| Adding a method: its key here, its rules in PayrollCalculator, and a test
| that reproduces rows of its wage sheet (see WageRegisterTest).
|
| Each company also pays by the month or by the day (its salary basis);
| employees follow it unless they have a pay frequency of their own. A
| method whose daily-rate rules differ lists them under daily_rules, and the
| comparison shows it as two columns.
|
*/

$config = [
    // PF is worked out on wages up to this ceiling, by salary month (date => ₹).
    // Every client wage sheet moved from ₹15,000 to ₹25,000 on 17 September 2026.
    'pf_wage_ceilings' => [
        '2000-01-01' => 15000,
        '2026-10-01' => 25000,
    ],

    'bases' => [
        'monthly' => [
            'label' => 'Monthly',
            'summary' => 'Salary is a fixed amount a month, pro-rated to the days paid (as for Amneal, Rallis, Songwon, Thermax Dahej and TATA Mithapur). Salary elements are entered per month.',
        ],
        'daily' => [
            'label' => 'Daily',
            'summary' => 'Salary is a rate per day × the days paid, week-offs unpaid unless the shift pays them (as for Marico, GHCL, Micron, Hindalco, TCS and the other Thermax sites, Brakes India, Grasim, Hikal and Trustin). Salary elements are entered per day.',
        ],
    ],

    // The rules every method describes, in the order shown.
    'rules' => [
        'paid_days' => 'Paid days',
        'earnings' => 'Earnings',
        'bonus' => 'Monthly bonus',
        'rounding' => 'Rounding',
        'overtime' => 'Overtime',
        'holiday_work' => 'Work on a holiday',
        'pf' => 'PF',
        'esi' => 'ESI',
        'pt' => 'Prof Tax',
        'headcount' => 'Company size',
        'invoice' => 'Invoice lines',
    ],

    'methods' => [
        'standard' => [
            'label' => 'Standard',
            'summary' => 'The default for companies without a wage sheet of their own.',
            'source' => null,
            'rules' => [
                'paid_days' => 'Present + ½ half days + comp-offs + paid leave + week-offs and holidays.',
                'earnings' => 'Each element × paid days ÷ days in the month (or the 30-day / fixed-days type set on the employee).',
                'bonus' => 'Bonus % of earned Basic.',
                'rounding' => 'To the paisa; net pay is not rounded.',
                'overtime' => 'Basic (or gross) ÷ days in the month ÷ daily hours, × 1 or 2 per the shift.',
                'holiday_work' => 'Paid inside the overtime line, at the shift\'s holiday overtime rate.',
                'pf' => '12% of PF wages, only when the full monthly PF wages are ₹15,000 or less. Employer 12%.',
                'esi' => '0.75% of earned gross (or basic) + overtime, when the full monthly gross is ₹21,000 or less; rounded up. Employer 3.25%.',
                'pt' => '₹200 when gross earnings are ₹12,000 or more.',
                'headcount' => 'PF and Prof Tax only over 20 employees, ESI only over 10.',
                'invoice' => 'PH share of earnings by holiday days; employer PF as PF wages × 13%.',
            ],
        ],

        'wage_register' => [
            'label' => 'Wage register (Form 17, as for Amneal)',
            'summary' => 'Srympex\'s Form 17 wage register, matched rupee for rupee with the Amneal wage sheet for September 2026.',
            'source' => 'Amneal Wage sheet for 26-27.xlsx',
            'rules' => [
                'paid_days' => 'Present + ½ half days + comp-offs + paid leave + week-offs and holidays.',
                'earnings' => 'Each element × paid days ÷ days in the month (or the 30-day / fixed-days type set on the employee).',
                'bonus' => 'Bonus % (8.33%) of the position\'s minimum wage per day × 26, pro-rated to paid days.',
                'rounding' => 'Wages (elements + bonus) and net pay rounded to the rupee, with a ROUND OFF line.',
                'overtime' => 'Basic ÷ 26 ÷ daily hours × 2 (per the shift), the hourly rate rounded to the rupee.',
                'holiday_work' => 'A separate PH PRESENT WAGES line: hours worked on a holiday × the same double hourly rate.',
                'pf' => '12% of earned Basic (rounded) up to the PF wage ceiling (₹15,000; ₹25,000 from October 2026), for everyone. Employer 13% (EPS, EPF, 1% admin & EDLI).',
                'esi' => '0.75% of earned Basic + PH wages + overtime, when earned Basic is ₹21,000 or less; not rounded. Employer 3.25%.',
                'pt' => '₹200 when wages are ₹12,000 or more (PH wages and overtime not counted).',
                'headcount' => 'No size limits: PF, ESI and Prof Tax apply however small the company.',
                'invoice' => 'PH present wages as their own line; employer PF the 13% on the payslips.',
            ],
            // Daily-rate employees, as on the daily wage sheets (Marico, GHCL, Micron, the other Thermax sites).
            'daily_rules' => [
                'paid_days' => 'Present + ½ half days + comp-offs + paid leave + holidays taken; week-offs only when the shift pays them.',
                'earnings' => 'Each element is a rate per day × paid days.',
                'bonus' => 'Bonus % (8.33%) of the position\x27s minimum wage per day × paid days.',
                'rounding' => 'To the paisa; wages and net pay are not rounded.',
                'overtime' => 'Basic per day ÷ daily hours × 2 (or per the shift), not rounded.',
                'holiday_work' => 'A separate PH PRESENT WAGES line: 2 × Basic per day for each holiday worked (half for a half day); overtime that day is paid besides.',
                'pf' => '12% of earned Basic up to the PF wage ceiling (₹15,000; ₹25,000 from October 2026), rounded up. Employer 13%, rounded up.',
                'esi' => '0.75% of earned Basic + PH wages + overtime, when Basic per day is ₹808 (₹21,000 ÷ 26) or less; rounded. Employer 3.25%.',
            ],
        ],
    ],
];

// Daily-rate staff are paid as on the daily wage sheets whatever the method: the standard method has no daily rules of its own.
$config['methods']['standard']['daily_rules'] = $config['methods']['wage_register']['daily_rules'] + $config['methods']['wage_register']['rules'];

return $config;
