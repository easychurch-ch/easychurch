<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Gesperrte Konten (Administration → Benutzer) werden sofort abgemeldet. */
class LockedAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->locked_at) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['username' => 'Dieses Konto ist gesperrt.']);
        }

        return $next($request);
    }
}
