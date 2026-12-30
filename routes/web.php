<?php

use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AssetCatalogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', function () {
        return match (auth()->user()->role) {
            'admin' => redirect()->route('dashboard.admin'),
            'petugas' => redirect()->route('dashboard.petugas'),
            default => redirect()->route('dashboard.peminjam'),
        };
    })->name('dashboard');

    Route::get('/admin/dashboard', [DashboardController::class, 'show'])
        ->middleware('role:admin')
        ->name('dashboard.admin');
    Route::get('/petugas/dashboard', [DashboardController::class, 'show'])
        ->middleware('role:petugas')
        ->name('dashboard.petugas');
    Route::get('/peminjam/dashboard', [DashboardController::class, 'show'])
        ->middleware('role:peminjam')
        ->name('dashboard.peminjam');

    Route::get('/alat', [AssetCatalogController::class, 'index'])->name('assets.index');

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::patch('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('/categories', [InventoryController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{category}', [InventoryController::class, 'updateCategory'])->name('categories.update');
        Route::post('/assets', [InventoryController::class, 'storeAsset'])->name('assets.store');
        Route::patch('/assets/{asset}', [InventoryController::class, 'updateAsset'])->name('assets.update');
        Route::post('/units', [InventoryController::class, 'storeUnit'])->name('units.store');
        Route::patch('/units/{unit}', [InventoryController::class, 'updateUnit'])->name('units.update');
    });
});
