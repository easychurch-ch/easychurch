<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugriff für angemeldete Konten:
 *  1. E-Mail muss bestätigt sein (ausser eingebauter Administrator), sonst nur die Bestätigungsseite.
 *  2. Besucher (nicht als Person mit Stufe verknüpft) sehen nur den öffentlichen Kalender und die Raumreservierung.
 * Besucher-Liste ist eine Positivliste: neue Seiten sind für Besucher automatisch gesperrt.
 */
class EnsureAccess
{
    /** Routen, die Besucher benutzen dürfen. */
    private const VISITOR = ['home', 'events.index', 'events.ical', 'reservations.index', 'account', 'account.update', 'account.person', 'account.membership', 'account.notify', 'account.avatar', 'account.avatar.destroy', 'avatar', 'persons.search', 'people.index', 'impersonate.stop', 'logout', 'help.index', 'help.show', 'tour.seen', 'chat.index', 'chat.private.*', 'reservations.inquiry'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        if (! $user->is_local && ! $user->email_verified_at && ! $request->routeIs('verification.*', 'logout')) {
            return redirect()->route('verification.notice');
        }
        if ($user->isVisitor() && ! $request->routeIs(...self::VISITOR, ...['verification.*'])) {
            abort(403, 'Dafür hast du noch keine Freischaltung. Das Sekretariat schaltet dich frei, sobald dein Konto mit deiner Person verknüpft ist.');
        }

        return $next($request);
    }
}
