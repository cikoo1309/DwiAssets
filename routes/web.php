<?php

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
});
