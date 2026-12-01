<?php

use App\Http\Controllers\GudangController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GudangController::class, 'index'])->name('gudang.index');
Route::post('/part-units', [GudangController::class, 'storeUnit'])->name('gudang.units.store');
Route::post('/part-units/bulk-maker', [GudangController::class, 'bulkAssignMaker'])->name('gudang.bulk-maker');
Route::get('/maker-csv/template', [GudangController::class, 'downloadMakerCsv'])->name('gudang.maker-csv.download');
Route::post('/maker-csv/import', [GudangController::class, 'uploadMakerCsv'])->name('gudang.maker-csv.upload');
Route::get('/export-csv', [GudangController::class, 'exportCsv'])->name('gudang.export-csv');
Route::get('/sets/{setCode}', [GudangController::class, 'showSet'])
    ->where('setCode', '.*')
    ->name('gudang.sets.show');

Route::prefix('pengaturan')->name('settings.')->group(function () {
    Route::get('/', [SettingsController::class, 'index'])->name('index');

    Route::post('/makers', [SettingsController::class, 'storeMaker'])->name('makers.store');
    Route::put('/makers/{maker}', [SettingsController::class, 'updateMaker'])->name('makers.update');
    Route::delete('/makers/{maker}', [SettingsController::class, 'destroyMaker'])->name('makers.destroy');

    Route::post('/parts', [SettingsController::class, 'storePart'])->name('parts.store');
    Route::put('/parts/{part}', [SettingsController::class, 'updatePart'])->name('parts.update');

    Route::post('/products', [SettingsController::class, 'storeProduct'])->name('products.store');
    Route::post('/products/{product}/tokens', [SettingsController::class, 'createToken'])->name('products.tokens.store');
    Route::delete('/products/{product}/tokens/{tokenId}', [SettingsController::class, 'revokeToken'])->name('products.tokens.destroy');
});
