<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\ReactivationController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\RegistrationVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', [RegisteredUserController::class, 'create'])
        ->name('register');

    Route::post('register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register');

    Route::get('register/verify', [RegistrationVerificationController::class, 'show'])
        ->name('register.verify');

    Route::post('register/verify', [RegistrationVerificationController::class, 'store'])
        ->middleware('throttle:register-verify')
        ->name('register.verify.store');

    Route::post('register/verify/resend', [RegistrationVerificationController::class, 'resend'])
        ->middleware('throttle:register-code')
        ->name('register.verify.resend');

    Route::post('register/verify/cancel', [RegistrationVerificationController::class, 'cancel'])
        ->name('register.verify.cancel');

    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('reactivate', [ReactivationController::class, 'show'])
        ->name('account.reactivate');

    Route::post('reactivate', [ReactivationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('account.reactivate.store');

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:forgot-password')
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:6,1,confirm-password');

    Route::put('password', [PasswordController::class, 'update'])->name('password.update');

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});

// Opening /logout by address, history or refresh is a GET: send it to the login door
// instead of a bare 405. It never logs anyone out; only the POST above does.
Route::get('logout', fn () => redirect()->route('login'));
