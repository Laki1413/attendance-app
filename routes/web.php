<?php

use App\Http\Controllers\AdminAttendanceController;
use App\Http\Controllers\AdminAttendanceRequestController;
use App\Http\Controllers\AdminStaffController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRecordController;
use App\Http\Controllers\AttendanceReportController;
use App\Http\Controllers\AttendanceRequestController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

// 管理者ログイン画面
Route::get('/admin/login', function () {
    return view('admin.admin-login');
})->middleware('guest');

// 管理者ログイン認証
Route::post('/admin/login', [
    AuthenticatedSessionController::class,
    'store',
])->middleware(['guest', 'throttle:login']);

// 管理者ログアウト
Route::post('/admin/logout', [
    AuthenticatedSessionController::class,
    'destroy',
])->middleware(['auth', 'admin']);

// 管理者用ルート
Route::middleware(['auth', 'admin'])->prefix('admin')->group(function () {
    Route::get('/attendance/list', [AdminAttendanceController::class, 'index']);
    Route::get('/attendance/{id}', [AdminAttendanceController::class, 'show']);
    Route::post('/attendance/{id}', [AdminAttendanceController::class, 'update']);
    Route::get('/staff/list', [AdminStaffController::class, 'index']);
    Route::get('/attendance/staff/{id}', [AdminStaffController::class, 'show']);
});

// 管理者用CSV出力
Route::middleware(['auth', 'admin'])->post(
    '/export',
    [AdminStaffController::class, 'export']
)->name('admin.staff.export');

Route::middleware(['auth', 'general', 'verified'])->group(function () {
    // 既存の一般ユーザー用ルート
    Route::get('/attendance', [AttendanceController::class, 'index']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::get('/attendance/list', [AttendanceRecordController::class, 'attendanceList']);
    Route::get('/attendance/detail/{id}', [AttendanceRecordController::class, 'show']);
    Route::post('/attendance/detail/{id}', [AttendanceRecordController::class, 'requestCorrection']);
    Route::get('/application/{id}', [AttendanceRequestController::class, 'show']);
    Route::get('/attendance/report', [AttendanceReportController::class, 'index']);
});

Route::middleware('auth')->get('/stamp_correction_request/list', function () {
    if (auth()->user()->admin_status) {
        return app(AdminAttendanceRequestController::class)->index();
    }

    if (! auth()->user()->hasVerifiedEmail()) {
        return redirect()->route('verification.notice');
    }

    return app(AttendanceRequestController::class)->index();
});

Route::middleware(['auth', 'admin'])->get(
    '/stamp_correction_request/approve/{id}',
    [AdminAttendanceRequestController::class, 'show']
);

Route::middleware(['auth', 'admin'])->post(
    '/stamp_correction_request/approve/{id}',
    [AdminAttendanceRequestController::class, 'approve']
);

Route::get('/', function () {
    return view('welcome');
});
