<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * «throttle:20,1» zählt pro Person und Route. Laravel zählt sonst alle begrenzten Routen einer Person zusammen: Die Personensuche beim Tippen
 * (viele kleine Anfragen, Limit 120) hätte so das Limit zum Senden (20) aufgebraucht.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        return parent::resolveRequestSignature($request).'|'.($route?->getName() ?? $request->method().' '.$route?->uri());
    }
}
