<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Attendance\AttendanceImportController;
use App\Http\Controllers\Attendance\AttendanceRequestController;
use App\Http\Controllers\Attendance\CompanyHolidayController;
use App\Http\Controllers\Attendance\EmployeeReportController;
use App\Http\Controllers\Attendance\HolidayController;
use App\Http\Controllers\Attendance\LeaveBalanceController;
use App\Http\Controllers\Attendance\LeaveController;
use App\Http\Controllers\Attendance\LeaveTypeController;
use App\Http\Controllers\Attendance\MissingPunchController;
use App\Http\Controllers\Attendance\MonthlyAttendanceController;
use App\Http\Controllers\Attendance\RawDataController;
use App\Http\Controllers\Attendance\ShiftManagementController;
use App\Http\Controllers\Attendance\SmartAttendanceController;
use App\Http\Controllers\AttendanceSettingController;
use App\Http\Controllers\CompanyContextController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyImportController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\ComplianceTaskController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\BankDetailChangeController;
use App\Http\Controllers\EmployeeCodeChangeController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeEmailImportController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmployeeTransferController;
use App\Http\Controllers\FinanceAnnexureController;
use App\Http\Controllers\FinanceInvoiceController;
use App\Http\Controllers\FinanceInvoiceImportController;
use App\Http\Controllers\FinanceStatusController;
use App\Http\Controllers\FirmController;
use App\Http\Controllers\FirmDocumentController;
use App\Http\Controllers\FullAndFinalController;
use App\Http\Controllers\IdCardController;
use App\Http\Controllers\IdCardFormatController;
use App\Http\Controllers\JoiningFormController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\MenuSettingController;
use App\Http\Controllers\NewJoinerController;
use App\Http\Controllers\OfficeAttendanceController;
use App\Http\Controllers\OfficeComputerController;
use App\Http\Controllers\Payroll\BankTransferController;
use App\Http\Controllers\Payroll\BonusController;
use App\Http\Controllers\Payroll\CurrentSalaryController;
use App\Http\Controllers\Payroll\LoanController;
use App\Http\Controllers\Payroll\PayslipController;
use App\Http\Controllers\Payroll\SalaryAdjustmentController;
use App\Http\Controllers\Payroll\SalaryAdvanceController;
use App\Http\Controllers\Payroll\SalaryGenerateController;
use App\Http\Controllers\Payroll\SalaryRevisionController;
use App\Http\Controllers\Payroll\SalaryStructureController;
use App\Http\Controllers\Payroll\OtDetailsController;
use App\Http\Controllers\Payroll\TdsController;
use App\Http\Controllers\PayrollSettingController;
use App\Http\Controllers\PfController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QueryController;
use App\Http\Controllers\RecentlyDeletedController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\InterviewLetterController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SeparationController;
use App\Http\Controllers\SiteAttendanceController;
use App\Http\Controllers\SiteAuthController;
use App\Http\Controllers\SubDepartmentController;
use App\Http\Controllers\UserAccessController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified', 'throttle:app'])->name('dashboard');
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/context/companies', [CompanyContextController::class, 'index'])->name('context.companies');
    Route::post('/context/company', [CompanyContextController::class, 'update'])->name('context.company');
});
Route::get('/search', SearchController::class)->middleware(['auth', 'verified', 'throttle:60,1'])->name('search');

// The site attendance app site managers mark the day's attendance on, from their phone or a PC:
// its own sign-in (mobile number and PIN), apart from the HRMS.
Route::get('site/manifest.webmanifest', [SiteAttendanceController::class, 'manifest'])->middleware('throttle:60,1')->name('site.manifest');
Route::redirect('site', 'site/attendance');
Route::controller(SiteAuthController::class)->prefix('site')->group(function () {
    Route::get('login', 'create')->middleware('throttle:60,1')->name('site.login');
    Route::post('login', 'store')->middleware('throttle:20,1')->name('site.login.store');
    Route::post('logout', 'destroy')->middleware('auth')->name('site.logout');
});
Route::controller(SiteAttendanceController::class)->prefix('site')->middleware(['auth', 'verified', 'throttle:app'])->group(function () {
    Route::get('attendance', 'index')->name('site.attendance');
    Route::post('attendance', 'store')->name('site.attendance.store');
});

