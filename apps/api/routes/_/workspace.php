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
use Spatie\Permission\Middleware\RoleMiddleware;

Route::middleware(['auth:sanctum', 'abilities:api:access', App\Http\Middleware\EnsureSupervisorReadOnly::class, App\Http\Middleware\EnsureCashSessionOpen::class])->group(function (): void {
    Route::get('replica/overview', App\Http\Controllers\Api\V1\ReplicaOverviewController::class);
    Route::get('audit', AuditController::class);
    Route::prefix('printing')->middleware('throttle:120,1')->group(function (): void {
        Route::get('/', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'index']);
        Route::put('configuration', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'configure']);
        Route::post('documents', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'store']);
        Route::post('documents/resolve', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'resolve']);
        Route::post('documents/preview', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'preview']);
        Route::post('test/{destination}', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'testPrinter'])->whereIn('destination', ['caisse', 'cuisine']);
        Route::post('jobs/{job}/retry', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'retry']);
        Route::post('jobs/{job}/duplicates', [App\Http\Controllers\Api\V1\NetworkPrintController::class, 'duplicate']);
    });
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
    Route::post('orders', [OrderController::class, 'store'])->middleware(RoleMiddleware::using('serveur'));
    Route::post('orders/{order}/serve', [OrderController::class, 'serve'])->middleware(RoleMiddleware::using('serveur'));
    Route::get('kitchen', [PreparationController::class, 'index']);
    Route::post('orders/{order}/complements', [PreparationController::class, 'complement'])->middleware(RoleMiddleware::using('serveur'));
    Route::patch('preparations/{preparation}', [PreparationController::class, 'update']);
    Route::post('preparations/{preparation}/issue', [PreparationController::class, 'issue'])->middleware(App\Http\Middleware\EnsurePreparationPrinter::class);
    Route::post('preparations/{preparation}/prints', [PreparationController::class, 'reprint'])->middleware(App\Http\Middleware\EnsurePreparationPrinter::class);
    Route::get('preparations/{preparation}/prints/{key}', [PreparationController::class, 'document'])->whereUuid('key')->middleware(App\Http\Middleware\EnsurePreparationPrinter::class);
    Route::get('orders/{order}', [OrderController::class, 'show']);

    Route::get('corrections', [CorrectionController::class, 'index']);
    Route::post('orders/{order}/cancellations', [CorrectionController::class, 'cancel']);
    Route::post('paiements/{paiement}/remboursements', [CorrectionController::class, 'refund'])->middleware(App\Http\Middleware\EnsureCashOperator::class);
    Route::post('decaissements', [CorrectionController::class, 'outflow'])->middleware(App\Http\Middleware\EnsureCashOperator::class);
    Route::post('caisse/policy', [CorrectionController::class, 'policy'])->middleware('can:cash.configure');

    Route::get('inventory', [InventoryController::class, 'index']);
    Route::post('inventory/{article}/movements', [InventoryController::class, 'store']);

    Route::get('caisse', [CaisseController::class, 'index'])->middleware('can:cash.view');
    Route::post('caisse/ouvrir', [CaisseController::class, 'open'])->middleware([App\Http\Middleware\EnsureCashOperator::class, 'can:cash.manage']);
    Route::post('caisse/{session}/cloturer', [CaisseController::class, 'close'])->middleware([App\Http\Middleware\EnsureCashOperator::class, 'can:cash.manage']);
    Route::get('caisse/{session}/rapport', [CaisseController::class, 'report'])->middleware('can:cash.view');
    Route::post('encaissements', [CaisseController::class, 'store'])->middleware([App\Http\Middleware\EnsureCashOperator::class, 'can:cash.manage']);
    Route::get('encaissements/{encaissement}/recu', [CaisseController::class, 'receipt'])->middleware([App\Http\Middleware\EnsureCashOperator::class, 'can:cash.manage']);
});
