<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\People\GroupTree;
use App\Modules\Reservations\ReservationsLists;
use App\Modules\Reservations\RoomIcon;
use App\Modules\Reservations\Rooms;
use App\Modules\Reservations\Units;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Verwaltung von Räumen (admin.resources: reservations_rooms, auch nicht buchbare) und Material (admin.material): Kacheln, Liste, Erfassen, Stammdaten.
 * Die Art steht als Vorgabe «kind» an der Route. Einzelheiten stehen auf der Raumseite (RoomController), Buchungseinheiten in UnitController.
 */
class ResourceController extends Controller
{
    /** Kacheln: Räume nach Stockwerk, Material nach Gruppe. */
    public function index(string $kind): View
    {
        $edit = AdminAccess::view('reservations.resources', self::route($kind));
        if ($kind === 'room') {
            $units = Units::ofRooms();
            $items = Rooms::all()->each(function ($r) use ($units) {
                $r->units = $units[$r->id] ?? collect();
                $r->color = $r->units->first()->color ?? Rooms::NEUTRAL;
                $r->is_active = true;
            });
        } else {
            $items = DB::table('reservations_resources as r')->leftJoin('reservations_groups as g', 'g.id', '=', 'r.group_id')->where('r.kind', $kind)
                ->orderBy('g.sort_order')->orderBy('g.name')->orderBy('r.sort_order')->orderBy('r.name')->get(['r.*', 'g.name as group_name']);
        }

        return view('admin.resources', [
            'kind' => $kind, 'canEdit' => $edit, 'items' => $items, 'owners' => Rooms::owners(), 'groups' => self::groups(),
            'icons' => $kind === 'room' ? RoomIcon::for($items->pluck('id')) : [],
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
        $owner = self::owner($request);
        $id = (string) Str::uuid7();
        $v = $kind === 'room' ? self::roomValues($request) : self::values($request);
        DB::transaction(function () use ($request, $kind, $v, $id, $owner) {
            $stamps = ['id' => $id, 'created_at' => now(), 'updated_at' => now()];
            if ($kind === 'room') {
                DB::table('reservations_rooms')->insert($v + $stamps);
                Audit::log('reservations_room', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);
            }
            if ($kind === 'material' || $request->boolean('bookable')) {   // buchbarer Raum: gleich mit eigener Buchungseinheit
                DB::table('reservations_resources')->insert(($kind === 'room' ? ['name' => $v['name'], 'color' => '#3281be', 'sort_order' => 0] : $v) + ['kind' => $kind, 'is_active' => true] + $stamps);
                Audit::log('reservations_resource', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);
                if ($kind === 'room') {
                    Units::setRooms($id, [$id]);
                }
            }
            Rooms::setOwner($id, $owner);
        });

        return redirect()->route('rooms.show', $id)->with('status', "«{$v['name']}» angelegt. Hier kannst du ".($kind === 'room' ? 'Raumordnung und Pläne' : 'Anleitung und Fotos').' hinterlegen.');
    }

    /** Pläne (PDF, Bild) und Symbole (SVG) vieler Räume auf einmal: Die Raumnummer am Anfang des Dateinamens bestimmt den Raum. */
    public function plans(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $request->validate(['files' => ['required', 'array', 'min:1'], 'files.*' => ['file', 'max:'.(Rooms::MAX_MB * 1024)]],
            ['files.required' => 'Bitte Dateien auswählen.', 'files.*' => 'Eine Datei ist zu gross (höchstens '.Rooms::MAX_MB.' MB).']);
        $rooms = Rooms::all()->groupBy(fn ($r) => RoomIcon::number($r->name) ?? '');
        $done = 0;
        $bad = [];
        foreach ($request->file('files') as $file) {
            $name = $file->getClientOriginalName();
            $number = RoomIcon::number($name);
            $match = $number === null ? collect() : ($rooms[$number] ?? collect());
            if ($match->count() !== 1) {
                $bad[] = $name.($match->isEmpty() ? ' (kein Raum mit dieser Nummer)' : ' (mehrere Räume mit dieser Nummer)');
            } elseif (strtolower($file->getClientOriginalExtension()) === 'svg' ? RoomIcon::store($match[0]->id, $file, $request->user()) : self::plan($match[0]->id, $file, $request)) {
                $done++;
            } else {
                $bad[] = $name.' (nicht lesbar)';
            }
        }
        $back = redirect()->route('admin.resources');
        $back = $done ? $back->with('status', $done === 1 ? '1 Datei zugeordnet.' : "{$done} Dateien zugeordnet.") : $back;

        return $bad ? $back->withErrors(['files' => 'Nicht zugeordnet: '.implode(', ', $bad)]) : $back;
    }

    /** Plan hinterlegen; ein bisheriger mit gleichem Titel wird ersetzt. */
    private static function plan(string $id, UploadedFile $file, Request $request): bool
    {
        $title = mb_substr(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 0, 160);

        return DB::transaction(function () use ($id, $file, $title, $request) {
            $old = DB::table('reservations_resource_files')->where('resource_id', $id)->where('kind', 'plan')->where('title', $title)->pluck('id');
            $ok = Rooms::addFile($id, 'plan', $file, $title, $request->user());
            if ($ok) {
                DB::table('reservations_resource_files')->whereIn('id', $old)->delete();
            }

            return $ok;
        });
    }

    /** Stammdaten. Beim Material lässt sich die Art ändern: Es wird dann eine Buchungseinheit mit einem Raum. */
    public function update(Request $request, string $id, string $kind): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $old = self::find($kind, $id);
        if ($kind === 'room') {
            $v = self::roomValues($request) + ['name_from' => null];
            DB::table('reservations_rooms')->where('id', $id)->update($v + ['updated_at' => now()]);
            Units::syncFloor(DB::table('reservations_resource_rooms')->where('room_id', $id)->pluck('resource_id')->all());
            unset($v['name_from']);
        } else {
            $v = self::values($request) + ['is_active' => $request->boolean('is_active')];
            DB::transaction(function () use ($request, $v, $id) {
                DB::table('reservations_resources')->where('id', $id)->update($v + ['updated_at' => now()]);
                if ($request->input('kind') === 'room') {
                    Units::toRoom($id);
                }
            });
        }
        if ($diff = Audit::diff((array) $old, $v)) {
            Audit::log($kind === 'room' ? 'reservations_room' : 'reservations_resource', $id, 'updated', $diff);
        }

        return redirect()->route('rooms.show', $id)->with('status', 'Gespeichert.');
    }

    /** Raum: nur, wenn er in keiner aktiven Buchungseinheit steckt. Material: mit Reservationen nur deaktivieren, sonst löschen. */
    public function destroy(string $id, string $kind): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $r = self::find($kind, $id);
        if ($kind === 'room') {
            if ($unit = (Units::ofRooms()[$id] ?? collect())->firstWhere('is_active', 1)) {
                return back()->with('error', "«{$r->name}» gehört zur Buchungseinheit «{$unit->name}». Nimm den Raum zuerst dort heraus oder lösche die Buchungseinheit.");
            }
            DB::table('reservations_rooms')->where('id', $id)->delete();
            Rooms::forgetMissing();
            Audit::log('reservations_room', $id, 'deleted', ['name' => ['from' => $r->name, 'to' => null]]);

            return redirect()->route(self::route($kind))->with('status', 'Gelöscht.');
        }

        return redirect()->route(self::route($kind))->with('status', self::remove($r));
    }

