<?php

use App\Http\Controllers\Api\FullController;
use Illuminate\Support\Facades\Route;

// Stateless JSON endpoints over the full AdventureWorks database (Phase 7 load tests).
Route::prefix('full')->group(function () {
    Route::get('health', [FullController::class, 'health']);
    Route::get('orders', [FullController::class, 'orders']);
    Route::get('orders/{id}', [FullController::class, 'order'])->whereNumber('id');
    Route::get('people', [FullController::class, 'people']);
    Route::get('report/sales-by-month', [FullController::class, 'salesByMonth']);
    Route::get('report/top-products', [FullController::class, 'topProducts']);
    Route::get('slow', [FullController::class, 'slow']);
    Route::post('writes', [FullController::class, 'write']);
});
