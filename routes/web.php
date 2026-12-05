<?php

use App\Exports\QuestionExport;
use App\Http\Controllers\AuditReportController;
use App\Http\Controllers\ExcelImportController;
use App\Http\Controllers\OverviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\VersionController;
use Illuminate\Support\Facades\Route;

// Audit listing page
Route::get('/audits', [AuditReportController::class, 'index'])->name('audit.index');

// Preview PDF in browser
// Route::get('/audit-report/preview', [AuditReportController::class, 'previewPdf'])->name('audit.report.preview');

// Route::get('/audit-report/pdf', [AuditReportController::class, 'downloadPdf'])->name('audit.report.pdf');
// Route::get('/audit-report', [AuditReportController::class, 'showReport'])->name('audit.report');
// Route::get('/audit-pdf-report', [AuditReportController::class, 'showPDFReport'])->name('audit.pdf.report');

// The site root is the admin panel: guests are sent on to the login page by the auth middleware.
Route::redirect('/', '/dashboard');

Route::middleware(['auth', 'verified'])->group(function () {
    // Audit specific routes (with ID)
    Route::get('/static-report', [AuditReportController::class, 'staticReport'])->name('audit.report.static');
    Route::get('/audit/{id}/report', [AuditReportController::class, 'showReport'])->name('audit.report.show');
    Route::get('/audit/{id}/pdf', [AuditReportController::class, 'showPDFReport'])->name('audit.report.pdf.show');
    Route::get('/audit/{id}/download', [AuditReportController::class, 'downloadPdf'])->name('audit.download');

    Route::get('/dashboard', [AuditReportController::class, 'index'])->name('dashboard');

    // Database management, Weeks 2 and 3: import a CSV or Excel file in steps
    // (upload, map, dry run, commit as a version), and export the question set
    // as CSV or Excel.
    Route::get('/questions/import', [ExcelImportController::class, 'showImportForm'])->name('questions.import.show');
    Route::post('/questions/import', [ExcelImportController::class, 'import'])->name('questions.import.store');
    Route::get('/questions/import/map', [ExcelImportController::class, 'showMapping'])->name('questions.import.map');
    Route::post('/questions/import/map', [ExcelImportController::class, 'storeMapping'])->name('questions.import.map.store');
    Route::get('/questions/import/check', [ExcelImportController::class, 'showCheck'])->name('questions.import.check');
    Route::post('/questions/import/resolve', [ExcelImportController::class, 'resolve'])->name('questions.import.resolve');
    Route::post('/questions/import/save', [ExcelImportController::class, 'save'])->name('questions.import.save');
    Route::get('/questions/export/{format}', [QuestionController::class, 'export'])
        ->whereIn('format', array_keys(QuestionExport::FORMATS))
        ->name('questions.export');

    // Database management, Week 1: the question bank. {id} is digits only,
    // so it can never capture /questions/import.
    Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
    Route::get('/questions/create', [QuestionController::class, 'create'])->name('questions.create');
    Route::post('/questions', [QuestionController::class, 'store'])->name('questions.store');
    Route::get('/questions/{id}/edit', [QuestionController::class, 'edit'])->whereNumber('id')->name('questions.edit');
    Route::put('/questions/{id}', [QuestionController::class, 'update'])->whereNumber('id')->name('questions.update');
    Route::patch('/questions/{id}/retire', [QuestionController::class, 'retire'])->whereNumber('id')->name('questions.retire');
    Route::patch('/questions/{id}/reactivate', [QuestionController::class, 'reactivate'])->whereNumber('id')->name('questions.reactivate');
    Route::delete('/questions/{id}', [QuestionController::class, 'destroy'])->whereNumber('id')->name('questions.destroy');

    // Database management overview: live numbers and each capability's progress.
    Route::get('/overview', [OverviewController::class, 'index'])->name('overview.index');

    // Database management, Week 3: version history. {id} is the version's row
    // id; the page shows its number (v12).
    Route::get('/versions', [VersionController::class, 'index'])->name('versions.index');
    Route::get('/versions/{id}', [VersionController::class, 'show'])->whereNumber('id')->name('versions.show');
    Route::post('/versions/{id}/restore', [VersionController::class, 'restore'])->whereNumber('id')->name('versions.restore');

    // Database management sections not built yet: each shows a "Coming soon" page
    // (text in config/database-management.php) until its week of the delivery plan.
    Route::view('/audit-trail', 'coming-soon', config('database-management.coming_soon.audit-trail'))->name('audit-trail.index');
    Route::view('/access', 'coming-soon', config('database-management.coming_soon.access'))->name('access.index');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__ . '/auth.php';
