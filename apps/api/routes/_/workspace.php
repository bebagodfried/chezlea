<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\ArticleController;
use App\Http\Controllers\Api\V1\AuditController;
use App\Http\Controllers\Api\V1\CaisseController;
use App\Http\Controllers\Api\V1\CorrectionController;
use App\Http\Controllers\Api\V1\FamilyController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PreparationController;
use App\Http\Controllers\Api\V1\SalesExportController;
use App\Http\Controllers\Api\V1\SalesReportController;
use App\Http\Controllers\Api\V1\TableController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'abilities:api:access', App\Http\Middleware\EnsureCashSessionOpen::class])->group(function (): void {
    Route::get('audit', AuditController::class);
    Route::get('reports/sales/export', SalesExportController::class);
    Route::get('reports/sales', SalesReportController::class)->name('reports.sales');

    Route::get('tables', [TableController::class, 'index']);
    Route::get('families', [FamilyController::class, 'index']);
    Route::put('articles/{article}', [ArticleController::class, 'update']);
    Route::post('articles', [ArticleController::class, 'store']);
    Route::post('families', [FamilyController::class, 'store']);
    Route::put('families/{family}', [FamilyController::class, 'update']);
    Route::put('tables/{table}', [TableController::class, 'update']);
    Route::post('tables', [TableController::class, 'store']);
    Route::get('articles/{article}/photo', [ArticleController::class, 'photo']);
    Route::get('articles', [ArticleController::class, 'index']);
    Route::get('orders', [OrderController::class, 'index']);
    Route::post('orders', [OrderController::class, 'store']);
    Route::get('kitchen', [PreparationController::class, 'index']);
    Route::post('orders/{order}/complements', [PreparationController::class, 'complement']);
    Route::patch('preparations/{preparation}', [PreparationController::class, 'update']);
    Route::post('preparations/{preparation}/issue', [PreparationController::class, 'issue']);
    Route::post('preparations/{preparation}/prints', [PreparationController::class, 'reprint']);
    Route::get('preparations/{preparation}/prints/{key}', [PreparationController::class, 'document'])->whereUuid('key');
    Route::get('orders/{order}', [OrderController::class, 'show']);

    Route::get('corrections', [CorrectionController::class, 'index']);
    Route::post('orders/{order}/cancellations', [CorrectionController::class, 'cancel']);
    Route::post('paiements/{paiement}/remboursements', [CorrectionController::class, 'refund']);
    Route::post('decaissements', [CorrectionController::class, 'outflow']);
    Route::post('caisse/policy', [CorrectionController::class, 'policy']);

    Route::get('inventory', [InventoryController::class, 'index']);
    Route::post('inventory/{article}/movements', [InventoryController::class, 'store']);

    Route::get('caisse', [CaisseController::class, 'index'])->middleware('can:cash.manage');
    Route::post('caisse/ouvrir', [CaisseController::class, 'open'])->middleware('can:cash.manage');
    Route::post('caisse/{session}/cloturer', [CaisseController::class, 'close'])->middleware('can:cash.manage');
    Route::post('encaissements', [CaisseController::class, 'store'])->middleware('can:cash.manage');
    Route::get('encaissements/{encaissement}/recu', [CaisseController::class, 'receipt'])->middleware('can:cash.manage');
});
