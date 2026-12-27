<?php

namespace App\Http\Controllers;

use App\Http\Controllers\People\GroupController;
use App\Modules\Keys\Keys;
use App\Modules\Keys\KeysLists;
use App\Support\Lists\ListDefinition;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Menü «Schlüssel»: wer welchen Schlüssel hat (keys.view), ausgeben und zurücknehmen (keys.assign). Welche Schlüssel es gibt: Admin\KeyController. */
class KeyController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('keys.view');
        $list = $this->query($request, KeysLists::people());

        return view('keys.index', ['list' => $list, 'result' => $list->page()]);
    }

    public function exportPeople(Request $request): StreamedResponse
    {
        Gate::authorize('keys.view');

        return $this->query($request, KeysLists::people())->export((string) $request->query('format', 'xlsx'), 'schluessel-personen');
    }

    /** Jede Ausgabe einzeln, auch zurückgenommene. */
    public function issued(Request $request): View
    {
        Gate::authorize('keys.view');
        $list = $this->query($request, KeysLists::assignments());

        return view('keys.index', ['list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('keys.view');

        return $this->query($request, KeysLists::assignments())->export((string) $request->query('format', 'xlsx'), 'schluessel-ausgegeben');
    }

    private function query(Request $request, ListDefinition $def): ListQuery
    {
        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    /** Seite eines Schlüssels. Mit der ID einer Ausgabe (Zeile der Liste) geht es zu ihrem Schlüssel. */
    public function show(string $id): View|RedirectResponse
    {
        Gate::authorize('keys.view');
        $key = Keys::all()->firstWhere('id', $id);
        if (! $key) {
            return redirect()->route('keys.show', DB::table('keys_assignments')->where('id', $id)->value('key_id') ?? abort(404));
        }
        [$out, $returned] = Keys::assignments(['key_id' => $id])->partition(fn ($a) => $a->returned_on === null);

        return view('keys.show', ['key' => $key, 'out' => $out, 'returned' => $returned->sortByDesc('returned_on'), 'canAssign' => Gate::allows('keys.assign'), 'canManage' => Gate::allows('reservations.resources')]);
    }

    /** Formular «Schlüssel ausgeben», mit ?key=… oder ?person=… vorbelegt. */
    public function create(Request $request): View
    {
        Gate::authorize('keys.assign');
        $id = old('person_id', $request->query('person'));
        $has = $id ? DB::table('keys_assignments')->where('person_id', $id)->whereNull('returned_on')->pluck('key_id')->all() : [];

        return view('keys.issue', ['keys' => Keys::all(onlyActive: true), 'has' => $has, 'person' => $id ? DB::table('people_persons')->where('id', $id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']) : null]);
    }

    /** Einen oder mehrere Schlüssel einer Person ausgeben: alle oder, wenn einer nicht geht, keinen. */
    public function issue(Request $request): RedirectResponse
    {
        Gate::authorize('keys.assign');
        $request->mergeIfMissing(['key_ids' => array_filter([$request->input('key_id')])]);
        $d = $request->validate([
            'key_ids' => ['required', 'array', 'max:100'], 'key_ids.*' => ['distinct', 'exists:keys_keys,id'], 'person_id' => ['required', 'exists:people_persons,id'],
            'issued_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['key_ids.*' => 'Bitte mindestens einen Schlüssel auswählen.', 'person_id.*' => 'Bitte die Person aus der Liste auswählen.', 'issued_on.*' => 'Bitte ein gültiges Datum angeben, nicht in der Zukunft.']);
        $ids = array_values($d['key_ids']);
        DB::transaction(function () use ($ids, $d) {
            $errors = array_filter(array_map(fn ($id) => Keys::issue($id, $d['person_id'], $d['issued_on'] ?? null, trim((string) ($d['note'] ?? '')) ?: null), $ids));
            if ($errors) {
                throw ValidationException::withMessages(['key_id' => array_values($errors)]);
            }
        });
        $to = match (true) {
            $request->input('from') === 'person' && Gate::allows('people.read') => route('people.show', $d['person_id']),
            $request->input('from') === 'admin' => route('admin.keys.people'),
            $request->input('from') === 'list' || count($ids) > 1 => route('keys.index'),
            default => route('keys.show', $ids[0]),
        };

        return redirect($to)->with('status', count($ids) === 1 ? 'Schlüssel ausgegeben.' : count($ids).' Schlüssel ausgegeben.');
    }

    /** Ausgabe $id zum Primärschlüssel der Person machen. */
    public function makePrimary(string $id): RedirectResponse
    {
        Gate::authorize('keys.assign');
        Keys::makePrimary(DB::table('keys_assignments')->where('id', $id)->whereNull('returned_on')->first() ?? abort(404));

        return back()->with('status', 'Primärschlüssel geändert.');
    }

    /** Einen oder mehrere Schlüssel zurücknehmen (Mehrfachauswahl der Liste); schon zurückgenommene bleiben unverändert. */
    public function takeBack(Request $request): RedirectResponse
    {
        Gate::authorize('keys.assign');
        $ids = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string']])['ids'];
        $rows = DB::table('keys_assignments')->whereIn('id', $ids)->whereNull('returned_on')->get();
        DB::transaction(fn () => $rows->each(fn ($a) => Keys::takeBack($a)));

        return back()->with('status', $rows->count() === 1 ? 'Schlüssel zurückgenommen.' : $rows->count().' Schlüssel zurückgenommen.');
    }

    /** Namenssuche: eigenes Recht, weil nicht alle, die Schlüssel ausgeben, Personen ansehen dürfen. */
    public function people(Request $request): JsonResponse
    {
        Gate::authorize('keys.assign');

        return app(GroupController::class)->lookup($request);
    }
}
