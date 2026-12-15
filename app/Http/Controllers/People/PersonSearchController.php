<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Audit;
use App\Support\ContactRequests;
use App\Support\Impersonation;
use App\Support\Nda;
use App\Support\Invitation;
use App\Support\PersonChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Stark eingeschränkte Personensuche (Recht people.search, Standard ab «Registriert»): nur nach Name, ab zwei Buchstaben,
 * höchstens 25 Treffer, keine Liste ohne Suchbegriff. Gesucht wird nur unter aktiven Personen (nicht gelöscht, nicht ehemalig,
 * nicht «Kontakt», nicht anonymisiert).
 *
 * Mehr zeigt die Suche nur mit eigenen Rechten (Standard ab «Mitarbeiter»): Adresse (people.directory.address), Telefon
 * (people.directory.phone, nur nicht sensible Festnetznummern). E-Mail und Handy gibt es nur über eine Kontaktanfrage, die die Person
 * selbst freigibt (people.contact.request, ContactRequests).
 */
class PersonSearchController extends Controller
{
    private const LIMIT = 25;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('people.search');
        $user = $request->user();
        // Wer die Liste sehen darf, sucht dort (die Suche ist in die Listenansicht integriert)
        if (Gate::allows('people.read') && $user->hasTier('staff')) {
            return redirect()->route('people.index', array_filter(['q' => $request->query('q')]));
        }
        $q = trim((string) $request->query('q', ''));
        $terms = array_values(array_filter(preg_split('/\s+/u', $q) ?: [], fn ($t) => $t !== ''));
        $locked = ! Nda::satisfied($user);   // Hinweis zum Datenschutz noch nicht bestätigt: keine Suche
        $searched = ! $locked && mb_strlen(str_replace(' ', '', $q)) >= 2;
        $results = collect();
        $more = false;
        $showAddress = Gate::allows('people.directory.address');
        $showPhone = Gate::allows('people.directory.phone');
        $canRequest = Gate::allows('people.contact.request');
        $manageUsers = Gate::allows('admin.users');
        if ($searched) {
            $query = Person::query()->whereIn('status', ['prospect', 'friend', 'member']);
            foreach (array_slice($terms, 0, 4) as $t) {
                $like = '%'.addcslashes($t, '%_\\').'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
            }
            $rows = $query->orderBy('last_name')->orderBy('first_name')->limit(self::LIMIT + 1)->get(['id', 'first_name', 'last_name', 'user_id']);
            $more = $rows->count() > self::LIMIT;
            $rows = $rows->take(self::LIMIT);
            // Login: ein Konto, mit dem man sich anmelden kann (still angelegte, nie benutzte zählen nicht); nur für die ausführliche Ansicht
            $accounts = User::whereIn('id', $rows->pluck('user_id')->filter())->get()->reject(fn (User $u) => $u->isUnused())->keyBy('id');
            $phones = $showPhone ? DB::table('people_contacts')->whereIn('person_id', $rows->pluck('id'))->where('type', 'phone')->where('sensitivity', '<>', 'sensitive')
                ->orderByDesc('preferred')->orderBy('created_at')->get(['person_id', 'value'])->groupBy('person_id') : collect();
            $results = $rows->map(function ($p) use ($user, $showAddress, $phones, $canRequest, $accounts, $manageUsers) {
                $a = $showAddress ? PersonChanges::addressRow($p->id) : null;
                $shared = ContactRequests::sharedContacts($user, $p->id);
                $account = $p->user_id ? ($accounts[$p->user_id] ?? null) : null;

                return (object) [
                    'id' => $p->id,
                    'name' => trim($p->first_name.' '.$p->last_name),
                    'address' => $a ? implode(', ', array_filter([trim(($a->street ?? '').' '.($a->street2 ?? '')), trim(($a->postal_code ?? '').' '.($a->city ?? ''))])) : '',
                    'phones' => ($phones[$p->id] ?? collect())->pluck('value')->all(),
                    'shared' => $shared,
                    'account' => $account?->id,
                    'login' => $account && ! $account->locked_at,
                    'locked' => (bool) $account?->locked_at,
                    'invitable' => $manageUsers && ! $account && Invitation::email($p->id) !== null,
                    'request' => $canRequest || $shared ? ContactRequests::state($user, $p->id) : 'none',
                ];
            });
        }

        return view('people.search', ['q' => $q, 'locked' => $locked, 'ndaRequired' => Nda::required($user), 'searched' => $searched, 'results' => $results, 'more' => $more,
            'detailed' => $showAddress || $showPhone || $canRequest, 'showAddress' => $showAddress, 'showPhone' => $showPhone,
            'manageUsers' => $manageUsers,
            'loginName' => (string) (\App\Http\Controllers\Admin\AuthSettingsController::get('sso_display_name') ?: 'Konto')]);
    }

    /** Person per E-Mail einladen, sich anzumelden (nur mit dem Recht «Benutzer verwalten»). */
    public function invite(string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        abort_unless(DB::table('people_persons')->where('id', $id)->exists(), 404);
        [$ok, $message] = Invitation::send($id);

        return $ok ? back()->with('status', $message) : back()->withErrors(['invite' => $message]);
    }

    /** Hinweis zum Schutz von Personendaten bestätigen: nur der Benutzer selbst. */
    public function acceptNda(Request $request): RedirectResponse
    {
        Gate::authorize('people.search');
        abort_if(Impersonation::active(), 403, 'Den Hinweis kann nur der Benutzer selbst bestätigen.');
        $user = $request->user();
        if (! $user->nda_accepted_at) {
            $user->forceFill(['nda_accepted_at' => now()])->save();
            Audit::log('user', (string) $user->id, 'nda_accepted');
        }

        return redirect()->back(fallback: route('people.index'));
    }

    /** E-Mail und Handy bei der Person anfragen. */
    public function request(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.contact.request');
        abort_unless(Nda::satisfied($request->user()), 403, 'Bitte zuerst den Hinweis zum Schutz von Personendaten bestätigen.');
        abort_unless(DB::table('people_persons')->where('id', $id)->exists(), 404);

        return back()->with('status', ContactRequests::request($request->user(), $id));
    }
}
