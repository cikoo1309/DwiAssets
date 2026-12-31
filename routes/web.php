<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\InventoryController;
use App\Http\Controllers\Admin\QrLabelController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AssetCatalogController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BorrowerLoanController;
use App\Http\Controllers\BorrowerReturnController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoanUnitLossController;
use App\Http\Controllers\StaffLoanController;
use App\Http\Controllers\StaffReportController;
use App\Http\Controllers\StaffReturnController;
use App\Http\Controllers\StaffTransactionConfirmationController;
use App\Http\Middleware\PreventSensitivePageCaching;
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

Route::middleware(['auth', PreventSensitivePageCaching::class])->group(function () {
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

    Route::get('/unit-hilang', [LoanUnitLossController::class, 'index'])
        ->middleware('role:admin,petugas')
        ->name('loan-units.lost.index');
    Route::post('/unit-hilang/{loanUnit}', [LoanUnitLossController::class, 'store'])
        ->middleware('role:admin,petugas')
        ->name('loan-units.lost.store');

    Route::prefix('peminjam')->name('borrower.')->middleware('role:peminjam')->group(function () {
        Route::get('/peminjaman', [BorrowerLoanController::class, 'index'])->name('loans.index');
        Route::get('/peminjaman/create', [BorrowerLoanController::class, 'create'])->name('loans.create');
        Route::post('/peminjaman', [BorrowerLoanController::class, 'store'])->name('loans.store');
        Route::post('/peminjaman/{loan}/batal', [BorrowerLoanController::class, 'cancel'])->name('loans.cancel');
        Route::get('/peminjaman/{loan}', [BorrowerLoanController::class, 'show'])->name('loans.show');
        Route::post('/peminjaman/{loan}/pengembalian', [BorrowerReturnController::class, 'store'])->name('returns.store');
    });

    Route::prefix('petugas')->name('staff.')->middleware('role:petugas')->group(function () {
        Route::get('/konfirmasi', [StaffTransactionConfirmationController::class, 'create'])->name('confirmations.create');
        Route::post('/konfirmasi', [StaffTransactionConfirmationController::class, 'store'])->name('confirmations.store');

        Route::get('/peminjaman', [StaffLoanController::class, 'index'])->name('loans.index');
        Route::get('/peminjaman/{loan}', [StaffLoanController::class, 'show'])->name('loans.show');
        Route::post('/peminjaman/{loan}/serah-terima', [StaffLoanController::class, 'approve'])->name('loans.approve');
        Route::post('/peminjaman/{loan}/tolak', [StaffLoanController::class, 'reject'])->name('loans.reject');

        Route::get('/pengembalian', [StaffReturnController::class, 'index'])->name('returns.index');
        Route::get('/pengembalian/{returnBatch}', [StaffReturnController::class, 'show'])->name('returns.show');
        Route::post('/pengembalian/{returnBatch}/verifikasi', [StaffReturnController::class, 'verify'])->name('returns.verify');
        Route::post('/pengembalian/{returnBatch}/tolak', [StaffReturnController::class, 'reject'])->name('returns.reject');
        Route::get('/laporan', [StaffReportController::class, 'index'])->name('reports.index');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::patch('/users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/qr-labels', [QrLabelController::class, 'index'])->name('qr-labels.index');
        Route::get('/qr-labels/cetak', [QrLabelController::class, 'printLabels'])->name('qr-labels.print');
        Route::get('/transaksi', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/transaksi/peminjaman/{loan}', [TransactionController::class, 'showLoan'])->name('transactions.show');
        Route::get('/transaksi/pengembalian/{returnBatch}', [TransactionController::class, 'showReturn'])->name('returns.show');
        Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::post('/categories', [InventoryController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/categories/{category}', [InventoryController::class, 'updateCategory'])->name('categories.update');
        Route::post('/assets', [InventoryController::class, 'storeAsset'])->name('assets.store');
        Route::patch('/assets/{asset}', [InventoryController::class, 'updateAsset'])->name('assets.update');
        Route::post('/units', [InventoryController::class, 'storeUnit'])->name('units.store');
        Route::patch('/units/{unit}', [InventoryController::class, 'updateUnit'])->name('units.update');
    });
});
