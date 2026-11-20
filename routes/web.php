<?php

use App\Http\Controllers\Admin\MigrationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Administration (nur Stufe admin)
    Route::middleware('tier:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/migration', [MigrationController::class, 'index'])->name('migration');
        Route::post('/migration', [MigrationController::class, 'run'])->name('migration.run');
    });
});
