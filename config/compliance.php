<?php

/*
|--------------------------------------------------------------------------
| Compliance › Forms
|--------------------------------------------------------------------------
|
| The acts shown as buttons on the Forms page, in the old system's order,
| and the forms listed under each. A form with a "view" opens its register
| page (print and PDF); the others are listed but not built yet.
|
*/

return [
    'acts' => [
        // The Gujarat and Madhya Pradesh sets (Compliance_Gujarat.xlsx and Compliance_MP.xls, November 2026).
        // period: month (default), year, employee or none. size: print scale (mid, wide, xwide). landscape: printed sideways.
        'gujarat' => [
            'label' => 'GUJARAT FORMS',
            'title' => 'GUJARAT FORMS',
            'forms' => [
                'gj-form-13' => ['title' => 'Form 13 - Register of Persons Employed', 'view' => 'gj-form-13', 'period' => 'none', 'landscape' => true],
                'gj-form-14' => ['title' => 'Form 14 - Employment Card', 'view' => 'gj-form-14'],
                'gj-form-15-service' => ['title' => 'Form 15 - Service Certificate / Full and Final Statement', 'view' => 'gj-form-15-service', 'period' => 'employee'],
                'gj-form-15-adult' => ['title' => 'Form 15 - Adult Register', 'view' => 'gj-form-15-adult', 'landscape' => true, 'size' => 'wide'],
                'gj-form-16' => ['title' => 'Form 16 - Muster Roll', 'view' => 'gj-form-16', 'landscape' => true, 'size' => 'wide'],
                'gj-form-28' => ['title' => 'Form 28 - Muster Roll (Factories Act)', 'view' => 'gj-form-28', 'landscape' => true, 'size' => 'xwide'],
                'gj-form-17' => ['title' => 'Form 17 - Register of Wages', 'view' => 'gj-form-17', 'landscape' => true, 'size' => 'xwide'],
                'gj-form-18' => ['title' => 'Form 18 - Register of Leave with Wages', 'view' => 'gj-form-18-leave', 'period' => 'year', 'landscape' => true, 'size' => 'xwide'],
                'gj-form-19' => ['title' => 'Form 19 - Wage Slip', 'view' => 'gj-form-19'],
                'gj-form-20' => ['title' => 'Form 20 - Register of Deduction for Damages or Loss', 'view' => 'gj-form-20', 'landscape' => true, 'size' => 'mid'],
                'gj-form-21' => ['title' => 'Form 21 - Register of Fines', 'view' => 'gj-form-21', 'landscape' => true, 'size' => 'mid'],
                'gj-form-22' => ['title' => 'Form 22 - Register of Advance', 'view' => 'gj-form-22', 'landscape' => true, 'size' => 'mid'],
                'gj-form-23' => ['title' => 'Form 23 - Register of Over Time', 'view' => 'gj-form-23', 'landscape' => true, 'size' => 'mid'],
                'gj-form-13a' => ['title' => 'Form 13 A - Overtime Slip', 'view' => 'gj-form-13a', 'landscape' => true],
                'gj-form-a1' => ['title' => 'Form A 1 - Labour Welfare Fund', 'view' => 'gj-form-a1'],
                'gj-form-d-er' => ['title' => 'Form D - Equal Remuneration Act', 'view' => 'gj-form-d-er', 'landscape' => true],
                'gj-form-5-pt' => ['title' => 'Form 5 - PT', 'view' => 'gj-form-5-pt'],
                'gj-form-a' => ['title' => 'Form A - Employee Register', 'view' => 'gj-form-a'],
                'gj-form-b' => ['title' => 'Form B - Wage Register', 'view' => 'gj-form-b', 'landscape' => true, 'size' => 'xwide'],
                'gj-form-c-advance' => ['title' => 'Form C - Register of Advance', 'view' => 'gj-form-c-advance', 'landscape' => true, 'size' => 'wide'],
                'gj-form-c-damage' => ['title' => 'Form C - Register of Damage or Loss', 'view' => 'gj-form-c-damage', 'landscape' => true, 'size' => 'wide'],
                'gj-form-c-fine' => ['title' => 'Form C - Register of Fine', 'view' => 'gj-form-c-fine', 'landscape' => true, 'size' => 'wide'],
                'gj-form-c-recovery' => ['title' => 'Form C - Register of Recovery', 'view' => 'gj-form-c-recovery', 'landscape' => true, 'size' => 'wide'],
                'gj-form-d' => ['title' => 'Form D - Muster Roll (Attendance Register)', 'view' => 'gj-form-d', 'landscape' => true, 'size' => 'wide'],
                'gj-form-b-ph' => ['title' => 'Form B PH - PH Wage Register', 'view' => 'gj-form-b-ph', 'landscape' => true, 'size' => 'wide'],
                'gj-form-6' => ['title' => 'Form 6 - ESIC Register of Employees', 'view' => 'gj-form-6', 'landscape' => true, 'size' => 'wide'],
                'gj-form-4' => ['title' => 'Form 4 - Employee Register', 'view' => 'gj-form-4', 'landscape' => true, 'size' => 'xxwide'],
                'gj-form-1' => ['title' => 'Form 1 - Register of Wages, Overtime, Fine, Deduction for Damage and Loss', 'view' => 'gj-form-1', 'landscape' => true, 'size' => 'xxwide'],
            ],
        ],
        // The forms under the new labour codes (New_Labour_code_forms_GRASIM_sep.xlsx, November 2026).
        'labour-code' => [
            'label' => 'NEW LABOUR CODE FORMS',
            'title' => 'NEW LABOUR CODE FORMS',
            'forms' => [
                'lc-form-1' => ['title' => 'Form 1 - Register of Wages, Overtime, Fine, Deduction for Damage and Loss', 'view' => 'lc-form-1', 'landscape' => true, 'size' => 'xxwide'],
                'lc-form-4' => ['title' => 'Form IV - Employee Register', 'view' => 'lc-form-4', 'landscape' => true, 'size' => 'xxwide'],
                'lc-form-5' => ['title' => 'Form V - Wage Slip', 'view' => 'lc-form-5'],
                'lc-form-13' => ['title' => 'Form 13 - Register of Workers, Wages, Overtime, Fine, Deduction for Damage/Loss', 'view' => 'lc-form-13', 'landscape' => true, 'size' => 'xxwide'],
                'lc-form-14' => ['title' => 'Form 14 - Attendance Register (Muster Roll)', 'view' => 'lc-form-14', 'landscape' => true, 'size' => 'wide'],
                'lc-form-17' => ['title' => 'Form 17 - Register of Adult Workers', 'view' => 'lc-form-17', 'landscape' => true, 'size' => 'wide'],
                'lc-form-18' => ['title' => 'Form 18 - Identity Card', 'view' => 'lc-form-18'],
                'lc-form-19' => ['title' => 'Form 19 - Register for Leave with Wages', 'view' => 'lc-form-19', 'period' => 'year', 'landscape' => true, 'size' => 'xwide'],
                'lc-form-20' => ['title' => 'Form 20 - Leave Card', 'view' => 'lc-form-20', 'period' => 'year', 'landscape' => true],
                'lc-appointment' => ['title' => 'Letter (New Labour Code)', 'link' => 'employees.letters', 'params' => ['letter' => 'appointment-lc'], 'note' => 'Appointment letter under the OSH Code: pick the employee, check the details, print'],
                'lc-form-27' => ['title' => 'Form 27 - Experience Certificate of Contract Employee', 'view' => 'lc-form-27', 'period' => 'employee'],
            ],
        ],
        'mp' => [
            'label' => 'MP FORMS',
            'title' => 'MADHYA PRADESH FORMS',
            'forms' => [
                'mp-form-xi' => ['title' => 'Form 16 - Wage Register (Form XI)', 'view' => 'mp-form-xi', 'landscape' => true, 'size' => 'xwide'],
                'mp-form-v' => ['title' => 'Form 5 - Muster Roll (Form V)', 'view' => 'mp-form-v', 'landscape' => true, 'size' => 'wide'],
                'mp-form-iv' => ['title' => 'Form 14 - OT Register (Form IV)', 'view' => 'mp-form-iv', 'landscape' => true, 'size' => 'wide'],
                'mp-form-32' => ['title' => 'Form 32 - Accident Register', 'view' => 'mp-form-32', 'period' => 'year', 'landscape' => true],
                'mp-form-i' => ['title' => 'Form 1 - Fine Register', 'view' => 'mp-form-i', 'landscape' => true, 'size' => 'mid'],
                'mp-form-xxii' => ['title' => 'Form 22 - Advance Register', 'view' => 'mp-form-xxii', 'landscape' => true, 'size' => 'mid'],
                'mp-form-ii' => ['title' => 'Form 2 - Deduction of Damage or Loss Register', 'view' => 'mp-form-ii', 'landscape' => true, 'size' => 'mid'],
                'mp-form-xiv' => ['title' => 'Form 16 - Employment Card (Form XIV)', 'view' => 'mp-form-xiv'],
                'mp-form-xiii' => ['title' => 'Form 13 - Register of Workman', 'view' => 'mp-form-xiii', 'period' => 'none', 'landscape' => true, 'size' => 'wide'],
                'mp-form-d' => ['title' => 'Form D - Equal Remuneration', 'view' => 'gj-form-d-er', 'landscape' => true],
                'mp-form-xv' => ['title' => 'Form 15 - Service Certificate', 'view' => 'mp-form-xv', 'period' => 'employee'],
                'mp-form-xii' => ['title' => 'Form 12 - Wage Slip', 'view' => 'mp-form-xii'],
            ],
        ],
        // TOESL (Thermax Onsite Energy Solutions) sites: their own wage sheet and attendance register (TOESL Wage sheet.xlsx, November 2026).
        'toesl' => [
            'label' => 'TOESL',
            'title' => 'TOESL FORMS',
            'forms' => [
                'toesl-wages' => ['title' => 'Wages Sheet', 'view' => 'toesl-wages', 'landscape' => true, 'size' => 'xxwide'],
                'toesl-attendance' => ['title' => 'Attendance Register', 'view' => 'toesl-attendance', 'landscape' => true, 'size' => 'xwide'],
            ],
        ],
        'contract-labour-act' => [
            'label' => 'CONTRACT LABOUR ACT 1970',
            'title' => 'CONTRACT LABOUR (REGULATION and ABOLITION) ACT 1970',
            'forms' => [
                'form-25-half-yearly' => ['title' => 'Form A - Half-yearly return', 'view' => 'form-25'],
                'form-25-annual' => ['title' => 'FORM 25 - Annual Return - Labour Office'],
                'form-vi' => ['title' => 'Form VI - Copy of Labour License'],
                'gratuity-form-f' => ['title' => 'Form F - The Payment of Gratuity Act, 1972', 'view' => 'gratuity-form-f'],
                'form-xxv' => ['title' => 'FORM XXV - YEARLY RETURN'],
                'form-i' => ['title' => 'FORM I - APPLICATION FOR REGISTRATION OF ESTABLISHMENT'],
                'form-iv' => ['title' => 'FORM IV - APPLICATION FOR LICENCE'],
                'form-v' => ['title' => 'FORM V - CERTIFICATE BY PRINCIPAL EMPLOYER'],
                'form-vii' => ['title' => 'FORM VII - APPLICATION FOR LICENCE RENEWAL'],
                'form-v-licence' => ['title' => 'FORM V - LICENCE APPLY'],
            ],
        ],
        'factory-act' => [
            'label' => 'FACTORY ACT 1948',
            'title' => 'FACTORY ACT 1948',
            'forms' => [
                'form-5-fitness-young' => ['title' => 'Form 5 - Certificate of Fitness (for young persons)', 'view' => 'form-5'],
                'factory-form-25' => ['title' => 'Form 25 - Half Yearly Return', 'view' => 'form-25'],
                'form-27a-fitness' => ['title' => 'Form 27-A - Certificate of fitness', 'view' => 'form-27a'],
                'form-29-accidents' => ['title' => 'Form 29 - Register of accidents, major accidents and dangerous occurrences', 'view' => 'form-29'],
                'form-30-special-fitness' => ['title' => 'Form 30 - Special certificate of fitness', 'view' => 'form-30'],
                'form-32-health-register' => ['title' => 'Form 32 - Health register', 'view' => 'form-32'],
                'form-33' => ['title' => 'Form 33 - Certificate of fitness of employment'],
                'id-card-register' => ['title' => 'Identity card register', 'view' => 'id-card-register'],
                'id-card' => ['title' => 'Identity card', 'link' => 'employees.id-cards', 'note' => 'Printed from Employee › ID Cards'],
            ],
        ],
        'employment-exchange-act' => [
            'label' => 'EMPLOYMENT EXCHANGE ACT 1959',
            'title' => 'EMPLOYMENT EXCHANGE ACT 1959',
            'forms' => [
                'er-1-quarterly-return' => ['title' => 'ER-1 - Quarterly Return', 'view' => 'er-1'],
            ],
        ],
        'payment-of-bonus-act' => [
            'label' => 'PAYMENT OF BONUS ACT 1965',
            'title' => 'PAYMENT OF BONUS ACT 1965',
            'forms' => [
                'bonus-form-a' => ['title' => 'Form A - Allocable Surplus', 'view' => 'bonus-form-a'],
                'bonus-form-b' => ['title' => 'Form B - Set-On / Set-Off Bonus', 'view' => 'bonus-form-b'],
                'bonus-form-c' => ['title' => 'Form C - Details of Bonus', 'view' => 'bonus-form-c'],
                'payment-bonus-form-d' => ['title' => 'Form D - Annual Return', 'view' => 'bonus-form-d'],
            ],
        ],
        'pf' => [
            'label' => 'PF ACT 1952',
            'title' => 'PF ACT 1952',
            'forms' => [
                'pf-act' => ['title' => 'PF ACT - Monthly contribution statement', 'view' => 'pf-statement', 'landscape' => true],
                'pf-form-10c' => ['title' => 'Form 10C - Withdrawal / Scheme Certificate', 'view' => 'pf-form-10c'],
                'pf-form-19' => ['title' => 'Form 19 - Claim Form', 'view' => 'pf-form-19'],
                'pf-form-11' => ['title' => 'Form 11 - Declaration Form (New Joinee)', 'view' => 'pf-form-11', 'period' => 'employee'],
                'pf-form-2' => ['title' => 'Form 2 - Nomination and Declaration (EPF / EPS)', 'view' => 'pf-form-2', 'period' => 'employee'],
            ],
        ],
        'wc' => [
            'label' => 'WC ACT 1923',
            'title' => 'WC ACT 1923',
            'forms' => [
                // document: a fixed PDF kept in resources/compliance-documents, opened as it is.
                'wc-act-1923' => ['title' => "The Workmen's Compensation Act, 1923", 'document' => 'workmen-compensation-act-1923.pdf'],
            ],
        ],
        'abstract' => [
            'label' => 'ABSTRACT',
            'title' => 'ABSTRACTS OF ACTS',
            'forms' => [
                'abstract-child-labour' => ['title' => 'Abstract of the Child Labour (Prohibition and Regulation) Act, 1986', 'document' => 'abstract-child-labour-act-1986.pdf'],
                'abstract-maternity-benefit' => ['title' => 'Abstract of the Maternity Benefit Act, 1961', 'document' => 'abstract-maternity-benefit-act-1961.pdf'],
                'abstract-inter-state-migrant' => ['title' => 'The Inter-State Migrant Workmen Act, 1979', 'document' => 'inter-state-migrant-workmen-act-1979.pdf'],
                'abstract-sexual-harassment' => ['title' => 'The Sexual Harassment of Women at Workplace Act, 2013', 'document' => 'sexual-harassment-of-women-act-2013.pdf'],
                'abstract-minimum-wages' => ['title' => 'Abstract of the Minimum Wages Act, 1948', 'document' => 'abstract-minimum-wages-act-1948.pdf'],
            ],
        ],
        'maternity' => [
            'label' => 'MATERNITY ACT 1961',
            'title' => 'MATERNITY ACT 1961',
            'forms' => [
                'maternity-form-a' => ['title' => 'Form A - Muster Roll (Maternity Benefit)', 'view' => 'maternity-a', 'period' => 'month'],
                'maternity-form-10' => ['title' => 'Form 10 - Maternity Benefit Register', 'view' => 'maternity-10', 'period' => 'month', 'landscape' => true, 'size' => 'xwide'],
                'maternity-form-10-nil' => ['title' => 'Form 10 - Maternity Benefit Register (Nil list)', 'view' => 'maternity-10-nil', 'period' => 'month'],
                'maternity-form-k' => ['title' => 'Form K - Abstract of Maternity Act', 'view' => 'maternity-k'],
                'maternity-form-l' => ['title' => 'Form L - Annual Return (Maternity)', 'view' => 'maternity-l'],
                'maternity-form-m' => ['title' => 'Form M - Maternity Benefit Details', 'view' => 'maternity-m'],
                'maternity-form-n' => ['title' => 'Form N - Payment Details for Maternity', 'view' => 'maternity-n'],
            ],
        ],
        'verification' => [
            'label' => 'POLICE VERIFICATION',
            'title' => 'POLICE VERIFICATION',
            'forms' => [
                // Gujarati: printed from the browser; the PDF engine cannot join Gujarati letters.
                'police-verification' => ['title' => 'Police verification', 'view' => 'police-verification', 'no_pdf' => true],
            ],
        ],
    ],

    /*
    | To Do List task types, created automatically for each company:
    | "employee" ones once per current employee (due 15 days after they are
    | added), "monthly" ones for each of the last three months (due on the
    | given day of the next month; PF, ESIC and PT only when payroll deducted
    | them) and "half-yearly" ones when anyone works on a hazardous process.
    */
    'tasks' => [
        'form-33' => ['title' => 'Fitness Certificate of New Employment (Form 33) Maintain', 'category' => 'EHS', 'department' => 'Factory Act', 'every' => 'employee'],
        'id-card' => ['title' => 'I-Card (Identity Card)', 'category' => 'HR', 'department' => 'Document', 'every' => 'employee'],
        'police-verification' => ['title' => 'Police Verification', 'category' => 'HR', 'department' => 'Police Verification', 'every' => 'employee'],
        'salary' => ['title' => 'Salary Generate (Payment Of Wage)', 'category' => 'Payroll', 'department' => 'General', 'every' => 'monthly', 'due_day' => 7],
        'pf-return' => ['title' => 'PF Return', 'category' => 'Payroll', 'department' => 'PF', 'every' => 'monthly', 'due_day' => 15, 'deduction' => 'pf'],
        'esic' => ['title' => 'ESIC Contributions', 'category' => 'Payroll', 'department' => 'ESIC', 'every' => 'monthly', 'due_day' => 15, 'deduction' => 'esi'],
        'pt-return' => ['title' => 'PT Return (Form 5)', 'category' => 'Payroll', 'department' => 'PT', 'every' => 'monthly', 'due_day' => 15, 'deduction' => 'pt'],
        'health-register' => ['title' => 'Health Register (Half-Yearly) (Form 32) Maintain', 'category' => 'EHS', 'department' => 'Factory Act', 'every' => 'half-yearly'],
    ],

    'task_departments' => ['General', 'PF', 'ESIC', 'PT', 'Factory Act', 'GPCB', 'Document', 'Police Verification'],
    'task_categories' => ['HR', 'EHS', 'Payroll', 'Legal', 'Other'],

    // Medical examination forms (Factory Act), all built from MedicalExamination records.
    'examination_views' => ['form-5', 'form-27a', 'form-30', 'form-32'],

    // Hand-entered register rows: Form C (all recovery types), 20 (damage or loss) and 21 (fines).
    'recovery_types' => ['Damage', 'Loss', 'Fines', 'Advance', 'Loans', 'Absence'],
];
