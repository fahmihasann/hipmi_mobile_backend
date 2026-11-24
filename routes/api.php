<?php

use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/ping', function () {
    return ApiResponse::success(['time' => now()->toIso8601String()], 'pong');
});
