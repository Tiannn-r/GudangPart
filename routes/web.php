<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\GudangController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// Halaman utama Direktur (/, Read-Only)
Route::get('/', [GudangController::class, 'index'])->name('gudang.index');
Route::post('/filter', [GudangController::class, 'applyFilter'])->name('gudang.filter');
Route::get('/parts/{part}/units', [GudangController::class, 'partUnitsJson'])->name('gudang.parts.units');
Route::get('/part-units/{partUnit}', [GudangController::class, 'unitDetailJson'])->name('gudang.units.detail');
Route::post('/refresh-fa', [GudangController::class, 'refreshFaData'])->name('gudang.refresh-fa');
Route::get('/export-csv', [GudangController::class, 'exportCsv'])->name('gudang.export-csv');

// Area Admin (/admin)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', [GudangController::class, 'adminIndex'])->name('index');
        Route::post('/refresh-fa', [GudangController::class, 'refreshFaData'])->name('refresh-fa');
        Route::post('/part-units', [GudangController::class, 'storeUnit'])->name('units.store');
        Route::post('/part-units/bulk-maker', [GudangController::class, 'bulkAssignMaker'])->name('bulk-maker');
        Route::get('/maker-export', [GudangController::class, 'exportMissingMakersXlsx'])->name('maker.export');
        Route::get('/maker-template', [GudangController::class, 'downloadMakerTemplate'])->name('maker.template');
        Route::post('/maker-import', [GudangController::class, 'uploadMakerFile'])->name('maker.import');
        Route::get('/import/template', [GudangController::class, 'downloadImportTemplate'])->name('import.template');
        Route::post('/import', [GudangController::class, 'importParts'])->name('import.store');

        // Anomali & Riwayat Sinkronisasi FA
        Route::get('/anomali', [GudangController::class, 'anomaliesIndex'])->name('anomalies.index');
        Route::post('/anomali/{anomaly}/resolve', [GudangController::class, 'resolveAnomaly'])->name('anomalies.resolve');

        // Menu User
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

        // Menu Pengaturan (Maker, Katalog Part & Resep, Produk & Token API)
        Route::prefix('pengaturan')->name('settings.')->group(function () {
            Route::get('/', [SettingsController::class, 'index'])->name('index');

            Route::post('/makers', [SettingsController::class, 'storeMaker'])->name('makers.store');
            Route::put('/makers/{maker}', [SettingsController::class, 'updateMaker'])->name('makers.update');
            Route::delete('/makers/{maker}', [SettingsController::class, 'destroyMaker'])->name('makers.destroy');

            Route::post('/parts', [SettingsController::class, 'storePart'])->name('parts.store');
            Route::put('/parts/{part}', [SettingsController::class, 'updatePart'])->name('parts.update');

            Route::post('/products', [SettingsController::class, 'storeProduct'])->name('products.store');
            Route::put('/products/{product}', [SettingsController::class, 'updateProduct'])->name('products.update');
            Route::delete('/products/{product}', [SettingsController::class, 'destroyProduct'])->name('products.destroy');
            Route::post('/products/{product}/tokens', [SettingsController::class, 'createToken'])->name('products.tokens.store');
            Route::delete('/products/{product}/tokens/{tokenId}', [SettingsController::class, 'revokeToken'])->name('products.tokens.destroy');
        });
    });
});
