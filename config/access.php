<?php

/*
|--------------------------------------------------------------------------
| Roles and access
|--------------------------------------------------------------------------
|
| The director sees and does everything. Admins see every company and can
| delete; only the director sets what each user and admin can open (none /
| read only / read & write per tab, see App\Support\PageAccess), admins
| having every tab until limited. Users see only the companies assigned to
| them and cannot delete. Seats are the active accounts allowed per role.
|
*/

return [
    // Active logins allowed per role; null = no limit.
    'seats' => ['director' => 2, 'admin' => 2, 'user' => null],

    // Company › User access, where the director sets what each user and admin can open (App\Support\PageAccess).
    // Admins can open it only while there is no director, to make one.
    'director_only' => ['company.user-access*'],

    // The director alone, always: the firm's office attendance and computer approvals; undoing a month's salary
    // approval, and approving a year's bonus and undoing it; and a changed employee bank account
    // (App\Models\BankDetailChange), which is where the salary goes. (A month's salary is approved by the director
    // or an admin: see admin_only.)
    'director_strict' => [
        'firm.office-attendance*',
        'payroll.unapprove', 'payroll.bonus.approve', 'payroll.bonus.unapprove',
        'employees.bank-changes.approve', 'employees.bank-changes.reject',
    ],

    // What the shared demo login may not do: send email (it would go from the firm's real mail accounts).
    'not_for_demo' => ['employees.letters.email', 'payroll.payslips.email', 'payroll.salaries.email', 'firm.test-mail', 'compliance.print.email'],

    // Company › Office computer: every admin and user sets their own (never the director, who signs in anywhere).
    'own_computer' => ['company.office-computer*'],

    // Pages every login can use, whatever the director has set (Query: anyone can ask).
    'everyone' => ['queries.*'],

    // Tabs users don't get unless the director gives them access (the others default to read & write).
    'restricted' => [
        'firm.index', 'firm.documents', 'company.id-card-formats', 'company.devices', 'finance.index',
        // The salary bank file is what actually sends the money.
        'finance.bank',
        // Every worker's CTC.
        'finance.annexures',
        // What every client has paid.
        'finance.status',
        // Every client's sales, costs and margin.
        'finance.expenses',
        // Every worker's UAN and PF wages.
        'pf.index',
        // Candidates' resumes: their phone numbers, addresses and dates of birth.
        'recruitment.index',
        // Interview call letters to candidates.
        'interview.index',
        'configs.recently-deleted', 'configs.activity-log', 'configs.menu',
    ],

    // Routes (by name) only admins and the director can use, whatever access a user has.
    'admin_only' => [
        'company.store', 'company.update', 'company.destroy', 'recently-deleted.*',
        // Approving a month's salary: the director or an admin (undoing it stays the director's, director_strict).
        'payroll.approve',
        // Every employee's details with Aadhar, PAN and bank numbers in full.
        'employees.export-full',
        // Employee codes: an admin asks, the director approves.
        'employees.code-changes*',
        // The holiday master list is shared by every company.
        'attendance.leave.holiday-list.store', 'attendance.leave.holiday-list.update',
    ],

    // POSTs that only open something to read, allowed on a read-only tab.
    'read_posts' => ['employees.letters.print'],

    // Configs › Activity log entries older than this are removed (daily model:prune).
    'activity_retention_days' => 730,
];
