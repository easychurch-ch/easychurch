<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Wartungsmodus (Administration → System): nur Administratoren können die App benutzen. */
class Maintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        $m = Settings::maintenance();
        if (! $m['active'] || $request->routeIs('login', 'logout', 'impersonate.stop') || $request->user()?->tier === 'admin') {
            return $next($request);
        }

        return response()->view('errors.503', ['text' => $m['text'], 'logout' => $request->user() !== null], 503, ['Retry-After' => '60']);
    }
}
