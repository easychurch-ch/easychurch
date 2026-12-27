<?php

use App\Http\Controllers\Api\PluginApiController;
use Illuminate\Support\Facades\Route;

// Anstoss der geplanten Aufgaben von aussen, z. B. aus dem Aufgabenplaner der Synology (App\Support\ScheduledTasks)
Route::get('/cron/{token}', \App\Http\Controllers\Api\CronController::class)->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:30,1')->name('api.cron');

// Plugin-API v1 (/api/plugin/v1): Anmeldung mit dem Schlüssel des Plugins, Begrenzung pro Plugin. Beschreibung: docs/plugins.md
Route::prefix('plugin/v1')->middleware(['plugin.api', 'throttle:plugin-api'])->name('api.plugin.')->group(function () {
    $c = PluginApiController::class;
    Route::get('/', [$c, 'info'])->name('info');
    Route::post('/ticket', [$c, 'ticket'])->name('ticket');
    Route::get('/users', [$c, 'users'])->name('users');
    Route::get('/users/{id}', [$c, 'user'])->whereNumber('id')->name('user');
    Route::get('/access', [$c, 'access'])->name('access');
    Route::post('/keys', [$c, 'assignKey'])->name('keys.assign');
    Route::get('/config', [$c, 'config'])->name('config');
    Route::get('/design', [$c, 'design'])->name('design');
    Route::put('/todos', [$c, 'todos'])->name('todos');
    Route::post('/mail', [$c, 'mail'])->middleware('throttle:plugin-mail')->name('mail');
});
