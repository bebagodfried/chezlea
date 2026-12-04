<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\FamilyController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\TableController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'abilities:api:access'])->group(function (): void {
    Route::get('tables', [TableController::class, 'index']);
    Route::get('families', [FamilyController::class, 'index']);
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('orders/{order}', [OrderController::class, 'show']);
});
