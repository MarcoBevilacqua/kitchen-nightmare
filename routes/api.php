<?php

use App\Http\Controllers\Api\V1\Auth\EmailVerificationCodeController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\NewPasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetCodeController;
use App\Http\Controllers\Api\V1\Auth\RegisteredUserController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\CatalogProductController;
use App\Http\Controllers\Api\V1\EmailController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PriceOverrideController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ProvinceController;
use App\Http\Controllers\Api\V1\ReceiptConfirmationController;
use App\Http\Controllers\Api\V1\ReceiptConsentController;
use App\Http\Controllers\Api\V1\ReceiptController;
use App\Http\Controllers\Api\V1\ReceiptFileController;
use App\Http\Controllers\Api\V1\ReceiptLineController;
use Illuminate\Support\Facades\Route;

/*
 * API routes for the mobile app. Every route is prefixed with /api/v1 and returns JSON.
 */
Route::prefix('v1')->name('v1.')->group(function (): void {
    // Guest routes.
    Route::get('/provinces', [ProvinceController::class, 'index'])
        ->middleware('throttle:60,1')
        ->name('provinces.index');

    Route::post('/auth/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth-guest')
        ->name('auth.register');

    Route::post('/auth/forgot-password', [PasswordResetCodeController::class, 'store'])
        ->middleware('throttle:auth-guest')
        ->name('auth.password.forgot');

    Route::post('/auth/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:auth-guest')
        ->name('auth.password.reset');

    // The failure-only limiter lives inside the SignIn action.
    Route::post('/auth/login', [SessionController::class, 'store'])
        ->name('auth.login');

    // Authenticated routes that stay open to unverified users (the Verify email screen needs them).
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [ProfileController::class, 'show'])->name('me.show');
        Route::delete('/me', [ProfileController::class, 'destroy'])->name('me.destroy');
        Route::post('/auth/logout', [SessionController::class, 'destroy'])->name('auth.logout');
        Route::post('/email/verification-code', [EmailVerificationCodeController::class, 'store'])->name('email.verification-code.store');
        Route::post('/email/verify', [EmailVerificationController::class, 'store'])->name('email.verify');
        Route::put('/me/email', [EmailController::class, 'update'])->name('me.email.update');
    });

    // Home of specs 001-003: authenticated and verified users only.
    Route::middleware(['auth:sanctum', 'verified'])->group(function (): void {
        Route::patch('/me', [ProfileController::class, 'update'])->name('me.update');
        Route::put('/me/password', [PasswordController::class, 'update'])->name('me.password.update');

        // Spec 001: Reference prices and the User's own Overrides. No write routes for the catalog itself (AC-17).
        Route::get('/catalog-products', [CatalogProductController::class, 'index'])->name('catalog-products.index');
        Route::get('/catalog-products/{catalogProduct}', [CatalogProductController::class, 'show'])->name('catalog-products.show');
        Route::put('/catalog-products/{catalogProduct}/override', [PriceOverrideController::class, 'update'])->name('catalog-products.override.update');
        Route::delete('/catalog-products/{catalogProduct}/override', [PriceOverrideController::class, 'destroy'])->name('catalog-products.override.destroy');

        // Spec 002: grocery receipts, extracted by an external service the User consents to first (AC-50).
        Route::get('/receipt-consent', [ReceiptConsentController::class, 'show'])->name('receipt-consent.show');
        Route::put('/receipt-consent', [ReceiptConsentController::class, 'update'])->name('receipt-consent.update');
        Route::post('/receipts', [ReceiptController::class, 'store'])
            ->middleware('throttle:receipt-uploads')
            ->name('receipts.store');
        Route::get('/receipts', [ReceiptController::class, 'index'])->name('receipts.index');
        Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->name('receipts.show');
        Route::get('/receipts/{receipt}/file', [ReceiptFileController::class, 'show'])->name('receipts.file.show');
        Route::delete('/receipts/{receipt}/lines/{line}', [ReceiptLineController::class, 'destroy'])->scopeBindings()->name('receipts.lines.destroy');
        Route::post('/receipts/{receipt}/confirm', [ReceiptConfirmationController::class, 'store'])->name('receipts.confirm');
    });
});
