<?php

use App\Http\Controllers\Admin\BulkMakerController;
use App\Http\Controllers\Admin\IncomingBatchController;
use App\Http\Controllers\Admin\MakerController;
use App\Http\Controllers\Admin\PartController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\DirectorDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DirectorDashboardController::class, 'index'])->name('dashboard');
Route::get('/export', [DirectorDashboardController::class, 'exportCsv'])->name('dashboard.export');
Route::get('/sets/{assembledSet}', [DirectorDashboardController::class, 'showSet'])->name('sets.show');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::prefix('incoming-batches')->name('incoming-batches.')->group(function () {
        Route::get('/', [IncomingBatchController::class, 'index'])->name('index');
        Route::post('/', [IncomingBatchController::class, 'store'])->name('store');
    });

    Route::patch('/part-units/{partUnit}', [IncomingBatchController::class, 'updateUnit'])->name('part-units.update');

    Route::prefix('bulk-maker')->name('bulk-maker.')->group(function () {
        Route::get('/', [BulkMakerController::class, 'index'])->name('index');
        Route::get('/download', [BulkMakerController::class, 'download'])->name('download');
        Route::post('/upload', [BulkMakerController::class, 'upload'])->name('upload');
    });

    Route::prefix('makers')->name('makers.')->group(function () {
        Route::get('/', [MakerController::class, 'index'])->name('index');
        Route::post('/', [MakerController::class, 'store'])->name('store');
        Route::put('/{maker}', [MakerController::class, 'update'])->name('update');
    });

    Route::prefix('shifts')->name('shifts.')->group(function () {
        Route::get('/', [ShiftController::class, 'index'])->name('index');
        Route::post('/', [ShiftController::class, 'store'])->name('store');
        Route::put('/{shift}', [ShiftController::class, 'update'])->name('update');
    });

    Route::prefix('parts')->name('parts.')->group(function () {
        Route::get('/', [PartController::class, 'index'])->name('index');
        Route::post('/', [PartController::class, 'store'])->name('store');
        Route::put('/{part}', [PartController::class, 'update'])->name('update');
    });

    Route::prefix('products')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('index');
        Route::post('/', [ProductController::class, 'store'])->name('store');
        Route::put('/{product}', [ProductController::class, 'update'])->name('update');
        Route::post('/{product}/tokens', [ProductController::class, 'createToken'])->name('tokens.store');
        Route::delete('/{product}/tokens/{tokenId}', [ProductController::class, 'revokeToken'])->name('tokens.destroy');
    });
});