    /** Buchungseinheit oder Material löschen; mit Reservationen nur deaktivieren. @return string Meldung */
    public static function remove(object $r): string
    {
        if (DB::table('reservations_reservations')->where('resource_id', $r->id)->exists()) {
            DB::table('reservations_resources')->where('id', $r->id)->update(['is_active' => false]);
            Audit::log('reservations_resource', $r->id, 'archived');

            return "«{$r->name}» hat Reservationen und wurde deaktiviert.";
        }
        DB::table('reservations_resources')->where('id', $r->id)->delete();
        Rooms::forgetMissing();
        Audit::log('reservations_resource', $r->id, 'deleted', ['name' => ['from' => $r->name, 'to' => null]]);

        return 'Gelöscht.';
    }

    private static function find(string $kind, string $id): object
    {
        return ($kind === 'room' ? DB::table('reservations_rooms') : DB::table('reservations_resources')->where('kind', 'material'))->where('id', $id)->first() ?? abort(404);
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

    /** Name, Farbe, Gruppe und Reihenfolge von Material und Buchungseinheiten. @return array<string, mixed> */
    public static function values(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190'], 'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'group_id' => ['nullable', 'exists:reservations_groups,id'],
            'sort_order' => ['nullable', 'integer']], ['name.required' => 'Bitte einen Namen angeben.']);

        return ['name' => trim($d['name']), 'color' => strtolower($d['color']), 'group_id' => $d['group_id'] ?? null, 'sort_order' => (int) ($d['sort_order'] ?? 0)];
    }

    /** @return array<string, mixed> */
    private static function roomValues(Request $request): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190'], 'floor' => ['nullable', 'string', 'max:40'], 'capacity' => ['nullable', 'integer', 'min:0', 'max:100000']], ['name.required' => 'Bitte einen Namen angeben.']);

        return ['name' => trim($d['name']), 'floor' => trim((string) ($d['floor'] ?? '')) ?: null, 'capacity' => $d['capacity'] ?? null];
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
