<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Schutz-Kopfzeilen für den Browser. Skripte laufen nur aus Dateien dieser Anwendung oder mit dem Einmalwert der Anfrage: Jedes <script> in
 * einer Blade-Vorlage bekommt ihn beim Übersetzen von selbst (AppServiceProvider). Attribute wie onclick="…" führt der Browser nicht aus;
 * dafür gibt es data-confirm, data-autosubmit, data-print und data-drop-broken (public/js/app.js).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $csp = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data:",
            "connect-src 'self' https://nominatim.openstreetmap.org",
            "frame-src 'self' http: https:",   // eingebettete Dienste, Links und Plugins
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ];
        $headers = [
            'Content-Security-Policy' => implode('; ', $csp),
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
        ];
        if ($request->isSecure() && ($age = (int) config('easychurch.hsts')) > 0) {
            $headers['Strict-Transport-Security'] = "max-age={$age}";
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
