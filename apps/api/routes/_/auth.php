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
        Route::get('sessions', [SessionController::class, 'index']);
    });

    Route::middleware('abilities:api:access')->group(function () {
        Route::delete('logout', [AuthController::class, 'logout']);
    });

    Route::middleware('abilities:api:access')->group(function () {
        Route::get('user', [UserController::class, 'me']);
    });
});
