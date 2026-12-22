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
 * Stammdaten für Termine: Termingruppen (events.groups). Löschen nur ohne Verwendung, sonst entkoppeln.
 * Räume und Material: ResourceController.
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
}
