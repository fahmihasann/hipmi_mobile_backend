<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordResetController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return ApiResponse::success(['time' => now()->toIso8601String()], 'pong');
});

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:otp-send');
    Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
    Route::post('otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:otp-send');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::post('forgot-password', [PasswordResetController::class, 'forgotPassword'])->middleware('throttle:otp-send');
    Route::post('forgot-password/verify', [PasswordResetController::class, 'verifyOtp'])->middleware('throttle:otp-verify');
    Route::post('reset-password', [PasswordResetController::class, 'resetPassword'])->middleware('throttle:otp-verify');

    Route::middleware('auth:sanctum')->post('logout', [AuthController::class, 'logout']);
});
