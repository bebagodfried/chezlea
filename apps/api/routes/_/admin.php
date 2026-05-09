<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\SettingsController;
use Illuminate\Support\Facades\Route;

/**
 * Admin-only routes
 */
Route::middleware(['auth:sanctum', 'abilities:api:access', 'admin'])->group(function () {
    Route::prefix('settings')->group(function () {
        Route::get('/', [SettingsController::class, 'index']);
        Route::patch('/', [SettingsController::class, 'update']);
    });
});
