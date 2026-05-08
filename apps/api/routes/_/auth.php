<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/**
 * Protected routes
 */
Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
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
        Route::put('user/password', [UserController::class, 'changePassword']);
        Route::delete('user', [UserController::class, 'destroy']);

        // Logout current session
        Route::delete('logout', [AuthController::class, 'logout']);
    });
});
