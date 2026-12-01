<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\GudangController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// Halaman utama Direktur / Pemantauan (tanpa menu Pengaturan & User)
Route::get('/', [GudangController::class, 'index'])->name('gudang.index');
Route::get('/export-csv', [GudangController::class, 'exportCsv'])->name('gudang.export-csv');
Route::get('/sets/{setCode}', [GudangController::class, 'showSet'])
    ->where('setCode', '.*')
    ->name('gudang.sets.show');

// Login Admin (/admin/login)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');
    });

    // Area Admin (/admin/*) dilindungi session auth
    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', [GudangController::class, 'adminIndex'])->name('index');
        Route::post('/part-units', [GudangController::class, 'storeUnit'])->name('units.store');
        Route::post('/part-units/bulk-maker', [GudangController::class, 'bulkAssignMaker'])->name('bulk-maker');
        Route::get('/maker-csv/template', [GudangController::class, 'downloadMakerCsv'])->name('maker-csv.download');
        Route::post('/maker-csv/import', [GudangController::class, 'uploadMakerCsv'])->name('maker-csv.upload');
        Route::get('/import/template', [GudangController::class, 'downloadImportTemplate'])->name('import.template');
        Route::post('/import', [GudangController::class, 'importParts'])->name('import.store');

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
            Route::post('/products/{product}/tokens', [SettingsController::class, 'createToken'])->name('products.tokens.store');
            Route::delete('/products/{product}/tokens/{tokenId}', [SettingsController::class, 'revokeToken'])->name('products.tokens.destroy');
        });
    });
});
