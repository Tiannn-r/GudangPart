<?php

use App\Http\Controllers\Api\V1\StockApiController;
use App\Http\Controllers\Api\V1\SyncController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')
    ->middleware(['auth:sanctum', 'product.token'])
    ->group(function () {
        Route::post('/sync/events', [SyncController::class, 'syncEvents']);
        Route::get('/stock/available', [StockApiController::class, 'available']);
        Route::post('/stock/allocate', [StockApiController::class, 'allocate']);
    });
