<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/**
 * Protected routes
 */
Route::middleware('auth:sanctum')->group(function () {
    // auth refresh token
    Route::middleware('abilities:api:refresh')->prefix('auth')->group(function () {
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    // auth sessions
    Route::middleware('abilities:api:access')->prefix('')->group(function () {
        Route::get('sessions', [SessionController::class, 'index']);
    });

    // auth logout
    Route::middleware('abilities:api:access')->prefix('auth')->group(function () {
        Route::delete('logout', [AuthController::class, 'logout']);
    });

    // Auth resource access
    Route::middleware('abilities:api:access')->prefix('')->group(function () {
        Route::get('user', [UserController::class, 'me']);
    });
});
