<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Lists\ViewStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Systemadministration → Ansichten (admin.views): vorgeschlagene Ansichten bewilligen oder ablehnen,
 * bewilligte Ansichten zurücknehmen (bleiben privat beim Besitzer) oder löschen.
 */
class ViewAdminController extends Controller
{
    private function row(string $id): object
    {
        return DB::table('core_views')->where('id', $id)->first() ?? abort(404);
    }

    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.views');
        $rows = DB::table('core_views as v')->join('users as u', 'u.id', '=', 'v.owner_id')
            ->where(fn ($w) => $w->where('v.share_status', 'pending')->orWhere(fn ($x) => $x->where('v.share_status', 'approved')->whereNotNull('v.proposed_state')))
            ->orderBy('v.updated_at')->get(['v.*', 'u.name as owner_name']);
        $shared = DB::table('core_views as v')->join('users as u', 'u.id', '=', 'v.owner_id')->where('v.share_status', 'approved')->orderBy('v.list')->orderByRaw('lower(v.name)')->get(['v.*', 'u.name as owner_name']);

        return view('admin.views', ['pending' => $rows, 'shared' => $shared, 'lists' => config('lists')]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.views');
        $v = $this->row($id);
        abort_unless($v->share_status === 'pending' || $v->proposed_state, 422);
        ViewStore::approve($v, $request->user());

        return back()->with('status', "«{$v->name}» ist jetzt für alle sichtbar.");
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.views');
        $v = $this->row($id);
        $reason = trim((string) $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason']) ?: null;
        ViewStore::reject($v, $request->user(), $reason);

        return back()->with('status', "«{$v->name}» abgelehnt.");
    }

    /** Bewilligung zurücknehmen: die Ansicht bleibt privat beim Besitzer. */
    public function unpublish(string $id): RedirectResponse
    {
        Gate::authorize('admin.views');
        $v = $this->row($id);
        DB::table('core_views')->where('id', $id)->update(['share_status' => 'none', 'proposed_state' => null, 'updated_at' => now()]);
        Audit::log('core_view', $id, 'archived', ['name' => ['from' => $v->name, 'to' => null]]);

        return back()->with('status', "«{$v->name}» ist nicht mehr für alle sichtbar (bleibt beim Besitzer).");
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('admin.views');
        ViewStore::delete($this->row($id));

        return back()->with('status', 'Ansicht gelöscht.');
    }
}
