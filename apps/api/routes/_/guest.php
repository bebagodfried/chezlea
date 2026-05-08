<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

/**
 * Guest routes
 */
Route::middleware(['guest', 'throttle:10,1'])->prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('token', [AuthController::class, 'login']);
    Route::post('request-otp', [AuthController::class, 'requestOtp']);
    Route::post('verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('forget-password', [AuthController::class, 'forgetPassword']);
    Route::post('verify-otp-for-password-reset', [AuthController::class, 'verifyOtpForPasswordReset']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);
    Route::get('available', [AuthController::class, 'checkAvailability']);
});
