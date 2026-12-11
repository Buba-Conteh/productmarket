<?php

use App\Http\Controllers\Auth\EmailVerificationCodeController;
use App\Http\Controllers\Auth\PhoneAuthController;
use App\Http\Controllers\Auth\RoleSelectionController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EarlyAccessController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\WelcomeController;
use App\Http\Middleware\EnsureOnboardingComplete;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;

// SEO Routes
Route::get('/sitemap.xml', [SitemapController::class, 'xml'])->name('sitemap.xml');

// Welcome page with SEO
Route::get('/', [WelcomeController::class, 'show'])->name('home');

// Legal pages with SEO
Route::get('/terms', [LegalController::class, 'terms'])->name('terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('privacy');

// Temporary public lead-capture route for creators/brands — see
// context/features/early-access-signup.md.
Route::get('/early-access', [EarlyAccessController::class, 'show'])->name('early-access.show');
Route::post('/early-access', [EarlyAccessController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('early-access.store');

Route::middleware('guest')->group(function () {
    Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('social.redirect');
    Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('social.callback');

    // Passwordless phone (SMS OTP) signup / login
    Route::get('auth/phone', [PhoneAuthController::class, 'show'])->name('phone.login');
    Route::post('auth/phone', [PhoneAuthController::class, 'sendCode'])
        ->middleware('throttle:6,1')->name('phone.send');
    Route::get('auth/phone/verify', [PhoneAuthController::class, 'showVerify'])->name('phone.verify');
    Route::post('auth/phone/verify', [PhoneAuthController::class, 'verify'])
        ->middleware('throttle:6,1')->name('phone.verify.store');
    Route::post('auth/phone/resend', [PhoneAuthController::class, 'resend'])
        ->middleware('throttle:6,1')->name('phone.resend');
});

// Email verification by emailed code. The code itself is sent by
// User::sendEmailVerificationNotification() on signup and on Fortify's resend.
Route::post('email/verify-code', [EmailVerificationCodeController::class, 'store'])
    ->middleware(['auth', 'throttle:6,1'])
    ->name('verification.code');

// Role picker for social / phone signups that arrive without a role. Sits
// behind auth+verified but NOT the onboarding gate (which redirects here).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('auth/select-role', [RoleSelectionController::class, 'show'])->name('role.select');
    Route::post('auth/select-role', [RoleSelectionController::class, 'store'])->name('role.select.store');
});

Route::middleware(['auth', 'verified', EnsureOnboardingComplete::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/onboarding.php';
require __DIR__.'/settings.php';
require __DIR__.'/billing.php';
require __DIR__.'/campaign.php';
require __DIR__.'/entry.php';
require __DIR__.'/product.php';
require __DIR__.'/creator.php';
require __DIR__.'/profiles.php';
require __DIR__.'/admin.php';
require __DIR__.'/messaging.php';
require __DIR__.'/analytics.php';
require __DIR__.'/growth.php';
