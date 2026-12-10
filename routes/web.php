<?php

use App\Exports\QuestionExport;
use App\Http\Controllers\AccessController;
use App\Http\Controllers\AuditReportController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExcelImportController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\VersionController;
use Illuminate\Support\Facades\Route;

// Preview PDF in browser
// Route::get('/audit-report/preview', [AuditReportController::class, 'previewPdf'])->name('audit.report.preview');

// Route::get('/audit-report/pdf', [AuditReportController::class, 'downloadPdf'])->name('audit.report.pdf');
// Route::get('/audit-report', [AuditReportController::class, 'showReport'])->name('audit.report');
// Route::get('/audit-pdf-report', [AuditReportController::class, 'showPDFReport'])->name('audit.pdf.report');

// The site root is the admin panel: guests are sent on to the login page by the auth middleware.
Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Where login, the site root and the logo lead: Audits for Administrators,
    // the Overview for other roles, otherwise a "No access yet" page.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Submitted audits and their reports: Administrators only since 2026-12-11
    // (view-audits), until the client says who else may see them. The list was
    // outside this group before, open to guests.
    Route::get('/audits', [AuditReportController::class, 'index'])->middleware('can:view-audits')->name('audit.index');
    Route::get('/static-report', [AuditReportController::class, 'staticReport'])->middleware('can:view-audits')->name('audit.report.static');
    Route::get('/audit/{id}/report', [AuditReportController::class, 'showReport'])->middleware('can:view-audits')->name('audit.report.show');
    Route::get('/audit/{id}/pdf', [AuditReportController::class, 'showPDFReport'])->middleware('can:view-audits')->name('audit.report.pdf.show');
    Route::get('/audit/{id}/download', [AuditReportController::class, 'downloadPdf'])->middleware('can:view-audits')->name('audit.download');

    // Database management routes each check one permission with can: (Week 4).
    // The gates and the matrix they follow are in config/database-management.php.

    // Database management, Weeks 2 and 3: import a CSV or Excel file in steps
    // (upload, map, dry run, commit as a version), and export the question set
    // as CSV or Excel.
    Route::get('/questions/import', [ExcelImportController::class, 'showImportForm'])->middleware('can:import-export')->name('questions.import.show');
    Route::post('/questions/import', [ExcelImportController::class, 'import'])->middleware('can:import-export')->name('questions.import.store');
    Route::get('/questions/import/map', [ExcelImportController::class, 'showMapping'])->middleware('can:import-export')->name('questions.import.map');
    Route::post('/questions/import/map', [ExcelImportController::class, 'storeMapping'])->middleware('can:import-export')->name('questions.import.map.store');
    Route::get('/questions/import/check', [ExcelImportController::class, 'showCheck'])->middleware('can:import-export')->name('questions.import.check');
    Route::post('/questions/import/resolve', [ExcelImportController::class, 'resolve'])->middleware('can:import-export')->name('questions.import.resolve');
    Route::post('/questions/import/save', [ExcelImportController::class, 'save'])->middleware('can:import-export')->name('questions.import.save');
    Route::get('/questions/export/{format}', [QuestionController::class, 'export'])
        ->whereIn('format', array_keys(QuestionExport::FORMATS))
        ->middleware('can:import-export')
        ->name('questions.export');

    // Database management, Week 1: the question bank. {id} is digits only,
    // so it can never capture /questions/import. The edit page is read only
    // without edit-questions.
    Route::get('/questions', [QuestionController::class, 'index'])->middleware('can:view-questions')->name('questions.index');
    Route::get('/questions/create', [QuestionController::class, 'create'])->middleware('can:edit-questions')->name('questions.create');
    Route::post('/questions', [QuestionController::class, 'store'])->middleware('can:edit-questions')->name('questions.store');
    Route::get('/questions/{id}/edit', [QuestionController::class, 'edit'])->whereNumber('id')->middleware('can:view-questions')->name('questions.edit');
    Route::put('/questions/{id}', [QuestionController::class, 'update'])->whereNumber('id')->middleware('can:edit-questions')->name('questions.update');
    Route::patch('/questions/{id}/retire', [QuestionController::class, 'retire'])->whereNumber('id')->middleware('can:retire-questions')->name('questions.retire');
    Route::patch('/questions/{id}/reactivate', [QuestionController::class, 'reactivate'])->whereNumber('id')->middleware('can:retire-questions')->name('questions.reactivate');
    Route::delete('/questions/{id}', [QuestionController::class, 'destroy'])->whereNumber('id')->middleware('can:delete-questions')->name('questions.destroy');

    // Database management overview: live numbers and each capability's progress.
    Route::get('/overview', [OverviewController::class, 'index'])->middleware('can:view-questions')->name('overview.index');

    // Database management, Week 3: version history. {id} is the version's row
    // id; the page shows its number (v12).
    Route::get('/versions', [VersionController::class, 'index'])->middleware('can:view-questions')->name('versions.index');
    Route::get('/versions/{id}', [VersionController::class, 'show'])->whereNumber('id')->middleware('can:view-questions')->name('versions.show');
    Route::post('/versions/{id}/restore', [VersionController::class, 'restore'])->whereNumber('id')->middleware('can:restore-versions')->name('versions.restore');

    // Database management, Week 4: the audit trail, and Access (the permission
    // matrix; roles given, changed and removed), for Administrators only. {id}
    // is the role row's id.
    Route::get('/audit-trail', [AuditTrailController::class, 'index'])->middleware('can:view-audit-trail')->name('audit-trail.index');
    Route::get('/access', [AccessController::class, 'index'])->middleware('can:manage-roles')->name('access.index');
    Route::post('/access', [AccessController::class, 'store'])->middleware('can:manage-roles')->name('access.store');
    Route::patch('/access/{id}', [AccessController::class, 'update'])->whereNumber('id')->middleware('can:manage-roles')->name('access.update');
    Route::delete('/access/{id}', [AccessController::class, 'destroy'])->whereNumber('id')->middleware('can:manage-roles')->name('access.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__ . '/auth.php';
