<?php

use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AttendanceQrController as AdminAttendanceQrController;
use App\Http\Controllers\Admin\AttendanceReportController as AdminAttendanceReportController;
use App\Http\Controllers\Admin\AttendanceSettingsController as AdminAttendanceSettingsController;
use App\Http\Controllers\Attendance\AttendanceBoardController;
use App\Http\Controllers\Attendance\AttendanceModesController;
use App\Http\Controllers\Attendance\AttendanceSummaryController;
use App\Http\Controllers\Attendance\CheckInController;
use App\Http\Controllers\Attendance\MyAttendanceController;
use App\Http\Controllers\Attendance\MyQrController;
use App\Http\Controllers\Attendance\ScannerController;
use App\Http\Controllers\Employee\EmployeeAttendanceController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // ─────────────────────────────────────────────────────────────
    // EMPLOYEE ATTENDANCE (Mobile Scanning & Self-Service)
    // ─────────────────────────────────────────────────────────────
    Route::middleware('permission:attendance.view_own')->group(function () {
        Route::get('/employee/attendance', [EmployeeAttendanceController::class, 'index'])->name('employee.attendance.index');
        Route::get('/employee/attendance/history', [EmployeeAttendanceController::class, 'history'])->name('employee.attendance.history');
        Route::post('/employee/attendance/record', [EmployeeAttendanceController::class, 'record'])
            ->middleware('throttle:30,1')
            ->name('employee.attendance.record');

        // Existing personal attendance history
        Route::get('/my-attendance', [MyAttendanceController::class, 'index'])->name('attendance.mine');
    });

    // Mobile Direct QR Check-In (from smartphone camera scan of QR URL)
    Route::get('/attendance/check-in', [CheckInController::class, 'handle'])->name('attendance.check-in');
    Route::get('/attendance/static-qr', [AttendanceModesController::class, 'staticQrView'])->name('attendance.static-qr');

    // Reception Display & Dynamic Rotating QR System (accessible to admins and reception scanner devices)
    Route::middleware('permission:attendance.view_all,attendance.scan')->group(function () {
        Route::get('/admin/attendance/qr-display', [AdminAttendanceQrController::class, 'show'])->name('admin.attendance.qr-display');
        Route::get('/admin/attendance/qr-current', [AdminAttendanceQrController::class, 'current'])->name('admin.attendance.qr-current');
    });

    // Personal employee QR generation
    Route::middleware(['permission:qr.own', 'throttle:30,1'])->group(function () {
        Route::get('/my-qr', [MyQrController::class, 'show'])->name('attendance.my-qr');
    });

    // Kiosk Scanner
    Route::middleware('permission:attendance.scan')->group(function () {
        Route::get('/scanner', [ScannerController::class, 'show'])->name('attendance.scanner');
        Route::post('/attendance/scan', [ScannerController::class, 'store'])
            ->middleware('throttle:120,1')
            ->name('attendance.scan');
    });

    // ─────────────────────────────────────────────────────────────
    // ADMIN ATTENDANCE MANAGEMENT & RECEPTION QR SYSTEM
    // ─────────────────────────────────────────────────────────────
    Route::middleware('permission:attendance.view_all')->group(function () {
        // Admin Overview Dashboard & Records
        Route::get('/admin/attendance', [AdminAttendanceController::class, 'index'])->name('admin.attendance.index');
        Route::get('/admin/attendance/records', [AdminAttendanceController::class, 'records'])->name('admin.attendance.records');
        Route::post('/admin/attendance/adjustments', [AdminAttendanceController::class, 'adjust'])->name('admin.attendance.adjust');

        // Reception QR Control
        Route::post('/admin/attendance/qr-new', [AdminAttendanceQrController::class, 'generateNew'])->name('admin.attendance.qr-new');
        Route::post('/admin/attendance/qr-deactivate', [AdminAttendanceQrController::class, 'deactivate'])->name('admin.attendance.qr-deactivate');

        // Company Location & Attendance Rules Configuration
        Route::get('/admin/attendance/settings', [AdminAttendanceSettingsController::class, 'index'])->name('admin.attendance.settings');
        Route::post('/admin/attendance/settings', [AdminAttendanceSettingsController::class, 'update'])->name('admin.attendance.settings.update');

        // Attendance Reports & Exporting
        Route::get('/admin/attendance/reports', [AdminAttendanceReportController::class, 'index'])->name('admin.attendance.reports');
        Route::get('/admin/attendance/export', [AdminAttendanceReportController::class, 'export'])->name('admin.attendance.export');

        // Existing Board, Summary & Modes
        Route::get('/attendance/board', [AttendanceBoardController::class, 'index'])->name('attendance.board');
        Route::get('/attendance/summary', [AttendanceSummaryController::class, 'index'])->name('attendance.summary');
        Route::get('/attendance/summary/export', [AttendanceSummaryController::class, 'export'])->name('attendance.summary.export');
        Route::get('/attendance/modes', [AttendanceModesController::class, 'index'])->name('attendance.modes');
        Route::post('/attendance/modes/settings', [AttendanceModesController::class, 'saveSettings'])->name('attendance.modes.settings');
        Route::post('/attendance/modes/static-token', [AttendanceModesController::class, 'generateStaticToken'])->name('attendance.modes.static-token');
        Route::post('/attendance/modes/toggle', [AttendanceModesController::class, 'toggleMode'])->name('attendance.modes.toggle');
        Route::post('/attendance/modes/branches', [AttendanceModesController::class, 'storeBranch'])->name('attendance.modes.branches.store');
        Route::delete('/attendance/modes/branches/{branch}', [AttendanceModesController::class, 'destroyBranch'])->name('attendance.modes.branches.destroy');
        Route::post('/attendance/modes/devices', [AttendanceModesController::class, 'storeDevice'])->name('attendance.modes.devices.store');
        Route::delete('/attendance/modes/devices/{device}', [AttendanceModesController::class, 'destroyDevice'])->name('attendance.modes.devices.destroy');
        Route::post('/attendance/modes/devices/{device}/sync', [AttendanceModesController::class, 'syncDevice'])->name('attendance.modes.devices.sync');
    });
});
