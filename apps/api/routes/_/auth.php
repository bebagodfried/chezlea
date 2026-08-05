<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/**
 * Protected routes
 */
Route::middleware(['auth:sanctum', 'email.verified'])->prefix('auth')->group(function () {
    Route::middleware('abilities:api:refresh')->group(function () {
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    Route::middleware('abilities:api:access')->group(function () {
        // Session management
        Route::get('sessions', [SessionController::class, 'index']);
        Route::delete('sessions', [SessionController::class, 'destroyAll']);
        Route::delete('sessions/{session}', [SessionController::class, 'destroy']);

        // Current user
        Route::get('user', [UserController::class, 'me']);
        Route::put('user', [UserController::class, 'update']);

        Route::middleware('throttle:10,1')->group(function () {
            Route::put('user/password', [UserController::class, 'changePassword']);
            Route::put('user/2fa', [UserController::class, 'update2FA']);
            Route::delete('user', [UserController::class, 'destroy']);
        });

        // Email verification - must stay reachable before the email is verified
        Route::withoutMiddleware('email.verified')->middleware('throttle:10,1')->group(function () {
            Route::post('user/email/verify', [UserController::class, 'requestEmailVerification']);
            Route::post('user/email/confirm', [UserController::class, 'confirmEmailVerification']);
        });

        // Logout current session - must stay reachable regardless of verification status
        Route::withoutMiddleware('email.verified')->delete('logout', [AuthController::class, 'logout']);
    });
});
