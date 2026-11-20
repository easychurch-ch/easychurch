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
        if (! $m['active'] || $request->routeIs('login', 'logout') || $request->user()?->tier === 'admin') {
            return $next($request);
        }

        return response()->view('maintenance', ['text' => $m['text']], 503);
    }
}
