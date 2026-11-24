<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReferenceController;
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

Route::middleware('auth:sanctum')->group(function () {
    Route::get('regions', [ReferenceController::class, 'regions']);
    Route::get('categories', [ReferenceController::class, 'categories']);

    Route::get('dashboard', [DashboardController::class, 'index']);

    Route::get('profile', [ProfileController::class, 'show']);
    Route::put('profile', [ProfileController::class, 'update']);

    Route::get('businesses', [BusinessController::class, 'index']);
    Route::post('businesses', [BusinessController::class, 'store']);
    Route::get('businesses/{business}', [BusinessController::class, 'show']);
    Route::post('businesses/{business}', [BusinessController::class, 'update']);
    Route::delete('businesses/{business}', [BusinessController::class, 'destroy']);
    Route::get('businesses/{business}/document', [BusinessController::class, 'document']);
    Route::post('businesses/{business}/products', [ProductController::class, 'store']);

    Route::post('products/{product}', [ProductController::class, 'update']);
    Route::delete('products/{product}', [ProductController::class, 'destroy']);

    Route::get('catalog', [CatalogController::class, 'index']);
    Route::get('catalog/{business}', [CatalogController::class, 'show']);
});
