<?php

use App\Http\Controllers\Admin\MigrationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\People\PersonController;
use App\Http\Controllers\People\PersonPartsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Personen (Routen englisch, wie myChurchPortal: /people, /people/{id}, /people/new, /people/trash)
    Route::middleware(['tier:staff', 'can:people.read'])->prefix('people')->name('people.')->group(function () {
        Route::get('/', [PersonController::class, 'index'])->name('index');
        Route::get('/export', [PersonController::class, 'export'])->name('export');
        Route::get('/new', [PersonController::class, 'create'])->name('create');
        Route::post('/', [PersonController::class, 'store'])->name('store');
        Route::get('/trash', [PersonController::class, 'trash'])->name('trash');
        Route::post('/trash/{id}/restore', [PersonController::class, 'restore'])->name('restore');
        Route::get('/{id}', [PersonController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [PersonController::class, 'edit'])->name('edit');
        Route::put('/{id}', [PersonController::class, 'update'])->name('update');
        Route::delete('/{id}', [PersonController::class, 'destroy'])->name('destroy');

        Route::post('/{id}/contacts', [PersonPartsController::class, 'storeContact'])->name('contacts.store');
        Route::delete('/{id}/contacts/{contact}', [PersonPartsController::class, 'destroyContact'])->name('contacts.destroy');
        Route::post('/{id}/addresses', [PersonPartsController::class, 'storeAddress'])->name('addresses.store');
        Route::delete('/{id}/addresses/{address}', [PersonPartsController::class, 'destroyAddress'])->name('addresses.destroy');
        Route::put('/{id}/household', [PersonPartsController::class, 'updateHousehold'])->name('household.update');
        Route::post('/{id}/relationships', [PersonPartsController::class, 'storeRelationship'])->name('relationships.store');
        Route::delete('/{id}/relationships/{relationship}', [PersonPartsController::class, 'destroyRelationship'])->name('relationships.destroy');
    });

    // Administration (nur Stufe admin)
    Route::middleware('tier:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/migration', [MigrationController::class, 'index'])->name('migration');
        Route::post('/migration', [MigrationController::class, 'run'])->name('migration.run');
    });
});
