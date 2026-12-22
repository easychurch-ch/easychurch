<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Access\AccessFile;
use App\Modules\Access\AccessGroups;
use App\Modules\Access\AccessLists;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Administration → Infrastruktur → Schliessgruppen: welche es gibt und welche Gruppen und Teams darauf berechtigt sind (Regeln in AccessGroups). */
class AccessGroupController extends Controller
{
    private const RIGHT = 'reservations.resources';

    private const MENU = 'admin.access-groups';

    public function index(Request $request): View
    {
        $edit = AdminAccess::view(self::RIGHT, self::MENU);
        $list = $this->query($request);

        return view('admin.access.index', ['list' => $list, 'result' => $list->page(), 'canEdit' => $edit]);
    }

    public function export(Request $request): StreamedResponse
    {
        AdminAccess::view(self::RIGHT, self::MENU);

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'schliessgruppen');
    }

    private function query(Request $request): ListQuery
    {
        $def = AccessLists::groups();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function create(): View
    {
        Gate::authorize(self::RIGHT);

        return view('admin.access.create');
    }

    public function show(string $id): View
    {
        $edit = AdminAccess::view(self::RIGHT, self::MENU);

        return view('admin.access.show', ['access' => self::find($id), 'canEdit' => $edit, 'grants' => AccessGroups::grants(['access_group_id' => $id]), 'people' => AccessGroups::people($id), 'groups' => self::choices()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $v = self::values($request, null);
        $id = AccessGroups::create($v['name'], $v['description']);

        return redirect()->route('admin.access-groups.show', $id)->with('status', "Schliessgruppe «{$v['name']}» angelegt. Jetzt Gruppen und Teams berechtigen.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $old = self::find($id);
        $v = self::values($request, $id);
        DB::table('access_groups')->where('id', $id)->update($v + ['updated_at' => now()]);
        if ($diff = Audit::diff((array) $old, $v)) {
            Audit::log('access_group', $id, 'updated', $diff);
        }

        return back()->with('status', 'Gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $access = self::find($id);
        DB::table('access_groups')->where('id', $id)->delete();
        Audit::log('access_group', $id, 'deleted', ['name' => ['from' => $access->name, 'to' => null]]);

        return redirect()->route(self::MENU)->with('status', "Schliessgruppe «{$access->name}» gelöscht.");
    }

    /** Gruppe oder Team berechtigen, von der Schliessgruppe oder von der Gruppenseite aus. */
    public function grant(Request $request): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $d = $request->validate(['access_group_id' => ['required', 'exists:access_groups,id'], 'group_id' => ['required', 'exists:people_groups,id']],
            ['access_group_id.*' => 'Bitte eine Schliessgruppe auswählen.', 'group_id.*' => 'Bitte eine Gruppe oder ein Team auswählen.']);
        AccessGroups::grant($d['access_group_id'], self::group($d['group_id']), $request->boolean('include_subgroups'));

        return back()->with('status', 'Berechtigung gespeichert.');
    }

    /** Wartende Berechtigung von Hand mit einer Gruppe verbinden. */
    public function connect(Request $request, string $grant): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $g = DB::table('access_group_grants')->where('id', $grant)->whereNull('group_id')->first() ?? abort(404);
        $d = $request->validate(['group_id' => ['required', 'exists:people_groups,id']], ['group_id.*' => 'Bitte eine Gruppe oder ein Team auswählen.']);
        AccessGroups::connect($g, self::group($d['group_id']));

        return back()->with('status', 'Berechtigung gespeichert.');
    }

    public function revoke(string $grant): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        AccessGroups::revoke(DB::table('access_group_grants')->where('id', $grant)->first() ?? abort(404));

        return back()->with('status', 'Berechtigung entfernt.');
    }

    /** Zuordnung «Team → Schliessgruppe» hinterlegen. Gespeichert werden nur die gelesenen Paare, nicht die Datei. */
    public function file(Request $request): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $request->validate(['file' => ['required', 'file', 'max:1024']], ['file.*' => 'Bitte eine Datei bis 1 MB auswählen.']);
        $file = $request->file('file');
        $r = AccessFile::parse((string) $file->get());
        if ($r['bad'] || ! $r['rows']) {
            throw ValidationException::withMessages(['file' => $r['bad']
                ? 'Nichts übernommen: Zeile '.implode(', ', array_slice($r['bad'], 0, 10)).' ist nicht lesbar. Erwartet wird «Team;Schliessgruppe».'
                : 'In der Datei steht keine Zuordnung. Erwartet wird «Team;Schliessgruppe», eine Zeile je Berechtigung.']);
        }

        return back()->with('accessFile', AccessGroups::importFile($r['rows'], $file->getClientOriginalName()));
    }

    /** Beispieldatei mit erfundenen Namen. */
    public function example(): StreamedResponse
    {
        Gate::authorize(self::RIGHT);

        return response()->streamDownload(fn () => print("\xEF\xBB\xBF".file_get_contents(resource_path('examples/schliessgruppen.csv'))), 'schliessgruppen-beispiel.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Gruppen und Teams zur Auswahl. @return Collection<int, object> */
    private static function choices(): Collection
    {
        return DB::table('people_groups')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'is_team']);
    }

    private static function group(string $id): object
    {
        return DB::table('people_groups')->where('id', $id)->first(['id', 'name']) ?? abort(404);
    }

    private static function find(string $id): object
    {
        return DB::table('access_groups')->where('id', $id)->first() ?? abort(404);
    }

    /** @return array{name: string, description: ?string} */
    private static function values(Request $request, ?string $id): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190', Rule::unique('access_groups', 'name')->ignore($id)], 'description' => ['nullable', 'string', 'max:500']],
            ['name.required' => 'Bitte einen Namen angeben.', 'name.unique' => 'Diese Schliessgruppe gibt es schon.']);

        return ['name' => trim($d['name']), 'description' => trim((string) ($d['description'] ?? '')) ?: null];
    }
}
