<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Support\PersonChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Änderungswünsche von Personen an ihren Daten: Angestellte (Recht people.changes.approve) übernehmen oder lehnen ab. */
class PersonChangeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('people.changes.approve');
        $rows = DB::table('people_change_requests as r')->join('people_persons as p', 'p.id', '=', 'r.person_id')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')
            ->where('r.status', 'pending')->orderBy('r.created_at')->get(['r.id', 'r.person_id', 'r.changes', 'r.created_at', 'p.first_name', 'p.last_name', 'u.name as by']);
        foreach ($rows as $r) {
            $r->changes = json_decode($r->changes, true) ?: [];
            $r->current = PersonChanges::current($r->person_id);
        }

        return view('people.changes', ['rows' => $rows]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.changes.approve');

        return back()->with('status', PersonChanges::approve($id, $request->user()) ? 'Änderung übernommen.' : 'Der Antrag ist schon entschieden.');
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.changes.approve');

        return back()->with('status', PersonChanges::reject($id, $request->user()) ? 'Änderung abgelehnt.' : 'Der Antrag ist schon entschieden.');
    }
}
