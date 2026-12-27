<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\FindingRetestController;
use App\Http\Controllers\LabModeController;
use App\Http\Controllers\QuickCheckController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\ScanReportController;
use App\Http\Controllers\ScanStateController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TargetVerificationController;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureQuickCheckIsEnabled;
use Illuminate\Support\Facades\Route;

Route::middleware([EnsureQuickCheckIsEnabled::class, 'guest'])->group(function () {
    Route::get('/cek-cepat', [QuickCheckController::class, 'create'])->name('quick-check.create');
    Route::post('/cek-cepat', [QuickCheckController::class, 'store'])->middleware('throttle:quick-check')->name('quick-check.store');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:scanner-actions')->name('password.update');

    Route::middleware(EnsurePasswordIsChanged::class)->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::resource('targets', TargetController::class);
        Route::resource('scans', ScanController::class)->only(['index', 'show']);
        Route::resource('findings', FindingController::class)->only(['index', 'show', 'update']);
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

        Route::get('/settings/lab-mode', [LabModeController::class, 'edit'])->name('lab-mode.edit');

        Route::get('/scans/{scan}/state', [ScanStateController::class, 'show'])->name('scans.state.show');
        Route::put('/scans/{scan}/state', [ScanStateController::class, 'update'])->name('scans.state.update');
        Route::get('/scans/{scan}/report', [ScanReportController::class, 'html'])->name('scans.report');
        Route::get('/scans/{scan}/report.json', [ScanReportController::class, 'json'])->name('scans.report.json');
        Route::get('/scans/{scan}/report.csv', [ScanReportController::class, 'csv'])->name('scans.report.csv');

        Route::middleware('throttle:scanner-actions')->group(function () {
            Route::put('/settings/lab-mode', [LabModeController::class, 'update'])->name('lab-mode.update');
            Route::post('/targets/{target}/verification', [TargetVerificationController::class, 'store'])->name('targets.verification.store');
            Route::post('/targets/{target}/scans', [ScanController::class, 'store'])->name('targets.scans.store');
            Route::post('/findings/{finding}/retest', [FindingRetestController::class, 'store'])->name('findings.retest.store');
        });
    });
});
