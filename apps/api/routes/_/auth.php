<?php

use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Protected routes
 */
Route::middleware('auth:sanctum')->group(function () {
    // auth refresh token
    Route::middleware('abilities:api:refresh')->prefix('auth')->group(function () {
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    // Auth resource access sample
    Route::middleware('abilities:api:access')->prefix('')->group(function () {
        Route::get('user', function (Request $request) {
            return $request->user();
        });
    });
});
