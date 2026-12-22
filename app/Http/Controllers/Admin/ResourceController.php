<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\People\GroupTree;
use App\Modules\Reservations\ReservationsLists;
use App\Modules\Reservations\Rooms;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Verwaltung von Räumen (admin.resources) und Material (admin.material): Kacheln, Liste, Erfassen, Stammdaten.
 * Die Art steht als Vorgabe «kind» an der Route. Einzelheiten stehen auf der Raumseite (RoomController).
 */
class ResourceController extends Controller
{
    /** Kacheln: Räume nach Stockwerk, Material nach Gruppe. */
    public function index(string $kind): View
    {
        $edit = AdminAccess::view('reservations.resources', self::route($kind));
        $items = DB::table('reservations_resources as r')->leftJoin('reservations_groups as g', 'g.id', '=', 'r.group_id')->where('r.kind', $kind)
            ->orderBy('g.sort_order')->orderBy('g.name')->orderBy('r.sort_order')->orderBy('r.name')->get(['r.*', 'g.name as group_name']);

        return view('admin.resources', [
            'kind' => $kind, 'canEdit' => $edit, 'items' => $items, 'owners' => Rooms::owners(), 'groups' => self::groups(),
            'covers' => DB::table('reservations_resource_files')->whereIn('resource_id', $items->pluck('id'))->where('kind', 'rules')->where('mime', 'image/jpeg')->orderByDesc('created_at')->orderByDesc('id')->pluck('id', 'resource_id'),
        ]);
    }

