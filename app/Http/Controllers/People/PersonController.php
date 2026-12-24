<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\Models\Household;
use App\Modules\People\Models\Person;
use App\Modules\People\PeopleLists;
use App\Modules\People\PeopleQueries;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Personen: Liste, Export, Detail, Erfassen, Bearbeiten, Löschen (Papierkorb), Wiederherstellen.
 * Ablauf jeder Änderung wie in myChurchPortal: Recht → Validierung → DB → Protokoll.
 */
class PersonController extends Controller
{
    private function sensitive(Request $request): bool
    {
        return Gate::allows('people.fields.sensitive');
    }

    private function list(Request $request): ListQuery
    {
        $def = PeopleLists::people($this->sensitive($request));

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        // Wer die Personen nicht einsehen darf, sieht nur die Personensuche
        if (! (Gate::allows('people.read') && $user->hasTier('staff'))) {
            return redirect()->route('persons.search', array_filter(['q' => $request->query('q')]));
        }
        if (! \App\Support\Nda::satisfied($user)) {
            return view('people.locked');   // erst den Hinweis zum Schutz von Personendaten bestätigen
        }
        $fresh = ListState::isFresh($request, 'people.people');
        $list = $this->list($request);

        $all = \App\Modules\People\GroupTree::all();
        $flat = fn (string $flag) => $all->filter(fn ($g) => $g->{$flag} && $g->is_active)->sortBy('name')->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'members' => $g->members])->values()->all();

        $teams = $flat('is_team');
        $small = \App\Modules\People\GroupTree::smallGroups();
        $picks = \App\Modules\People\GroupPicks::resolve($request, $list->state, ['all' => $all->keys()->all(), 'teams' => array_column($teams, 'id'), 'small' => array_column($small, 'id')], $fresh);

        return view('people.index', ['list' => $list, 'result' => $list->page(), 'tree' => \App\Modules\People\GroupTree::tree(null, $all), 'teams' => $teams, 'small' => $small, 'picks' => $picks, 'staffCounts' => \App\Modules\People\StaffRoles::counts(), 'groupNames' => $all->pluck('name', 'id')->all() + array_column($small, 'name', 'id')]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('people.export');
        $list = $this->list($request);

        return $list->export((string) $request->query('format', 'xlsx'), 'personen');
    }

    /** E-Mail-Adressen der angezeigten Personen (Filter und Suche der Liste, alle Seiten) als Semikolon-Liste für die Zwischenablage. */
    public function exportEmails(Request $request): \Illuminate\Http\JsonResponse
    {
        Gate::authorize('people.export');
        abort_unless(\App\Support\Nda::satisfied($request->user()), 403);
        $list = $this->list($request);
        $ids = $list->filtered()->distinct()->pluck('p.id')->all();
        $out = PeopleLists::emailList($ids, $this->sensitive($request));
        \App\Support\Audit::log('export', $list->def->id, 'exported', ['format' => 'email-list', 'amount' => $out['count'], 'filter' => $list->state->filter, 'q' => $list->state->q ?: null]);

        return response()->json($out);
    }

    public function show(Request $request, string $id): View
    {
        abort_unless(\App\Support\GroupAccess::seesPerson($request->user(), $id), 403);   // Personen ansehen oder Leitung einer Gruppe der Person
        $sensitive = $this->sensitive($request);
        $d = PeopleQueries::detail($id, $sensitive);
        abort_if($d === null, 404);
        $editable = Gate::allows('people.write') && $d['person']->status !== 'anonymized';
        $search = trim((string) $request->query('rel', ''));

        return view('people.show', $d + [
            'accessBlock' => \App\Support\RightsGuard::accessBlock($request->user(), $id),
            'accessAdmin' => Gate::allows('admin.users') && $d['person']->status !== 'anonymized',
            'linkable' => Gate::allows('admin.users') ? DB::table('users')->whereNull('locked_at')->where('is_local', false)->whereNotIn('id', DB::table('people_persons')->whereNotNull('user_id')->where('id', '<>', $id)->pluck('user_id'))->orderBy('name')->get(['id', 'username', 'name']) : collect(),
            'sensitive' => $sensitive,
            'editable' => $editable,
            'keys' => \App\Modules\Keys\Keys::ready() && Gate::allows('keys.view') ? \App\Modules\Keys\Keys::assignments(['person_id' => $id]) : null,
            'contactEditable' => $d['person']->status !== 'anonymized' && \App\Support\GroupAccess::editsContacts($request->user(), $id),
            'search' => $search,
            'candidates' => $editable && $search !== '' ? PeopleQueries::candidates($search, $id) : collect(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('people.write');

        return view('people.form', ['person' => null, 'households' => PeopleQueries::householdOptions(), 'sensitive' => Gate::allows('people.fields.sensitive')]);
    }

    public function edit(string $id): View
    {
        Gate::authorize('people.write');
        $person = Person::findOrFail($id);
        abort_if($person->status === 'anonymized', 404);

        return view('people.form', ['person' => $person, 'households' => PeopleQueries::householdOptions(), 'sensitive' => Gate::allows('people.fields.sensitive')]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->save($request, Person::findOrFail($id));
    }

    /** Person anlegen oder bearbeiten. Sensible Felder werden ohne Recht nicht angetastet. */
    private function save(Request $request, ?Person $person): RedirectResponse
    {
        Gate::authorize('people.write');
        abort_if($person?->status === 'anonymized', 422, 'Anonymisierte Personen können nicht bearbeitet werden.');
        $sensitive = $this->sensitive($request);

        $data = $request->validate([
            'salutation' => ['nullable', 'string', 'max:30'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'gender' => ['nullable', Rule::in(PeopleLists::GENDERS)],
            'status' => ['required', Rule::in(['prospect', 'friend', 'member', 'former', 'contact'])],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'marital_status' => ['nullable', Rule::in(PeopleLists::MARITAL)],
            'letter_salutation' => ['nullable', 'string', 'max:60'],
            'household_role' => ['nullable', Rule::in(PeopleLists::ROLES)],
            'company' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'string', 'max:120'],
            'monthly_mailing' => ['boolean'],
            'mailing_items' => ['nullable', 'string', 'max:255'],
            'export_address' => ['nullable', Rule::in(PeopleLists::EXPORT_ADDRESS)],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
            'left_on' => ['nullable', 'date_format:Y-m-d'],
            'baptized_on' => ['nullable', 'date_format:Y-m-d'],
            'died_on' => ['nullable', 'date_format:Y-m-d'],
            'mailing_preference' => ['nullable', Rule::in(PeopleLists::MAILING)],
            // "" = kein Haushalt, "new" = neuen anlegen, sonst ID
            'household' => ['nullable', 'string', 'max:40'],
            'household_name' => ['nullable', 'string', 'max:120'],
        ], [
            'first_name.required' => 'Vorname fehlt.',
            'last_name.required' => 'Nachname fehlt.',
            'birth_date.before_or_equal' => 'Geburtsdatum liegt in der Zukunft.',
        ]);
        $data['monthly_mailing'] = $request->boolean('monthly_mailing');
        $household = $data['household'] ?? '';
        $householdName = trim((string) ($data['household_name'] ?? ''));
        unset($data['household'], $data['household_name']);
        // Felder, die die Freischaltstufe nicht ändern darf (Matrix unter Rollen & Rechte), bleiben unangetastet
        foreach (array_keys(\App\Support\FieldAccess::fields('people.person')) as $field) {
            if (! \App\Support\FieldAccess::write('people.person', $field)) {
                unset($data[$field]);
            }
        }

        $id = DB::transaction(function () use ($data, $household, $householdName, $person, $request, $sensitive) {
            $householdId = null;
            if ($household === 'new') {
                $h = Household::create(['name' => $householdName !== '' ? $householdName : "Familie {$data['last_name']}"]);
                Audit::log('people_household', $h->id, 'created', ['name' => ['from' => null, 'to' => $h->name]]);
                $householdId = $h->id;
            } elseif ($household !== '') {
                $householdId = Household::findOrFail($household)->id;
            }
            $values = $data + ['household_id' => $householdId];

            if ($person) {
                $before = $person->only(array_keys($values));
                $person->update($values);
                $custom = CustomFields::saveFromRequest($request, 'people.person', $person->id, $sensitive);
                if ($diff = Audit::diff($before, $values, PeopleQueries::SENSITIVE_FIELDS) + $custom) {
                    Audit::log('people_person', $person->id, 'updated', $diff);
                }

                \App\Support\LevelRules::sync($person->id);   // Regeln der Standardrollen neu prüfen

                return $person->id;
            }
            $new = Person::create($values);
            $custom = CustomFields::saveFromRequest($request, 'people.person', $new->id, $sensitive);
            Audit::log('people_person', $new->id, 'created', ['name' => ['from' => null, 'to' => "{$new->first_name} {$new->last_name}"]] + $custom);

            \App\Support\LevelRules::sync($new->id);   // Stufe eines bestehenden Kontos nachrechnen

            return $new->id;
        });

        return redirect()->route('people.show', $id)->with('status', 'Gespeichert.');
    }

    /** Zugang: Freischaltstufe der Person und Verknüpfung mit dem Benutzerkonto (Recht admin.users). Die Stufe geht automatisch aufs Konto über. */
    public function access(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $p = DB::table('people_persons')->where('id', $id)->whereNull('deleted_at')->first() ?? abort(404);
        abort_if($p->status === 'anonymized', 422);
        $d = $request->validate(['level' => ['required', Rule::in(\App\Models\User::LEVELS)], 'user_id' => ['nullable', 'integer', 'exists:users,id']]);
        $newUser = $d['user_id'] ?? null;
        if ($newUser !== null) {
            $u = \App\Models\User::findOrFail($newUser);
            abort_if($u->is_local, 422, 'Der eingebaute Administrator kann nicht verknüpft werden.');
            abort_if(DB::table('people_persons')->where('user_id', $newUser)->where('id', '<>', $id)->exists(), 422, 'Dieses Konto ist schon mit einer anderen Person verknüpft.');
        }
        $diff = [];
        if ($p->level !== $d['level']) {
            $diff['level'] = ['from' => $p->level, 'to' => $d['level']];
        }
        if ((int) $p->user_id !== (int) $newUser) {
            $diff['user'] = ['from' => $p->user_id ? (string) $p->user_id : null, 'to' => $newUser ? (string) $newUser : null];
        }
        $reason = $diff ? \App\Support\RightsGuard::accessBlock($request->user(), $id, $d['level'], $newUser === null ? null : (int) $newUser) : null;
        abort_if($reason !== null, 403, (string) $reason);
        DB::table('people_persons')->where('id', $id)->update(['level' => $d['level'], 'user_id' => $newUser, 'updated_at' => now()]);
        if ($diff) {
            Audit::log('people_person', $id, 'access_changed', $diff);
        }
        // Konten neu einstufen: ein abgehängtes fällt auf Besucher zurück, das verknüpfte erhält die Stufe der Person
        foreach (array_filter([$p->user_id, $newUser]) as $uid) {
            if ($user = \App\Models\User::find($uid)) {
                \App\Support\AccessLevel::apply($user);
            }
        }

        return back()->with('status', 'Zugang gespeichert.');
    }

    /** Löschen = in den Papierkorb. Für Austritte gibt es den Status „Ehemalig“. */
    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('people.write');
        $p = Person::findOrFail($id);
        DB::transaction(function () use ($p) {
            $p->delete();
            Audit::log('people_person', $p->id, 'deleted', ['name' => ['from' => "{$p->first_name} {$p->last_name}", 'to' => null]]);
        });

        return redirect()->route('people.index')->with('status', __('people.deleted'));
    }

    public function trash(Request $request): View
    {
        Gate::authorize('people.restore');
        $def = PeopleLists::trash();
        $list = new ListQuery($def, ListState::fromRequest($request, $def), $request->user());

        return view('people.trash', ['list' => $list, 'result' => $list->page()]);
    }

    public function trashExport(Request $request): StreamedResponse
    {
        Gate::authorize('people.restore');
        $def = PeopleLists::trash();
        $list = new ListQuery($def, ListState::fromRequest($request, $def), $request->user());

        return $list->export((string) $request->query('format', 'xlsx'), 'papierkorb-personen');
    }

    public function restore(string $id): RedirectResponse
    {
        Gate::authorize('people.restore');
        $p = Person::onlyTrashed()->findOrFail($id);
        $p->restore();
        Audit::log('people_person', $p->id, 'restored', ['name' => ['from' => null, 'to' => "{$p->first_name} {$p->last_name}"]]);

        return redirect()->route('people.show', $p->id)->with('status', 'Wiederhergestellt.');
    }
}
