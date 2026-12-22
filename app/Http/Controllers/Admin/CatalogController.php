<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\ColorTone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Stammdaten für Termine und Reservationen: Termingruppen (events.groups) sowie Räume und Material
 * mit Gruppen (reservations.resources). Löschen nur ohne Verwendung, sonst deaktivieren bzw. entkoppeln.
 */
class CatalogController extends Controller
{
    private const COLOR = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];

    // --- Termingruppen -----------------------------------------------------------------

    public function eventGroups(): View
    {
        \App\Support\AdminAccess::view('events.groups');

        return view('admin.event-groups', ['groups' => DB::table('events_groups as g')
            ->selectRaw('g.*, (select count(*) from events_events e where e.group_id = g.id) as n')->orderBy('sort_order')->orderBy('name')->get()]);
    }

    /** Vorschau: berechnete Anzeigefarben zu einer Grundfarbe. */
    public function eventGroupTones(Request $request): JsonResponse
    {
        \App\Support\AdminAccess::view('events.groups');

        return response()->json(ColorTone::for($request->validate(['color' => self::COLOR])['color']));
    }

    public function saveEventGroup(Request $request): RedirectResponse
    {
        Gate::authorize('events.groups');
        $d = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'max:120'], 'color' => self::COLOR, 'sort_order' => ['nullable', 'integer']], ['name.required' => 'Bitte einen Namen angeben.']);
        $v = ['name' => trim($d['name']), 'color' => strtolower($d['color']), 'publish_default' => $request->boolean('publish_default'), 'has_rota' => $request->boolean('has_rota'), 'sort_order' => (int) ($d['sort_order'] ?? 0), 'updated_at' => now()];
        if (! empty($d['id'])) {
            DB::table('events_groups')->where('id', $d['id'])->update($v);
            Audit::log('events_group', $d['id'], 'updated', ['name' => ['from' => null, 'to' => $v['name']]]);
        } else {
            $id = (string) Str::uuid7();
            DB::table('events_groups')->insert($v + ['id' => $id, 'created_at' => now()]);
            Audit::log('events_group', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);
        }

        return redirect()->route('admin.event-groups')->with('status', 'Termingruppe gespeichert.');
    }

    public function deleteEventGroup(string $id): RedirectResponse
    {
        Gate::authorize('events.groups');
        $g = DB::table('events_groups')->where('id', $id)->first() ?? abort(404);
        DB::table('events_groups')->where('id', $id)->delete(); // Termine behalten ihren Eintrag, nur ohne Gruppe
        Audit::log('events_group', $id, 'deleted', ['name' => ['from' => $g->name, 'to' => null]]);

        return redirect()->route('admin.event-groups')->with('status', 'Termingruppe gelöscht (Termine bleiben ohne Gruppe).');
    }

    // --- Räume & Material --------------------------------------------------------------

    public function resources(): View
    {
        return $this->resourcePage('room');
    }

    public function material(): View
    {
        return $this->resourcePage('material');
    }

    /** Räume und Material haben je eine eigene Seite mit demselben Aufbau. */
    private function resourcePage(string $kind): View
    {
        \App\Support\AdminAccess::view('reservations.resources');

        return view('admin.resources', [
            'kind' => $kind,
            'groups' => DB::table('reservations_groups')->orderBy('sort_order')->orderBy('name')->get(),
            'resources' => DB::table('reservations_resources as r')->leftJoin('reservations_groups as g', 'g.id', '=', 'r.group_id')
                ->selectRaw('r.*, g.name as group_name, (select count(*) from reservations_reservations x where x.resource_id = r.id) as n')
                ->where('r.kind', $kind)->orderBy('g.sort_order')->orderBy('r.sort_order')->orderBy('r.name')->get(),
        ]);
    }

    public function saveResource(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $d = $request->validate(['id' => ['nullable', 'uuid'], 'kind' => ['nullable', 'in:room,material'], 'name' => ['required', 'string', 'max:190'], 'color' => self::COLOR, 'group_id' => ['nullable', 'exists:reservations_groups,id'],
            'capacity' => ['nullable', 'integer', 'min:0'], 'floor' => ['nullable', 'string', 'max:40'], 'description' => ['nullable', 'string', 'max:1000'], 'sort_order' => ['nullable', 'integer']], ['name.required' => 'Bitte einen Namen angeben.']);
        $v = ['name' => trim($d['name']), 'color' => strtolower($d['color']), 'group_id' => $d['group_id'] ?? null, 'capacity' => $d['capacity'] ?? null, 'floor' => trim((string) ($d['floor'] ?? '')) ?: null, 'description' => $d['description'] ?? null,
            'sort_order' => (int) ($d['sort_order'] ?? 0), 'is_active' => $request->boolean('is_active'), 'updated_at' => now()];
        if (! empty($d['kind'])) {
            $v['kind'] = $d['kind'];
        }
        if (! empty($d['id'])) {
            DB::table('reservations_resources')->where('id', $d['id'])->update($v);
            Audit::log('reservations_resource', $d['id'], 'updated', ['name' => ['from' => null, 'to' => $v['name']]]);
        } else {
            $id = (string) Str::uuid7();
            DB::table('reservations_resources')->insert($v + ['id' => $id, 'created_at' => now()]);
            Audit::log('reservations_resource', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);
        }

        return redirect()->route(self::resourceRoute($v['kind'] ?? DB::table('reservations_resources')->where('id', $id ?? $d['id'])->value('kind')))->with('status', 'Gespeichert.');
    }

    /** Mit Reservationen nur deaktivieren, sonst löschen. */
    public function deleteResource(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $r = DB::table('reservations_resources')->where('id', $id)->first() ?? abort(404);
        if (DB::table('reservations_reservations')->where('resource_id', $id)->exists()) {
            DB::table('reservations_resources')->where('id', $id)->update(['is_active' => false]);
            Audit::log('reservations_resource', $id, 'archived');

            return redirect()->route(self::resourceRoute($r->kind))->with('status', "«{$r->name}» hat Reservationen und wurde deaktiviert.");
        }
        DB::table('reservations_resources')->where('id', $id)->delete();
        Audit::log('reservations_resource', $id, 'deleted', ['name' => ['from' => $r->name, 'to' => null]]);

        return redirect()->route(self::resourceRoute($r->kind))->with('status', 'Gelöscht.');
    }

    private static function resourceRoute(?string $kind): string
    {
        return $kind === 'material' ? 'admin.material' : 'admin.resources';
    }

    public function saveResourceGroup(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $d = $request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Bitte einen Namen angeben.']);
        $id = (string) Str::uuid7();
        DB::table('reservations_groups')->insert(['id' => $id, 'name' => trim($d['name']), 'sort_order' => (int) DB::table('reservations_groups')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('reservations_group', $id, 'created', ['name' => ['from' => null, 'to' => trim($d['name'])]]);

        return back(fallback: route('admin.resources'))->with('status', 'Gruppe angelegt.');
    }

    public function deleteResourceGroup(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        DB::table('reservations_groups')->where('id', $id)->delete(); // Objekte bleiben ohne Gruppe
        Audit::log('reservations_group', $id, 'deleted');

        return back(fallback: route('admin.resources'))->with('status', 'Gruppe gelöscht.');
    }
}
