<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceRequestController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'index']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::get('/attendance/list', [AttendanceController::class, 'attendanceList']);
    Route::get('/attendance/detail/{id}', [AttendanceController::class, 'show']);
    Route::post('/attendance/detail/{id}', [AttendanceController::class, 'requestCorrection']);

    Route::get('/stamp_correction_request/list', [AttendanceRequestController::class, 'index']);
    Route::get('/application/{id}', [AttendanceRequestController::class, 'show']);
});

Route::get('/', function () {
    return view('welcome');
});
