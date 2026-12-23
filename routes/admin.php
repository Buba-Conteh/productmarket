<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminEarlyAccessController;
use App\Http\Controllers\Admin\AdminEarningsController;
use App\Http\Controllers\Admin\AdminPayoutController;
use App\Http\Controllers\Admin\AdminSettingsController;
use App\Http\Controllers\Admin\AdminUserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');

    Route::prefix('earnings')->name('earnings.')->group(function () {
        Route::get('/', [AdminEarningsController::class, 'index'])->name('index');
        Route::post('refresh', [AdminEarningsController::class, 'refresh'])->name('refresh');
    });

    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('{user}', [AdminUserController::class, 'show'])->name('show');
        Route::patch('{user}/status', [AdminUserController::class, 'updateStatus'])->name('update-status');
        Route::post('{user}/verify-email', [AdminUserController::class, 'verifyEmail'])->name('verify-email');
        Route::post('{user}/social-accounts/{socialAccount}/sync', [AdminUserController::class, 'syncSocialAccount'])->name('sync-social');
    });

    Route::prefix('early-access')->name('early-access.')->group(function () {
        Route::get('/', [AdminEarlyAccessController::class, 'index'])->name('index');
        Route::get('export', [AdminEarlyAccessController::class, 'exportCsv'])->name('export');
    });

    Route::prefix('payouts')->name('payouts.')->group(function () {
        Route::get('/', [AdminPayoutController::class, 'index'])->name('index');
        Route::post('{payout}/retry', [AdminPayoutController::class, 'retry'])->name('retry');
        Route::post('{payout}/send-code', [AdminPayoutController::class, 'sendCode'])->name('send-code');
        Route::post('{payout}/send', [AdminPayoutController::class, 'send'])->name('send');
    });

    Route::get('settings', [AdminSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [AdminSettingsController::class, 'update'])->name('settings.update');
});
