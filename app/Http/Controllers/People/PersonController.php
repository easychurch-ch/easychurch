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

    public function index(Request $request): View
    {
        $list = $this->list($request);

        $all = \App\Modules\People\GroupTree::all();
        $flat = fn (string $flag) => $all->filter(fn ($g) => $g->{$flag} && $g->is_active)->sortBy('name')->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'members' => $g->members])->values()->all();

        return view('people.index', ['list' => $list, 'result' => $list->page(), 'tree' => \App\Modules\People\GroupTree::tree(null, $all), 'teams' => $flat('is_team'), 'small' => $flat('is_small_group')]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('people.export');
        $list = $this->list($request);

        return $list->export((string) $request->query('format', 'xlsx'), 'personen');
    }

    public function show(Request $request, string $id): View
    {
        $sensitive = $this->sensitive($request);
        $d = PeopleQueries::detail($id, $sensitive);
        abort_if($d === null, 404);
        $editable = Gate::allows('people.write') && $d['person']->status !== 'anonymized';
        $search = trim((string) $request->query('rel', ''));

        return view('people.show', $d + [
            'sensitive' => $sensitive,
            'editable' => $editable,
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
            'status' => ['required', Rule::in(['prospect', 'friend', 'member', 'former'])],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'marital_status' => ['nullable', Rule::in(PeopleLists::MARITAL)],
            'letter_salutation' => ['nullable', 'string', 'max:60'],
            'household_role' => ['nullable', Rule::in(PeopleLists::ROLES)],
            'mailing_preference' => ['nullable', Rule::in(PeopleLists::MAILING)],
            // "" = kein Haushalt, "new" = neuen anlegen, sonst ID
            'household' => ['nullable', 'string', 'max:40'],
            'household_name' => ['nullable', 'string', 'max:120'],
        ], [
            'first_name.required' => 'Vorname fehlt.',
            'last_name.required' => 'Nachname fehlt.',
            'birth_date.before_or_equal' => 'Geburtsdatum liegt in der Zukunft.',
        ]);
        $household = $data['household'] ?? '';
        $householdName = trim((string) ($data['household_name'] ?? ''));
        unset($data['household'], $data['household_name']);
        if (! $sensitive) {
            foreach (PeopleQueries::SENSITIVE_FIELDS as $f) {
                unset($data[$f]);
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

                return $person->id;
            }
            $new = Person::create($values);
            $custom = CustomFields::saveFromRequest($request, 'people.person', $new->id, $sensitive);
            Audit::log('people_person', $new->id, 'created', ['name' => ['from' => null, 'to' => "{$new->first_name} {$new->last_name}"]] + $custom);

            return $new->id;
        });

        return redirect()->route('people.show', $id)->with('status', 'Gespeichert.');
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
