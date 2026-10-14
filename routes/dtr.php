<?php

use App\Http\Controllers\Api\Dtr\AdminDtrController;
use App\Http\Controllers\Api\Dtr\ChangeOffController;
use App\Http\Controllers\Api\Dtr\DtrAuditLogController;
use App\Http\Controllers\Api\Dtr\FaceRegistrationController;
use App\Http\Controllers\Api\Dtr\KioskController;
use App\Http\Controllers\Api\Dtr\MeController;
use App\Http\Controllers\Api\Dtr\ScheduleController;
use App\Http\Controllers\Api\Dtr\SchedulerController;
use App\Http\Controllers\Api\Dtr\SelfFaceRegistrationController;
use App\Http\Controllers\Api\Dtr\ShiftController;
use App\Http\Controllers\Api\Dtr\SignatureController;
use Illuminate\Support\Facades\Route;

Route::prefix('dtr')->name('dtr.')->group(function () {

    Route::middleware('dtr.network:kiosk')->prefix('kiosk')->group(function () {
        Route::post('recognize', [KioskController::class, 'recognize'])->middleware('throttle:20,1');
        Route::post('punch',     [KioskController::class, 'punch'])->middleware('throttle:30,1');
    });

    Route::middleware(['dtr.network:intranet', 'throttle:30,1'])->prefix('form')->group(function () {
        Route::get('employees/{employeeNumber}/dtr',       [AdminDtrController::class, 'employeeDtr']);
        Route::get('employees/{employeeNumber}/signature', [SignatureController::class, 'employee']);
        Route::get('signatures/verifier',                  [SignatureController::class, 'verifier']);
    });

    Route::middleware('dtr.network:intranet')->prefix('registration')->group(function () {
        Route::get('lookup', [SelfFaceRegistrationController::class, 'lookup']);
        Route::post('/',     [SelfFaceRegistrationController::class, 'store']);
    });

    Route::middleware(['auth:sanctum', 'dtr.network:intranet'])->group(function () {

        Route::prefix('me')->group(function () {
            Route::get('status',  [MeController::class, 'status']);
            Route::post('verify', [MeController::class, 'verify'])->middleware('throttle:20,1');
            Route::post('punch',  [MeController::class, 'punch'])->middleware('throttle:30,1');
            Route::get('dtr',     [MeController::class, 'dtr']);
        });

        Route::middleware('permission:dtr.view|dtr.manage')->group(function () {
            Route::get('records', [AdminDtrController::class, 'records']);
            Route::get('employees/{employeeNumber}/dtr', [AdminDtrController::class, 'employeeDtr']);
            Route::get('attendances/{attendance}/image/{type}', [AdminDtrController::class, 'image'])
                ->whereIn('type', ['in', 'out']);
        });

        Route::get('audit-logs', [DtrAuditLogController::class, 'index'])
            ->middleware(['permission:dtr.audit.view', 'throttle:60,1']);

        Route::middleware('permission:dtr.manage')->group(function () {
            Route::get('employees-by-number', [AdminDtrController::class, 'employeeLookup'])->middleware('throttle:60,1');
            Route::post('attendances',     [AdminDtrController::class, 'store'])->middleware('throttle:30,1');
            Route::put('attendances/{attendance}', [AdminDtrController::class, 'update'])->middleware('throttle:30,1');
            Route::get('employees-lookup', [FaceRegistrationController::class, 'lookup']);
            Route::get('faces',            [FaceRegistrationController::class, 'index']);
            Route::post('faces',           [FaceRegistrationController::class, 'store'])->middleware('throttle:10,1');
            Route::delete('faces/{face}',  [FaceRegistrationController::class, 'destroy']);
        });

        Route::get('shifts', [ShiftController::class, 'index'])
            ->middleware('permission:dtr.view|dtr.manage|dtr.schedule.manage');

        Route::middleware('permission:dtr.manage|dtr.schedule.manage')->group(function () {
            Route::post('shifts',           [ShiftController::class, 'store'])->middleware('throttle:30,1');
            Route::put('shifts/{shift}',    [ShiftController::class, 'update'])->middleware('throttle:30,1');
            Route::delete('shifts/{shift}', [ShiftController::class, 'destroy'])->middleware('throttle:30,1');
        });

        Route::prefix('schedules')->group(function () {
            Route::middleware('permission:dtr.schedule.view|dtr.schedule.view.own|dtr.schedule.manage|dtr.schedule.approve')->group(function () {
                Route::get('departments', [ScheduleController::class, 'departments'])->middleware('throttle:60,1');
                Route::get('/',           [ScheduleController::class, 'show'])->middleware('throttle:60,1');
            });

            Route::middleware('permission:dtr.schedule.manage|dtr.schedule.view.own')->group(function () {
                Route::put('/',                  [ScheduleController::class, 'save'])->middleware('throttle:30,1');
                Route::post('{schedule}/submit', [ScheduleController::class, 'submit'])->middleware('throttle:30,1');
            });

            Route::middleware('permission:dtr.schedule.approve')->group(function () {
                Route::post('{schedule}/approve', [ScheduleController::class, 'approve'])->middleware('throttle:30,1');
                Route::post('{schedule}/return',  [ScheduleController::class, 'sendBack'])->middleware('throttle:30,1');
            });

            Route::post('{schedule}/change-offs', [ChangeOffController::class, 'store'])
                ->middleware(['permission:dtr.schedule.manage|dtr.schedule.view.own', 'throttle:30,1']);
        });

        Route::prefix('change-offs')->group(function () {
            Route::get('/', [ChangeOffController::class, 'index'])
                ->middleware(['permission:dtr.schedule.view|dtr.schedule.view.own|dtr.schedule.manage|dtr.schedule.approve', 'throttle:60,1']);

            Route::middleware(['permission:dtr.schedule.manage|dtr.schedule.view.own', 'throttle:30,1'])->group(function () {
                Route::post('{changeOff}/approve', [ChangeOffController::class, 'approve']);
                Route::post('{changeOff}/reject',  [ChangeOffController::class, 'reject']);
            });
        });

        Route::prefix('schedulers')->group(function () {
            Route::get('/', [SchedulerController::class, 'index'])
                ->middleware(['permission:dtr.schedule.view|dtr.schedule.view.own|dtr.schedule.manage|dtr.schedule.approve', 'throttle:60,1']);

            Route::middleware(['permission:dtr.schedule.manage', 'throttle:30,1'])->group(function () {
                Route::post('/',              [SchedulerController::class, 'store']);
                Route::delete('{scheduler}', [SchedulerController::class, 'destroy']);
            });
        });
    });
});