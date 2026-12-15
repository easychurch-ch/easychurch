<?php

namespace App\Http\Middleware;

use App\Support\GroupAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zugang zu den Personen- und Gruppenseiten: Recht «Personen ansehen». Wer es nicht hat, aber eine Gruppe oder Kleingruppe leitet,
 * erreicht nur die Seiten seiner Gruppen und deren Mitglieder; die Prüfung auf das einzelne Objekt macht dann der Controller (GroupAccess).
 */
class PeopleAccess
{
    private const LEADER_ROUTES = [
        'people.groups.mine', 'people.groups.show', 'people.groups.members.*', 'people.small.show', 'people.small.update', 'people.small.members.*',
        'people.lookup', 'people.show', 'people.contacts.*', 'people.addresses.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user, 403);
        if (! \App\Support\Nda::satisfied($user)) {
            return redirect()->route('people.index');   // zeigt die Bestätigung des Datenschutzhinweises
        }
        if (Gate::forUser($user)->allows('people.read') || (GroupAccess::leadsAny($user) && $request->routeIs(...self::LEADER_ROUTES))) {
            return $next($request);
        }
        abort(403);
    }
}
