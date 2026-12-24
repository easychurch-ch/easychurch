<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hinter einem Reverse Proxy kommt die Anfrage unverschlüsselt an. Steht in der .env eine Adresse mit https (APP_URL) und wird genau dieser
 * Server aufgerufen, gilt die Verbindung als verschlüsselt: Links beginnen mit https, und das Sitzungs-Cookie geht nur über https.
 * Aufrufe über eine andere Adresse (z. B. die interne im Netz der Gemeinde) bleiben, wie sie sind.
 */
class HttpsFromAppUrl
{
    public function handle(Request $request, Closure $next): Response
    {
        $url = parse_url((string) config('app.url')) ?: [];
        if (! $request->isSecure() && strtolower($url['scheme'] ?? '') === 'https' && strtolower($url['host'] ?? '') === strtolower($request->getHost())
            && in_array($request->getPort(), [80, 443, $url['port'] ?? 443], true)) {
            $request->server->set('HTTPS', 'on');
        }
        if (config('session.secure') === null) {
            config(['session.secure' => $request->isSecure()]);
        }

        return $next($request);
    }
}
