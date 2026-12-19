<?php

namespace App\Http\Middleware;

use App\Support\Plugins\Plugins;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Plugin-API: Anmeldung mit dem Schlüssel des Plugins (Authorization: Bearer ecp_…). Gespeichert ist nur der Hash.
 * Ausgeschaltete Plugins bekommen keine Antwort mehr (401). Das Plugin liegt danach in $request->attributes('plugin').
 */
class PluginApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->bearerToken();
        $plugin = $key !== '' ? Plugins::all()->first(fn ($p) => hash_equals($p->api_key_hash, hash('sha256', $key))) : null;
        if (! $plugin || ! $plugin->active) {
            return response()->json(['error' => 'Unbekannter oder gesperrter Schlüssel.'], 401);
        }
        $request->attributes->set('plugin', $plugin);

        return $next($request);
    }
}
