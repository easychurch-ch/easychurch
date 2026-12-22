<?php

namespace App\Http\Controllers;

use App\Http\Controllers\People\GroupController;
use App\Modules\Keys\Keys;
use App\Modules\Keys\KeysLists;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Menü «Schlüssel»: wer welchen Schlüssel hat (keys.view), ausgeben und zurücknehmen (keys.assign). Welche Schlüssel es gibt: Admin\KeyController. */
class KeyController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('keys.view');
        $list = $this->query($request);

        return view('keys.index', ['list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('keys.view');

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'schluessel-ausgegeben');
    }

    private function query(Request $request): ListQuery
    {
        $def = KeysLists::assignments();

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

        return view('keys.issue', ['keys' => Keys::all(onlyActive: true), 'person' => $id ? DB::table('people_persons')->where('id', $id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']) : null]);
    }

    public function issue(Request $request): RedirectResponse
    {
        Gate::authorize('keys.assign');
        $d = $request->validate([
            'key_id' => ['required', 'exists:keys_keys,id'], 'person_id' => ['required', 'exists:people_persons,id'],
            'issued_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:500'],
        ], ['key_id.*' => 'Bitte einen Schlüssel auswählen.', 'person_id.*' => 'Bitte die Person aus der Liste auswählen.', 'issued_on.*' => 'Bitte ein gültiges Datum angeben, nicht in der Zukunft.']);
        if ($error = Keys::issue($d['key_id'], $d['person_id'], $d['issued_on'] ?? null, trim((string) ($d['note'] ?? '')) ?: null)) {
            return back()->withInput()->withErrors(['key_id' => $error]);
        }
        $toPerson = $request->input('from') === 'person' && Gate::allows('people.read');

        return ($toPerson ? redirect()->route('people.show', $d['person_id']) : redirect()->route('keys.show', $d['key_id']))->with('status', 'Schlüssel ausgegeben.');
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
