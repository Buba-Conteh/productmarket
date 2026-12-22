<?php

use App\Http\Controllers\Settings\HighlightsController;
use App\Http\Controllers\Settings\PayoutAccountController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\SocialAccountsController;
use App\Http\Middleware\EnsureOnboardingComplete;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', EnsureOnboardingComplete::class])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])
        ->middleware('throttle:10,1,profile-update')
        ->name('profile.update');

    Route::post('settings/profile/avatar', [ProfileController::class, 'updateAvatar'])
        ->name('profile.avatar.update');
    Route::delete('settings/profile/avatar', [ProfileController::class, 'destroyAvatar'])
        ->name('profile.avatar.destroy');
});

Route::middleware(['auth', 'verified', EnsureOnboardingComplete::class])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::middleware('role:creator')->group(function () {
        Route::get('settings/social-accounts', [SocialAccountsController::class, 'edit'])->name('social-accounts.edit');
        Route::get('settings/highlights', [HighlightsController::class, 'edit'])->name('settings.highlights.edit');
        Route::put('settings/highlights', [HighlightsController::class, 'update'])->name('settings.highlights.update');

        Route::prefix('settings/payout-account')->name('settings.payout-account.')->group(function () {
            Route::get('/', [PayoutAccountController::class, 'edit'])->name('edit');
            Route::post('connect', [PayoutAccountController::class, 'connect'])
                ->middleware('throttle:10,1')
                ->name('connect');
            Route::post('dashboard', [PayoutAccountController::class, 'dashboard'])
                ->middleware('throttle:10,1')
                ->name('dashboard');
            Route::get('return', [PayoutAccountController::class, 'return'])->name('return');
            Route::get('refresh', [PayoutAccountController::class, 'refresh'])->name('refresh');
        });
    });
});
