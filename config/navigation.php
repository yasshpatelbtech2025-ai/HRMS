<?php

/*
|--------------------------------------------------------------------------
| Section sub-tabs
|--------------------------------------------------------------------------
|
| Each sidebar section and the tabs shown across the top of its pages, in
| order. Keys are the URI segment after the section ('' is the section's
| landing tab). A tab's route is named "{section}.{key}", or
| "{section}.index" for the landing tab. Tabs without a real controller
| yet are served by a placeholder page (see routes/web.php).
|
*/

return [
    'company' => [
        '' => 'Company',
        'devices' => 'Devices',
        'id-card-formats' => 'ID Card Formats',
        'user-access' => 'User access',
        'office-computer' => 'Office computer',
    ],

    // The firm's own details and office (admins; users only if the director allows).
    'firm' => [
        '' => 'Firm details',
        'documents' => 'Firm documents',
        'office-attendance' => 'Office attendance',
    ],

    'attendance' => [
        '' => 'Monthly attendance',
        'missing-punch' => 'Missing punch',
        'requests' => 'Attendance requests',
        'shifts' => 'Shift management',
        'raw-data' => 'Attendance raw data',
        'smart' => 'Smart attendance',
        'leave' => 'Leave',
    ],

    'employees' => [
        '' => 'Employee',
        'joiners' => 'New joiners',
        'departments' => 'Department',
        'positions' => 'Positions',
        'id-cards' => 'Employee id card',
        'separations' => 'Separation employees list',
        'letters' => 'Letters',
        'full-final' => 'Full & Final',
    ],

    // Candidates' resumes, before they join (users only if the director allows).
    'recruitment' => [
        '' => 'Resume',
    ],

    // Outreach to candidates (not tied to employees or payroll): the interview call letter, every detail typed in.
    'interview' => [
        '' => 'Interview',
    ],

    'compliance' => [
        'to-do' => 'To Do List',
        '' => 'Forms',
        'print' => 'Print Forms',
    ],

    'documents' => [
        '' => 'Documents',
    ],

    'payroll' => [
        '' => 'Salary Generate',
        'salaries' => 'Manage Employee Salary',
        'advances' => 'Salary Advance',
        'adjustments' => 'Salary adjustments',
        'revisions' => 'Salary revision',
        'current' => 'Current Salary',
        'structure' => 'Salary Structure',
        'calculator' => 'Salary Calculator',
        'loans' => 'Loan',
        'tds' => 'TDS',
        'bonus' => 'Bonus',
        'ot-details' => 'OT details',
    ],

    // Money › PF: the month's PF sheet and ECR file.
    'pf' => [
        '' => 'PF',
    ],

    'finance' => [
        '' => 'Invoice',
        'status' => 'Status Invoice',
        'annexures' => 'Annexure',
        'expenses' => 'Expense Sheet',
        'bank' => 'Bank Transfer',
    ],

    'reports' => [
        '' => 'Attendance sheet',
        'attendance' => 'Attendance report',
        'lateness' => 'Lateness closing attendance report',
        'attendance-log' => 'Attendance log',
        'daily-present' => 'Daily present',
        'employees' => 'Employee report',
        'missing-details' => 'Missing details',
    ],

    // Query: questions and change requests about the HRMS (every login).
    'queries' => [
        '' => 'Query',
    ],

    'configs' => [
        '' => 'Attendance',
        'payroll' => 'Payroll',
        'recently-deleted' => 'Recently deleted',
        'activity-log' => 'Activity log',
        'menu' => 'Menu',
    ],
];
