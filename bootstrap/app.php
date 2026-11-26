<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['tier' => \App\Http\Middleware\RequireTier::class, 'access' => \App\Http\Middleware\EnsureAccess::class, 'people.access' => \App\Http\Middleware\PeopleAccess::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        // Wartungsmodus und gesperrte Konten auf allen Seiten
        $middleware->web(append: [\App\Http\Middleware\Maintenance::class, \App\Http\Middleware\LockedAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
