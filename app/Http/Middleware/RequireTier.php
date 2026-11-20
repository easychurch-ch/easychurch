<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mindeststufe verlangen, z. B. `tier:admin` für die Administration. */
class RequireTier
{
    public function handle(Request $request, Closure $next, string $tier): Response
    {
        abort_unless($request->user()?->hasTier($tier), 403, 'Dafür fehlt dir die Berechtigung.');

        return $next($request);
    }
}
