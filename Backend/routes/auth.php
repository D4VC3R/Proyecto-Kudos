<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RecoverAccountController;
use App\Http\Controllers\Auth\RegisteredUserController;
use Illuminate\Support\Facades\Route;

/**
 * Rutas relacionadas con el login
 */
Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware(['guest', 'throttle:auth', 'throttle:registrations'])
    ->name('register');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware(['guest', 'throttle:auth'])
    ->name('login');

// Además del límite por IP, RecoverAccountRequest limita los intentos por cuenta.
Route::post('/recover', [RecoverAccountController::class, 'store'])
    ->middleware(['guest', 'throttle:auth'])
    ->name('account.recover');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::post('/logout-all', [AuthenticatedSessionController::class, 'destroyAll'])
        ->name('logout.all');
});
