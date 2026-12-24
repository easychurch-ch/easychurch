<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['throttle' => \App\Http\Middleware\ThrottlePerRoute::class, 'tier' => \App\Http\Middleware\RequireTier::class, 'access' => \App\Http\Middleware\EnsureAccess::class, 'people.access' => \App\Http\Middleware\PeopleAccess::class, 'plugin.api' => \App\Http\Middleware\PluginApiAuth::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->append([\App\Http\Middleware\HttpsFromAppUrl::class, \App\Http\Middleware\SecurityHeaders::class]);
        // Wartungsmodus und gesperrte Konten auf allen Seiten
        $middleware->web(append: [\App\Http\Middleware\Maintenance::class, \App\Http\Middleware\LockedAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // «419 Page Expired» (Sitzung abgelaufen oder Seite zu lange offen): statt der Fehlerseite zurück zur Anmeldung bzw. zur vorigen Seite
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {   // 419 kommt als HttpException an (Laravel wandelt TokenMismatchException vorher um)
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }
            if ($request->user()) {
                return redirect()->back(fallback: route('home'))->with('error', 'Die Seite war zu lange geöffnet. Bitte noch einmal versuchen.');
            }

            return redirect()->route('login')->with('notice', 'Die Sitzung ist abgelaufen. Bitte melde dich neu an.');
        });
        // Zu viele Anfragen in kurzer Zeit: beim Absenden eines Formulars zurück mit dem eingegebenen Text statt «429 Too Many Requests»
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->isMethodSafe()) {
                return null;
            }
            $wait = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

            return redirect()->back(fallback: route('home'))->withInput($request->except(['password', 'password_confirmation', 'current_password']))
                ->with('error', "Zu viele Anfragen in kurzer Zeit. Bitte in {$wait} ".($wait === 1 ? 'Sekunde' : 'Sekunden').' nochmals versuchen.');
        });
    })->create();
