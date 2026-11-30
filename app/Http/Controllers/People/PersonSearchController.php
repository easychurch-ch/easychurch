<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\Models\Person;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Stark eingeschränkte Personensuche (Recht people.search, Standard ab «Registriert»): nur nach Name, ab zwei Buchstaben,
 * Ergebnis nur Vor- und Nachname, höchstens 25 Treffer. Keine Liste ohne Suchbegriff, keine Kontakt- oder Adressdaten.
 * Gesucht wird nur unter aktiven Personen (nicht gelöscht, nicht ehemalig, nicht «Kontakt», nicht anonymisiert).
 */
class PersonSearchController extends Controller
{
    private const LIMIT = 25;

    public function index(Request $request): View
    {
        Gate::authorize('people.search');
        $q = trim((string) $request->query('q', ''));
        $terms = array_values(array_filter(preg_split('/\s+/u', $q) ?: [], fn ($t) => $t !== ''));
        $searched = mb_strlen(str_replace(' ', '', $q)) >= 2;
        $names = collect();
        $more = false;
        if ($searched) {
            $query = Person::query()->whereIn('status', ['prospect', 'friend', 'member']);
            foreach (array_slice($terms, 0, 4) as $t) {
                $like = '%'.addcslashes($t, '%_\\').'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
            }
            $rows = $query->orderBy('last_name')->orderBy('first_name')->limit(self::LIMIT + 1)->get(['first_name', 'last_name']);
            $more = $rows->count() > self::LIMIT;
            $names = $rows->take(self::LIMIT)->map(fn ($p) => trim($p->first_name.' '.$p->last_name));
        }

        return view('people.search', ['q' => $q, 'searched' => $searched, 'names' => $names, 'more' => $more]);
    }
}