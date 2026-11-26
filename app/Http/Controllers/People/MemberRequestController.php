<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Support\MemberRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Aufnahme-Vorschläge der Gruppenleitungen: das Sekretariat (Recht people.groups.approve) bestätigt oder lehnt ab. */
class MemberRequestController extends Controller
{
    public function index(): View
    {
        Gate::authorize('people.groups.approve');
        $rows = DB::table('people_member_requests as r')->join('people_persons as p', 'p.id', '=', 'r.person_id')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')
            ->leftJoin('people_groups as g', fn ($j) => $j->on('g.id', '=', 'r.target_id')->where('r.kind', 'group'))
            ->leftJoin('people_small_groups as s', fn ($j) => $j->on('s.id', '=', 'r.target_id')->where('r.kind', 'small'))
            ->where('r.status', 'pending')->orderBy('r.created_at')
            ->get(['r.id', 'r.kind', 'r.target_id', 'r.person_id', 'r.created_at', 'p.first_name', 'p.last_name', 'u.name as by', DB::raw('coalesce(g.name, s.name) as target')]);

        return view('people.groups.requests', ['rows' => $rows]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups.approve');

        return back()->with('status', MemberRequests::approve($id, $request->user()) ? 'Aufnahme bestätigt.' : 'Der Vorschlag ist schon entschieden.');
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups.approve');

        return back()->with('status', MemberRequests::reject($id, $request->user()) ? 'Aufnahme abgelehnt.' : 'Der Vorschlag ist schon entschieden.');
    }
}
