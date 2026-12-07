<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\MinerController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/miners');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');

    Route::get('/two-factor-challenge', [LoginController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [LoginController::class, 'verifyChallenge'])->middleware('throttle:two-factor');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/miners', [MinerController::class, 'index'])->name('miners.index');
    Route::post('/miners', [MinerController::class, 'store'])->name('miners.store');
    Route::get('/miners/{miner}', [MinerController::class, 'show'])->name('miners.show');
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')
        ->name('miners.pool.update');

    Route::get('/profile/avatar', [AvatarController::class, 'show'])->name('avatar.show');
    Route::post('/profile/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:uploads')
        ->name('avatar.update');

    Route::get('/profile/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->middleware('throttle:two-factor')
        ->name('two-factor.confirm');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
});