    public function list(Request $request, string $kind): View
    {
        AdminAccess::view('reservations.resources', self::route($kind));
        $list = $this->query($request, $kind);

        return view('admin.resources-list', ['kind' => $kind, 'list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request, string $kind): StreamedResponse
    {
        AdminAccess::view('reservations.resources', self::route($kind));

        return $this->query($request, $kind)->export((string) $request->query('format', 'xlsx'), $kind === 'room' ? 'raeume' : 'material');
    }

    private function query(Request $request, string $kind): ListQuery
    {
        $def = $kind === 'room' ? ReservationsLists::rooms() : ReservationsLists::material();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function create(string $kind): View
    {
        Gate::authorize('reservations.resources');

        return view('admin.resource-form', ['kind' => $kind, 'groups' => self::groups(), 'teams' => self::teams()]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $v = self::values($request) + ['kind' => $kind, 'is_active' => true];
        $owner = self::owner($request);
        $id = (string) Str::uuid7();
        DB::transaction(function () use ($v, $id, $owner) {
            DB::table('reservations_resources')->insert($v + ['id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log('reservations_resource', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);
            Rooms::setOwner($id, $owner);
        });

        return redirect()->route('rooms.show', $id)->with('status', "«{$v['name']}» angelegt. Hier kannst du ".($kind === 'room' ? 'Raumordnung und Pläne' : 'Anleitung und Fotos').' hinterlegen.');
    }

    /** Stammdaten. */
    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $old = DB::table('reservations_resources')->where('id', $id)->first() ?? abort(404);
        $v = self::values($request) + ['kind' => $request->validate(['kind' => ['required', Rule::in(Rooms::TYPES)]])['kind'], 'is_active' => $request->boolean('is_active')];
        DB::table('reservations_resources')->where('id', $id)->update($v + ['updated_at' => now()]);
        if ($diff = Audit::diff((array) $old, $v)) {
            Audit::log('reservations_resource', $id, 'updated', $diff);
        }

        return redirect()->route('rooms.show', $id)->with('status', 'Gespeichert.');
    }

    /** Mit Reservationen nur deaktivieren, sonst löschen. */
    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $r = DB::table('reservations_resources')->where('id', $id)->first() ?? abort(404);
        if (DB::table('reservations_reservations')->where('resource_id', $id)->exists()) {
            DB::table('reservations_resources')->where('id', $id)->update(['is_active' => false]);
            Audit::log('reservations_resource', $id, 'archived');

            return redirect()->route(self::route($r->kind))->with('status', "«{$r->name}» hat Reservationen und wurde deaktiviert.");
        }
        DB::table('reservations_resources')->where('id', $id)->delete();
        Rooms::forgetMissing();
        Audit::log('reservations_resource', $id, 'deleted', ['name' => ['from' => $r->name, 'to' => null]]);

        return redirect()->route(self::route($r->kind))->with('status', 'Gelöscht.');
    }

    public function saveGroup(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $name = trim($request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Bitte einen Namen angeben.'])['name']);
        $id = (string) Str::uuid7();
        DB::table('reservations_groups')->insert(['id' => $id, 'name' => $name, 'sort_order' => (int) DB::table('reservations_groups')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('reservations_group', $id, 'created', ['name' => ['from' => null, 'to' => $name]]);

        return back()->with('status', 'Gruppe angelegt.');
    }

    public function deleteGroup(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $g = DB::table('reservations_groups')->where('id', $id)->first() ?? abort(404);
        DB::table('reservations_groups')->where('id', $id)->delete();   // Objekte bleiben, ohne Gruppe
        Audit::log('reservations_group', $id, 'deleted', ['name' => ['from' => $g->name, 'to' => null]]);

        return back()->with('status', 'Gruppe gelöscht.');
    }

    public static function route(string $kind): string
    {
        return $kind === 'room' ? 'admin.resources' : 'admin.material';
    }

    public static function groups(): Collection
    {
        return DB::table('reservations_groups')->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Gruppen und Teams, die verantwortlich sein können: ID → Name mit Pfad. @return array<string, string> */
    public static function teams(): array
    {
        $all = GroupTree::all();

        return $all->filter(fn ($g) => $g->is_active)->mapWithKeys(fn ($g) => [$g->id => implode(' › ', array_column(GroupTree::path($g->id, $all), 1))])->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    /** @return array<string, mixed> */
    private static function values(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190'], 'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'group_id' => ['nullable', 'exists:reservations_groups,id'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:100000'], 'floor' => ['nullable', 'string', 'max:40'], 'sort_order' => ['nullable', 'integer']], ['name.required' => 'Bitte einen Namen angeben.']);

        return ['name' => trim($d['name']), 'color' => strtolower($d['color']), 'group_id' => $d['group_id'] ?? null, 'capacity' => $d['capacity'] ?? null,
            'floor' => trim((string) ($d['floor'] ?? '')) ?: null, 'sort_order' => (int) ($d['sort_order'] ?? 0)];
    }

    /** Verantwortliche aus dem Formular (_owner-fields): immer nötig, eine Person oder eine Gruppe. @return array<string, string|null> */
    public static function owner(Request $request): array
    {
        $person = Rule::exists('people_persons', 'id')->whereNull('deleted_at');
        if ($request->input('owner_type') === 'group') {
            return $request->validate(['group_owner' => ['required', Rule::in(array_keys(self::teams()))]], ['group_owner.*' => 'Bitte die verantwortliche Gruppe auswählen.']) ? ['group_id' => $request->input('group_owner')] : [];
        }
        $d = $request->validate([
            'person_id' => ['required', $person],
            // Name getippt, aber nicht aus der Liste gewählt: nicht stillschweigend weglassen
            'deputy_id' => [$request->filled('deputy_name') ? 'required' : 'nullable', 'different:person_id', $person],
        ], [
            'person_id.*' => 'Bitte eine verantwortliche Person aus der Liste auswählen.', 'deputy_id.required' => 'Bitte die Stellvertretung aus der Liste auswählen oder das Feld leeren.',
            'deputy_id.different' => 'Die Stellvertretung muss eine andere Person sein.', 'deputy_id.*' => 'Bitte die Stellvertretung aus der Liste auswählen.',
        ]);

        return ['person_id' => $d['person_id'], 'deputy_id' => $d['deputy_id'] ?? null];
    }
}