// The public joining form new employees fill in, from the link on Employee › New joiners.
Route::controller(JoiningFormController::class)->prefix('join/{token}')->where(['token' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('/', 'create')->middleware('throttle:60,1')->name('joining.create');
    Route::post('/', 'store')->middleware('throttle:10,1')->name('joining.store');
    // Save on each page of the form: what is filled in so far, for this browser.
    Route::post('draft', 'saveDraft')->middleware('throttle:30,1')->name('joining.draft');
    Route::get('draft/{field}', 'draftFile')->middleware('throttle:60,1')->where('field', '[a-z_]+')->name('joining.draft-file');
    Route::get('done', 'done')->middleware('throttle:60,1')->name('joining.done');
    Route::get('pf-form-11', 'pfDeclaration')->middleware('throttle:60,1')->name('joining.pf-form-11');
});

Route::middleware(['auth', 'verified', 'throttle:app'])->group(function () {
    Route::get('company/export', [CompanyController::class, 'export'])->name('company.export');
    Route::get('company/import/template', [CompanyImportController::class, 'template'])->name('company.import.template');
    Route::post('company/import', [CompanyImportController::class, 'store'])->name('company.import');
    // Firm: the firm's own details (admins, and users the director allows) and office attendance (the director only).
    Route::controller(FirmController::class)->prefix('firm')->group(function () {
        Route::get('/', 'show')->name('firm.index');
        Route::put('/', 'update')->name('firm.update');
        Route::post('test-mail', 'testMail')->name('firm.test-mail');
    });
    // Firm › Firm documents: the firm's certificates and registrations, kept private.
    Route::controller(FirmDocumentController::class)->prefix('firm/documents')->group(function () {
        Route::get('/', 'index')->name('firm.documents');
        Route::post('/', 'store')->name('firm.documents.store');
        Route::get('{document}', 'file')->name('firm.documents.file');
        Route::put('{document}', 'update')->name('firm.documents.update');
        Route::delete('{document}', 'destroy')->name('firm.documents.destroy');
    });
    // The logo, stamp and signature: shown on ID cards and letters to everyone who prints them.
    Route::get('firm-image/{image}', [FirmController::class, 'image'])->name('firm-image');
    // Old addresses.
    Route::redirect('company/firm', '/firm');
    Route::redirect('company/firm/office-attendance', '/firm/office-attendance');
    Route::controller(OfficeAttendanceController::class)->prefix('firm/office-attendance')->group(function () {
        Route::get('/', 'index')->name('firm.office-attendance');
        Route::put('requests/{deviceRequest}/approve', 'approve')->whereNumber('deviceRequest')->name('firm.office-attendance.approve');
        Route::put('requests/{deviceRequest}/reject', 'reject')->whereNumber('deviceRequest')->name('firm.office-attendance.reject');
        Route::delete('computers/{user}', 'reset')->whereNumber('user')->name('firm.office-attendance.reset');
    });
    Route::controller(OfficeComputerController::class)->prefix('company/office-computer')->group(function () {
        Route::get('/', 'show')->name('company.office-computer');
        Route::post('/', 'store')->name('company.office-computer.store');
    });
    Route::get('company/id-card-formats', [IdCardFormatController::class, 'index'])->name('company.id-card-formats');
    Route::post('company/id-card-formats', [IdCardFormatController::class, 'select'])->name('company.id-card-formats.select');
    Route::controller(UserAccessController::class)->prefix('company/user-access')->group(function () {
        Route::get('/', 'index')->name('company.user-access');
        Route::post('/', 'store')->name('company.user-access.store');
        Route::put('{user}', 'update')->name('company.user-access.update');
        Route::delete('{user}', 'destroy')->name('company.user-access.destroy');
        Route::get('{user}/pages', 'pages')->name('company.user-access.pages');
        Route::put('{user}/pages', 'savePages')->name('company.user-access.pages.update');
    });
    Route::resource('company', CompanyController::class)->only(['index', 'store', 'update', 'destroy']);

    Route::controller(SubDepartmentController::class)->prefix('employees/departments')->group(function () {
        Route::get('/', 'index')->name('employees.departments');
        Route::get('export/{format}', 'export')->name('employees.departments.export');
        Route::post('/', 'store')->name('employees.departments.store');
        Route::put('{subDepartment}', 'update')->name('employees.departments.update');
        Route::delete('{subDepartment}', 'destroy')->name('employees.departments.destroy');
    });

    Route::controller(PositionController::class)->prefix('employees/positions')->group(function () {
        Route::get('/', 'index')->name('employees.positions');
        Route::post('/', 'store')->name('employees.positions.store');
        Route::put('{position}', 'update')->name('employees.positions.update');
        Route::delete('{position}', 'destroy')->name('employees.positions.destroy');
    });

    Route::prefix('employees')->group(function () {
        Route::controller(EmployeeController::class)->group(function () {
            Route::get('/', 'index')->name('employees.index');
            Route::get('create', 'create')->name('employees.create');
            Route::post('/', 'store')->name('employees.store');
            Route::get('export/{format}', 'export')->name('employees.export');
            Route::get('export-full', 'exportFull')->name('employees.export-full');
            Route::post('bulk', 'bulk')->name('employees.bulk');
            Route::post('columns', 'toggleColumn')->name('employees.columns');
        });

        Route::post('import', [EmployeeImportController::class, 'store'])->name('employees.import');
        Route::post('emails/import', [EmployeeEmailImportController::class, 'store'])->name('employees.emails.import');
        Route::get('import/template/{company}', [EmployeeImportController::class, 'template'])->name('employees.import.template');
        Route::get('import/{run}', [EmployeeImportController::class, 'status'])->name('employees.import.status');

        Route::controller(NewJoinerController::class)->prefix('joiners')->group(function () {
            Route::get('/', 'index')->name('employees.joiners');
            Route::get('export/{format}', 'export')->whereIn('format', ['xlsx', 'csv'])->name('employees.joiners.export');
            Route::post('link', 'renewLink')->name('employees.joiners.link');
            Route::post('link/off', 'disableLink')->name('employees.joiners.link.disable');
            Route::delete('{joiner}', 'destroy')->whereUuid('joiner')->name('employees.joiners.destroy');
            Route::get('{joiner}/files/{file}', 'file')->whereUuid('joiner')->name('employees.joiners.file');
        });

        Route::controller(IdCardController::class)->prefix('id-cards')->group(function () {
            Route::get('/', 'index')->name('employees.id-cards');
            Route::post('/', 'store')->name('employees.id-cards.store');
            Route::get('{employee}', 'show')->whereUuid('employee')->name('employees.id-cards.show');
            Route::put('{employee}', 'update')->whereUuid('employee')->name('employees.id-cards.update');
            Route::delete('{employee}', 'destroy')->whereUuid('employee')->name('employees.id-cards.destroy');
            Route::post('{employee}/assign', 'assignToday')->whereUuid('employee')->name('employees.id-cards.assign');
        });

        Route::controller(SeparationController::class)->prefix('separations')->group(function () {
            Route::get('/', 'index')->name('employees.separations');
            Route::post('/', 'store')->name('employees.separations.store');
            Route::put('{employee}', 'update')->whereUuid('employee')->name('employees.separations.update');
            Route::delete('{employee}', 'destroy')->whereUuid('employee')->name('employees.separations.destroy');
        });

        Route::controller(LetterController::class)->prefix('letters')->group(function () {
            Route::get('/', 'index')->name('employees.letters');
            Route::post('print', 'print')->name('employees.letters.print');
            Route::post('email', 'email')->name('employees.letters.email');
        });

        Route::controller(FullAndFinalController::class)->prefix('full-final')->group(function () {
            Route::get('/', 'index')->name('employees.full-final');
            Route::post('{employee}', 'save')->whereUuid('employee')->name('employees.full-final.save');
        });

        // Employee code changes: an admin asks, the director approves (EmployeeCodeChangeController).
        Route::get('code-changes', [EmployeeCodeChangeController::class, 'index'])->name('employees.code-changes');
        Route::put('code-changes/{change}/approve', [EmployeeCodeChangeController::class, 'approve'])->whereNumber('change')->name('employees.code-changes.approve');
        Route::put('code-changes/{change}/reject', [EmployeeCodeChangeController::class, 'reject'])->whereNumber('change')->name('employees.code-changes.reject');

        // Bank account changes: held until the director approves them (BankDetailChangeController).
        Route::get('bank-changes', [BankDetailChangeController::class, 'index'])->name('employees.bank-changes');
        Route::put('bank-changes/{change}/approve', [BankDetailChangeController::class, 'approve'])->whereNumber('change')->name('employees.bank-changes.approve');
        Route::put('bank-changes/{change}/reject', [BankDetailChangeController::class, 'reject'])->whereNumber('change')->name('employees.bank-changes.reject');

        Route::controller(EmployeeController::class)->prefix('{employee}')->whereUuid('employee')->group(function () {
            Route::get('/', 'show')->name('employees.show');
            Route::get('edit', 'edit')->name('employees.edit');
            Route::put('/', 'update')->name('employees.update');
            Route::delete('/', 'destroy')->name('employees.destroy');
            Route::patch('status', 'toggleStatus')->name('employees.status');
            Route::put('separation', 'separate')->name('employees.separation');
            Route::get('files/{file}', 'file')->name('employees.file');
            Route::get('letters/{letter}', 'letter')->name('employees.letter');
            Route::get('transfer', [EmployeeTransferController::class, 'create'])->name('employees.transfer');
            Route::post('transfer', [EmployeeTransferController::class, 'store'])->name('employees.transfer.store');
            Route::get('pf-form-11', 'pfDeclaration')->name('employees.pf-form-11');
            Route::post('code', [EmployeeCodeChangeController::class, 'store'])->name('employees.code-changes.store');
        });
    });

    Route::controller(MonthlyAttendanceController::class)->prefix('attendance')->group(function () {
        Route::get('/', 'index')->name('attendance.index');
        Route::post('monthly/time', 'setTime')->name('attendance.monthly.time');
        Route::post('monthly/leave', 'setLeave')->name('attendance.monthly.leave');
        Route::post('monthly/coff', 'useCompOff')->name('attendance.monthly.coff');
        Route::post('monthly/reset', 'reset')->name('attendance.monthly.reset');
    });
    Route::controller(AttendanceRequestController::class)->prefix('attendance/requests')->group(function () {
        Route::get('/', 'index')->name('attendance.requests');
        Route::post('/', 'store')->name('attendance.requests.store');
        Route::put('{attendanceRequest}/approve', 'approve')->name('attendance.requests.approve');
        Route::put('{attendanceRequest}/reject', 'reject')->name('attendance.requests.reject');
        Route::delete('{attendanceRequest}', 'destroy')->name('attendance.requests.destroy');
    });
    Route::get('attendance/missing-punch', [MissingPunchController::class, 'index'])->name('attendance.missing-punch');
    Route::get('attendance/shifts', [ShiftManagementController::class, 'index'])->name('attendance.shifts');
    Route::post('attendance/shifts/{company}', [ShiftManagementController::class, 'store'])->name('attendance.shifts.store');
    Route::get('attendance/employee-report', [EmployeeReportController::class, 'index'])->name('attendance.employee-report');

    Route::get('attendance/import/template', [AttendanceImportController::class, 'template'])->name('attendance.import.template');
    Route::post('attendance/import', [AttendanceImportController::class, 'store'])->name('attendance.import');
    Route::controller(RawDataController::class)->prefix('attendance/raw-data')->group(function () {
        Route::get('/', 'index')->name('attendance.raw-data');
        Route::post('/', 'store')->name('attendance.raw-data.store');
        Route::post('correct', 'correct')->name('attendance.raw-data.correct');
        Route::get('export/{format}', 'export')->name('attendance.raw-data.export');
        Route::patch('{attendance}', 'update')->name('attendance.raw-data.update');
        Route::delete('{attendance}', 'destroy')->name('attendance.raw-data.destroy');
        Route::patch('{attendance}/lock', 'toggleLock')->name('attendance.raw-data.lock');
    });

    Route::get('attendance/smart', [SmartAttendanceController::class, 'index'])->name('attendance.smart');
    Route::post('attendance/smart', [SmartAttendanceController::class, 'store'])->name('attendance.smart.store');

    Route::prefix('attendance/leave')->group(function () {
        Route::controller(LeaveController::class)->group(function () {
            Route::get('/', 'index')->name('attendance.leave');
            Route::post('/', 'store')->name('attendance.leave.store');
            Route::get('export/{format}', 'export')->name('attendance.leave.export');
            Route::put('{leave}/approve', 'approve')->whereUuid('leave')->name('attendance.leave.approve');
            Route::put('{leave}/reject', 'reject')->whereUuid('leave')->name('attendance.leave.reject');
            Route::delete('{leave}', 'destroy')->whereUuid('leave')->name('attendance.leave.destroy');
            Route::get('{leave}/hard-copy', 'hardCopy')->whereUuid('leave')->name('attendance.leave.hard-copy');
        });

        Route::controller(LeaveBalanceController::class)->prefix('balance')->group(function () {
            Route::get('/', 'index')->name('attendance.leave.balance');
            Route::get('export', 'export')->name('attendance.leave.balance.export');
            Route::put('{employee}/{leaveType}', 'update')->name('attendance.leave.balance.update');
        });

        Route::controller(LeaveTypeController::class)->prefix('types')->group(function () {
            Route::get('/', 'index')->name('attendance.leave.types');
            Route::post('/', 'store')->name('attendance.leave.types.store');
            Route::put('{leaveType}', 'update')->name('attendance.leave.types.update');
            Route::delete('{leaveType}', 'destroy')->name('attendance.leave.types.destroy');
        });

        Route::controller(HolidayController::class)->prefix('holiday-list')->group(function () {
            Route::get('/', 'index')->name('attendance.leave.holiday-list');
            Route::post('/', 'store')->name('attendance.leave.holiday-list.store');
            Route::put('{holiday}', 'update')->name('attendance.leave.holiday-list.update');
            Route::delete('{holiday}', 'destroy')->name('attendance.leave.holiday-list.destroy');
        });

        Route::controller(CompanyHolidayController::class)->prefix('holidays')->group(function () {
            Route::get('/', 'index')->name('attendance.leave.holidays');
            Route::post('/', 'store')->name('attendance.leave.holidays.store');
            Route::delete('{company}/{holiday}', 'destroy')->name('attendance.leave.holidays.destroy');
        });
    });

    Route::prefix('payroll')->group(function () {
        Route::controller(SalaryGenerateController::class)->group(function () {
            Route::get('/', 'index')->name('payroll.index');
            Route::post('/', 'store')->name('payroll.generate');
            Route::get('approval/{sheet}', 'approval')->name('payroll.approval');
            Route::get('chart/{sheet}', 'chartPage')->name('payroll.chart');
            Route::get('chart/{sheet}/export', 'export')->name('payroll.chart.export');
            Route::get('chart/{sheet}/wage-sheet', 'wageSheet')->name('payroll.wage-sheet');
            Route::get('export/{format}', 'exportList')->name('payroll.export');
            Route::put('approval/{sheet}', 'approve')->name('payroll.approve');
            Route::put('approval/{sheet}/undo', 'unapprove')->name('payroll.unapprove');
            Route::put('sheets/{sheet}/paid-date', 'paidDate')->name('payroll.paid-date');
            Route::delete('sheets/{sheet}', 'destroy')->name('payroll.destroy');
        });

        // Bank Transfer moved to Finance.
        Route::redirect('bank', '/finance/bank');

        Route::controller(PayslipController::class)->group(function () {
            Route::get('salaries', 'index')->name('payroll.salaries');
            Route::get('salaries/export/{format}', 'export')->name('payroll.salaries.export');
            Route::get('salaries/download', 'download')->name('payroll.salaries.download');
            Route::post('salaries/email', 'emailAll')->name('payroll.salaries.email');
            Route::get('payslips/{payslip}', 'show')->name('payroll.payslips.show');
            Route::get('payslips/{payslip}/pdf', 'pdf')->name('payroll.payslips.pdf');
            Route::post('payslips/{payslip}/email', 'email')->name('payroll.payslips.email');
            Route::put('payslips/{payslip}/regenerate', 'regenerate')->name('payroll.payslips.regenerate');
        });

        Route::controller(SalaryAdvanceController::class)->prefix('advances')->group(function () {
            Route::get('/', 'index')->name('payroll.advances');
            Route::post('/', 'store')->name('payroll.advances.store');
            Route::get('export/{format}', 'export')->name('payroll.advances.export');
            Route::put('{advance}', 'update')->name('payroll.advances.update');
            Route::delete('{advance}', 'destroy')->name('payroll.advances.destroy');
            Route::get('{advance}/attachment', 'attachment')->name('payroll.advances.attachment');
        });

        Route::controller(SalaryAdjustmentController::class)->prefix('adjustments')->group(function () {
            Route::get('/', 'index')->name('payroll.adjustments');
            Route::post('/', 'store')->name('payroll.adjustments.store');
            Route::get('export/{format}', 'export')->name('payroll.adjustments.export');
            Route::get('template', 'template')->name('payroll.adjustments.template');
            Route::post('upload', 'upload')->name('payroll.adjustments.upload');
            Route::put('{adjustment}', 'update')->name('payroll.adjustments.update');
            Route::delete('{adjustment}', 'destroy')->name('payroll.adjustments.destroy');
        });

        Route::controller(LoanController::class)->prefix('loans')->group(function () {
            Route::get('/', 'index')->name('payroll.loans');
            Route::post('/', 'store')->name('payroll.loans.store');
            Route::get('export/{format}', 'export')->name('payroll.loans.export');
            Route::put('{loan}', 'update')->name('payroll.loans.update');
            Route::delete('{loan}', 'destroy')->name('payroll.loans.destroy');
            Route::get('{loan}/attachment', 'attachment')->name('payroll.loans.attachment');
        });

        Route::controller(SalaryRevisionController::class)->prefix('revisions')->group(function () {
            Route::get('/', 'index')->name('payroll.revisions');
            Route::get('export/{format}', 'export')->name('payroll.revisions.export');
            Route::get('create/{employee}', 'create')->name('payroll.revisions.create');
            Route::post('create/{employee}', 'store')->name('payroll.revisions.store');
            Route::put('{revision}/apply', 'apply')->name('payroll.revisions.apply');
            Route::put('{revision}/cancel', 'cancel')->name('payroll.revisions.cancel');
        });

        Route::get('current', [CurrentSalaryController::class, 'index'])->name('payroll.current');
        Route::get('current/export/{format}', [CurrentSalaryController::class, 'export'])->name('payroll.current.export');

        Route::view('calculator', 'payroll.calculator')->name('payroll.calculator');

        Route::controller(SalaryStructureController::class)->prefix('structure')->group(function () {
            Route::get('/', 'index')->name('payroll.structure');
            Route::post('/', 'store')->name('payroll.structure.store');
            Route::get('template/{company}', 'template')->name('payroll.structure.template');
            Route::get('uploads/{upload}', 'download')->name('payroll.structure.download');
            Route::delete('uploads/{upload}', 'destroy')->name('payroll.structure.destroy');
        });

        Route::controller(OtDetailsController::class)->prefix('ot-details')->group(function () {
            Route::get('/', 'index')->name('payroll.ot-details');
            Route::get('{report}', 'download')->name('payroll.ot-details.download');
        });

        Route::controller(TdsController::class)->prefix('tds')->group(function () {
            Route::get('/', 'index')->name('payroll.tds');
            Route::get('export/{format}', 'export')->whereIn('format', ['csv', 'xlsx'])->name('payroll.tds.export');
            Route::post('{employee}', 'setMonthly')->name('payroll.tds.override');
        });

        Route::controller(BonusController::class)->prefix('bonus')->group(function () {
            Route::get('/', 'index')->name('payroll.bonus');
            Route::post('/', 'generate')->name('payroll.bonus.generate');
            Route::put('{sheet}', 'update')->name('payroll.bonus.update');
            Route::post('{sheet}/approve', 'approve')->name('payroll.bonus.approve');
            Route::post('{sheet}/unapprove', 'unapprove')->name('payroll.bonus.unapprove');
            Route::delete('{sheet}', 'destroy')->name('payroll.bonus.destroy');
            Route::get('{sheet}/export/{format}', 'export')->whereIn('format', ['csv', 'xlsx'])->name('payroll.bonus.export');
        });
    });

    Route::controller(DocumentController::class)->prefix('documents')->group(function () {
        Route::get('/', 'index')->name('documents.index');
        Route::get('files/{file}', 'file')->name('documents.file');
        Route::delete('files/{file}', 'destroy')->name('documents.destroy');
        Route::get('{slot}', 'show')->name('documents.show');
        Route::post('{slot}/upload', 'upload')->name('documents.upload');
        Route::put('{slot}/assign', 'assign')->name('documents.assign');
    });

    Route::controller(ComplianceTaskController::class)->prefix('compliance/to-do')->group(function () {
        Route::get('/', 'index')->name('compliance.to-do');
        Route::post('/', 'store')->name('compliance.tasks.store');
        Route::post('bulk', 'bulk')->name('compliance.tasks.bulk');
        Route::patch('{task}', 'update')->name('compliance.tasks.update');
        Route::post('{task}/complete', 'complete')->name('compliance.tasks.complete');
        Route::post('{task}/reopen', 'reopen')->name('compliance.tasks.reopen');
        Route::delete('{task}', 'destroy')->name('compliance.tasks.destroy');
    });

    Route::controller(ComplianceController::class)->prefix('compliance')->group(function () {
        Route::get('/', 'index')->name('compliance.index');
        Route::get('print', 'bundle')->name('compliance.print');
        Route::post('print/email', 'email')->name('compliance.print.email');
        Route::get('forms/{company}/{form}', 'show')->name('compliance.forms.show');
        Route::post('forms/{company}/{form}/entries', 'storeEntries')->name('compliance.forms.entries');
        Route::post('forms/{company}/{form}/values', 'storeValues')->name('compliance.forms.values');
        Route::get('forms/{company}/{form}/signed-copy/{period}', 'signedCopy')->name('compliance.forms.signed-copy');
        Route::delete('entries/{entry}', 'destroyEntry')->name('compliance.entries.destroy');
        Route::post('forms/{company}/examinations', 'storeExamination')->name('compliance.examinations.store');
        Route::put('examinations/{examination}', 'updateExamination')->name('compliance.examinations.update');
        Route::delete('examinations/{examination}', 'destroyExamination')->name('compliance.examinations.destroy');
        Route::get('examinations/{examination}/signed-copy', 'examinationCopy')->name('compliance.examinations.signed-copy');
    });

    Route::get('reports', [ReportController::class, 'sheet'])->name('reports.index');
    foreach (['attendance', 'lateness', 'attendance-log', 'daily-present', 'employees', 'missing-details'] as $report) {
        Route::get("reports/{$report}", [ReportController::class, 'show'])->defaults('report', $report)->name("reports.{$report}");
    }

    Route::get('configs', [AttendanceSettingController::class, 'index'])->name('configs.index');
    Route::get('configs/activity-log', ActivityLogController::class)->name('configs.activity-log');
    Route::get('configs/menu', [MenuSettingController::class, 'index'])->name('configs.menu');
    Route::put('configs/menu', [MenuSettingController::class, 'update'])->name('configs.menu.update');
    Route::controller(RecentlyDeletedController::class)->prefix('configs/recently-deleted')->group(function () {
        Route::get('/', 'index')->name('configs.recently-deleted');
        Route::post('{type}/restore', 'restoreMany')->name('recently-deleted.restore-many');
        Route::post('{type}/{id}', 'restore')->whereNumber('id')->name('recently-deleted.restore');
        Route::delete('{type}/{id}', 'destroy')->whereNumber('id')->name('recently-deleted.destroy');
    });
    Route::put('configs/attendance/{company}', [AttendanceSettingController::class, 'update'])->name('configs.attendance.update');

    Route::controller(PayrollSettingController::class)->prefix('configs/payroll')->group(function () {
        Route::get('/', 'index')->name('configs.payroll');
        Route::put('{company}', 'update')->whereUuid('company')->name('configs.payroll.update');
        Route::post('rules', 'storeRule')->name('configs.payroll.rules.store');
        Route::put('rules/{rule}', 'updateRule')->name('configs.payroll.rules.update');
        Route::delete('rules/{rule}', 'destroyRule')->name('configs.payroll.rules.destroy');
    });

    // Finance › Bank Transfer: the salary bank file (it was Payroll › Bank Transfer).
    Route::controller(BankTransferController::class)->prefix('finance/bank')->group(function () {
        Route::get('/', 'index')->name('finance.bank');
        Route::get('check', 'check')->name('finance.bank.check');
        Route::post('/', 'store')->name('finance.bank.store');
        Route::get('{payment}', 'show')->whereUuid('payment')->name('finance.bank.show');
        Route::get('{payment}/download/{format}', 'download')->whereUuid('payment')->whereIn('format', ['xlsx', 'txt'])->name('finance.bank.download');
        Route::put('{payment}/cancel', 'cancel')->whereUuid('payment')->name('finance.bank.cancel');
    });

    // Money › PF: the PF sheet and ECR file of a company for a month.
    // Query: everyone's questions and change requests about the HRMS, read by Claude, approved by the director.
    Route::controller(QueryController::class)->prefix('queries')->group(function () {
        Route::get('/', 'index')->name('queries.index');
        Route::post('/', 'store')->name('queries.store');
        Route::get('{query}', 'show')->name('queries.show');
        Route::get('{query}/state', 'state')->name('queries.state');
        Route::post('{query}/answer', 'answer')->name('queries.answer');
        Route::post('{query}/detail', 'detail')->name('queries.detail');
        Route::post('{query}/retry', 'retry')->name('queries.retry');
        Route::post('{query}/decide', 'decide')->name('queries.decide');
    });

    // Recruitment › Resume: candidates' resumes, read into their details and found again by any of them.
    Route::controller(InterviewLetterController::class)->prefix('interview')->group(function () {
        Route::get('/', 'index')->name('interview.index');
        Route::post('letter', 'letter')->name('interview.letter');
    });

    Route::controller(ResumeController::class)->prefix('recruitment')->group(function () {
        Route::get('/', 'index')->name('recruitment.index');
        Route::post('/', 'store')->name('recruitment.store');
        Route::post('bulk', 'bulk')->name('recruitment.bulk');
        Route::post('candidates', 'candidates')->name('recruitment.candidates');
        Route::get('candidates/template', 'candidatesTemplate')->name('recruitment.candidates.template');
        Route::get('{resume}', 'show')->whereUuid('resume')->name('recruitment.show');
        Route::get('{resume}/edit', 'edit')->whereUuid('resume')->name('recruitment.edit');
        Route::put('{resume}', 'update')->whereUuid('resume')->name('recruitment.update');
        Route::get('{resume}/file', 'file')->whereUuid('resume')->name('recruitment.file');
        Route::post('{resume}/read-again', 'reread')->whereUuid('resume')->name('recruitment.reread');
        Route::delete('{resume}', 'destroy')->whereUuid('resume')->name('recruitment.destroy');
    });

    Route::get('pf', [PfController::class, 'index'])->name('pf.index');
    Route::get('pf/{company}/download/{format}', [PfController::class, 'download'])->whereIn('format', ['xlsx', 'pdf', 'ecr'])->name('pf.download');

    // Finance › Invoice: one invoice for every company (App\Services\Finance\MasterInvoice).
    // Finance › Invoice › Import Invoices: many invoices from one Excel sheet.
    // Finance › Annexure: the annexures sent with invoices.
    Route::controller(FinanceAnnexureController::class)->prefix('finance/annexures')->group(function () {
        Route::get('/', 'index')->name('finance.annexures');
        Route::get('new', 'create')->name('finance.annexures.create');
        Route::post('upload', 'upload')->name('finance.annexures.upload');
        Route::post('/', 'store')->name('finance.annexures.store');
        Route::get('{annexure}', 'show')->whereNumber('annexure')->name('finance.annexures.show');
        Route::get('{annexure}/print', 'print')->whereNumber('annexure')->name('finance.annexures.print');
        Route::get('{annexure}/edit', 'edit')->whereNumber('annexure')->name('finance.annexures.edit');
        Route::put('{annexure}', 'update')->whereNumber('annexure')->name('finance.annexures.update');
        Route::get('{annexure}/download', 'download')->whereNumber('annexure')->name('finance.annexures.download');
        Route::delete('{annexure}', 'destroy')->whereNumber('annexure')->name('finance.annexures.destroy');
    });

    // Finance › Status Invoice: the bill tracker (what each invoice was paid).
    // Finance › Expense Sheet: each client's sales, costs and gross profit for a month, and the office expenses.
    Route::controller(\App\Http\Controllers\FinanceExpenseController::class)->prefix('finance/expenses')->group(function () {
        Route::get('/', 'index')->name('finance.expenses');
        Route::post('/', 'save')->name('finance.expenses.save');
        Route::get('download', 'download')->name('finance.expenses.download');
    });

    Route::controller(FinanceStatusController::class)->prefix('finance/status')->group(function () {
        Route::get('/', 'index')->name('finance.status');
        Route::get('download', 'download')->name('finance.status.download');
        Route::post('import', 'import')->name('finance.status.import');
        Route::put('{invoice}', 'update')->whereNumber('invoice')->name('finance.status.update');
    });

    Route::get('finance/import/template', [FinanceInvoiceImportController::class, 'template'])->name('finance.import.template');
    Route::post('finance/import', [FinanceInvoiceImportController::class, 'store'])->name('finance.import');
    Route::controller(FinanceInvoiceController::class)->prefix('finance')->group(function () {
        Route::get('/', 'index')->name('finance.index');
        Route::get('new', 'create')->name('finance.create');
        Route::post('/', 'store')->name('finance.store');
        Route::get('{invoice}', 'show')->whereNumber('invoice')->name('finance.show');
        Route::get('{invoice}/print', 'print')->whereNumber('invoice')->name('finance.print');
        Route::get('{invoice}/edit', 'edit')->whereNumber('invoice')->name('finance.edit');
        Route::put('{invoice}', 'update')->whereNumber('invoice')->name('finance.update');
        Route::get('{invoice}/download', 'download')->whereNumber('invoice')->name('finance.download');
        Route::delete('{invoice}', 'destroy')->whereNumber('invoice')->name('finance.destroy');
    });

    // Every other section tab renders a placeholder page until its module is built.
    // Names given with ->name() aren't indexed until the lookups are refreshed.
    Route::getRoutes()->refreshNameLookups();

    foreach (config('navigation') as $section => $tabs) {
        foreach ($tabs as $key => $label) {
            $name = $section.'.'.($key === '' ? 'index' : $key);

            if (! Route::has($name)) {
                Route::view(trim("{$section}/{$key}", '/'), 'placeholder', ['title' => $label, 'section' => $section])->name($name);
            }
        }
    }
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
