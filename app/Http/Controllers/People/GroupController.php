<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Modules\People\PeopleLists;
use App\Modules\People\GroupTree;
use App\Support\Audit;
use App\Support\GroupAccess;
use App\Support\GroupSettingRequests;
use App\Support\SmallGroupLeaderGroup;
use App\Support\MemberRequests;
use App\Support\RightsGuard;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gruppen wie in kOOL: Hierarchie, Mitglieder mit Rolle (Mitglied/Leiter). Ist «Team» gesetzt, kann die Gruppe einem Dienst im Dienstplan zugeteilt werden.
 * Ansehen: people.read, Ändern: people.groups.
 */
class GroupController extends Controller
{
    private function query(Request $request, string $kind): ListQuery
    {
        $def = PeopleLists::groups($kind);

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    /** Alle Gruppen als Baum (Zeile klappt Untergruppen auf); ?parent=ID zeigt nur den Baum ab dieser Gruppe. */
    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if (! (Gate::allows('people.read') && $user->hasTier('staff'))) {
            abort_unless(GroupAccess::leadsAny($user), 403);

            return redirect()->route('people.groups.mine');   // Leiter ohne Leserecht: nur ihre Gruppen
        }
        if (! \App\Support\Nda::satisfied($user)) {
            return redirect()->route('people.index');
        }
        $all = GroupTree::all();
        $parent = $request->query('parent');
        $current = is_string($parent) && isset($all[$parent]) ? $all[$parent] : null;

        return view('people.groups.tree', [
            'tree' => GroupTree::tree($current?->id, $all), 'current' => $current,
            'path' => $current ? GroupTree::path($current->id, $all) : [], 'total' => $all->count(),
            'memberTotal' => $current ? GroupTree::memberCount($current->id) : null,
        ]);
    }

    /** «Meine Gruppen»: die Gruppen (mit Untergruppen) und Kleingruppen, die der Benutzer leitet. */
    public function mine(Request $request): View
    {
        $u = $request->user();
        $pending = DB::table('people_member_requests')->where('status', 'pending')->selectRaw('target_id, count(*) n')->groupBy('target_id')->pluck('n', 'target_id');
        $groups = DB::table('people_groups as g')->whereIn('g.id', GroupAccess::ledGroups($u) ?: [''])->orderBy('g.name')
            ->get(['g.id', 'g.name', DB::raw('(select count(*) from people_group_members m where m.group_id = g.id) as members')]);
        $small = DB::table('people_small_groups as s')->whereIn('s.id', GroupAccess::ledSmallGroups($u) ?: [''])->orderBy('s.name')
            ->get(['s.id', 's.name', DB::raw('(select count(*) from people_small_group_members m where m.small_group_id = s.id) as members')]);

        return view('people.groups.mine', ['groups' => $groups, 'small' => $small, 'pending' => $pending]);
    }

    /** Teams als Liste (Kleingruppen sind ein eigener Gruppentyp: SmallGroupController). */
    public function kind(Request $request, string $kind): View
    {
        abort_unless($kind === 'teams', 404);
        $list = $this->query($request, $kind);

        return view('people.groups.index', ['list' => $list, 'result' => $list->page(), 'kind' => $kind]);
    }

    public function export(Request $request, string $kind = 'all'): StreamedResponse
    {
        return $this->query($request, $kind)->export((string) $request->query('format', 'xlsx'), 'gruppen'.($kind === 'all' ? '' : '-'.$kind));
    }

    /** Alle Nachfahren einer Gruppe (für den Schutz vor Zyklen und für Dienste). @return list<string> */
    public static function descendants(string $id): array
    {
        $all = DB::table('people_groups')->pluck('parent_id', 'id')->all();
        $out = [];
        $stack = [$id];
        while ($stack) {
            $cur = array_pop($stack);
            foreach ($all as $child => $parent) {
                if ($parent === $cur && ! in_array($child, $out, true)) {
                    $out[] = $child;
                    $stack[] = $child;
                }
            }
        }

        return $out;
    }

    private function form(?object $group): View
    {
        $blocked = $group ? [$group->id, ...self::descendants($group->id)] : [];
        $members = $group ? DB::table('people_group_members as m')->join('people_persons as p', 'p.id', '=', 'm.person_id')->where('m.group_id', $group->id)->whereNull('p.deleted_at')
            ->orderByRaw("case m.role when 'leader' then 0 when 'deputy' then 1 else 2 end")->orderBy('p.last_name')->orderBy('p.first_name')->get(['p.id', 'p.first_name', 'p.last_name', 'm.role']) : collect();
        $children = $group ? DB::table('people_groups')->where('parent_id', $group->id)->orderBy('name')->get(['id', 'name']) : collect();
        $duties = $group ? DB::table('rota_duty_groups as dg')->join('rota_duties as d', 'd.id', '=', 'dg.duty_id')->where('dg.group_id', $group->id)->orderBy('d.name')->get(['d.id', 'd.name']) : collect();

        $manage = $group ? GroupAccess::managesGroup(auth()->user(), $group->id) : true;
        $pending = $group ? DB::table('people_member_requests as r')->join('people_persons as p', 'p.id', '=', 'r.person_id')->where(['r.kind' => 'group', 'r.target_id' => $group->id, 'r.status' => 'pending'])->orderBy('r.created_at')->get(['p.first_name', 'p.last_name']) : collect();
        $hints = $group && ($group->purpose ?? null) === SmallGroupLeaderGroup::PURPOSE && Gate::allows('people.groups') ? SmallGroupLeaderGroup::suggestions($group->id) : null;

        return view('people.groups.form', [
            'manage' => $manage, 'pending' => $pending, 'hints' => $hints, 'changeRequest' => $group ? GroupSettingRequests::pendingFor($group->id) : null,
            'group' => $group, 'members' => $members, 'children' => $children, 'duties' => $duties,
            'parents' => DB::table('people_groups')->whereNotIn('id', $blocked ?: [''])->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('people.groups');

        return $this->form(null);
    }

    public function show(string $id): View
    {
        abort_unless(Gate::allows('people.read') || GroupAccess::leadsGroup(auth()->user(), $id), 403);
        return $this->form(DB::table('people_groups')->where('id', $id)->first() ?? abort(404));
    }

    private function data(Request $request, ?string $id): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'], 'parent_id' => ['nullable', 'exists:people_groups,id'],
        ], ['name.required' => 'Bitte einen Namen eingeben.']);
        if ($id && ! empty($d['parent_id']) && ($d['parent_id'] === $id || in_array($d['parent_id'], self::descendants($id), true))) {
            abort(422, 'Eine Gruppe kann nicht in sich selbst oder in ihre Untergruppe verschoben werden.');
        }

        $out = ['name' => trim($d['name']), 'description' => $d['description'] ?? null, 'parent_id' => $d['parent_id'] ?? null,
            'is_active' => $request->boolean('is_active', true)];

        return $out;   // Rolle, Team und Basisrolle: Seitenleiste «Erweitert» (advanced)
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('people.groups');
        $v = $this->data($request, null);
        // Rolle, Team und Basisrolle nur mit dem Recht der Systemadministration; sonst nach dem Anlegen wünschen
        $adv = Gate::allows('people.groups.roles') ? GroupSettingRequests::normalize($request->boolean('is_role'), $request->boolean('is_team'), $request->input('grants_level')) : GroupSettingRequests::normalize(false, false, null);
        if ($adv['grants_level'] !== null && ! in_array($adv['grants_level'], \App\Support\LevelMatrix::baseRoles(), true)) {
            abort(422, 'Ungültige Basisrolle.');
        }
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id] + $v + $adv + ['sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        if ($adv['is_role']) {
            Audit::log('people_group', $id, 'updated', ['is_role' => ['from' => false, 'to' => true], 'grants_level' => ['from' => null, 'to' => $adv['grants_level']]]);
        }
        Audit::log('people_group', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);

        return redirect()->route('people.groups.show', $id)->with('status', "Gruppe «{$v['name']}» angelegt. Jetzt Mitglieder hinzufügen.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $old = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        $v = $this->data($request, $id);
        RightsGuard::changeGroup($request->user(), $old, $v, fn () => DB::table('people_groups')->where('id', $id)->update($v + ['updated_at' => now()]));
        $diff = [];
        foreach ($v as $k => $new) {
            if ((string) $old->{$k} !== (string) $new) {
                $diff[$k] = ['from' => $old->{$k}, 'to' => $new];
            }
        }
        if ($diff) {
            Audit::log('people_group', $id, 'updated', $diff);
        }
        if (isset($diff['name']) || isset($diff['parent_id'])) {
            \App\Support\LevelRules::syncAll();   // Regeln sprechen Gruppen über Namen und Baum an
        } elseif (isset($diff['is_active'])) {
            \App\Support\AccessLevel::reapplyGroup($id);   // Mitglieder erhalten bzw. verlieren die Rolle sofort
        }

        return back()->with('status', 'Gruppe gespeichert.');
    }

    /** «Erweitert»: mit dem Recht der Systemadministration sofort ändern, als Angestellter einen Änderungswunsch stellen. */
    public function advanced(Request $request, string $id): RedirectResponse
    {
        $canSet = Gate::allows('people.groups.roles');
        abort_unless($canSet || Gate::allows('people.groups'), 403);
        $group = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        $lv = $request->validate(['grants_level' => ['nullable', 'in:'.implode(',', \App\Support\LevelMatrix::baseRoles())]])['grants_level'] ?? null;
        $new = GroupSettingRequests::normalize($request->boolean('is_role'), $request->boolean('is_team'), $lv);
        if ($canSet) {
            return back()->with('status', GroupSettingRequests::apply($group, $new) ? 'Gespeichert.' : 'Es ist nichts anders als heute.');
        }

        return back()->with('status', GroupSettingRequests::propose($group, $new, $request->user()));
    }

    /** Offene Änderungswünsche (Systemadministration). */
    public function changes(): View
    {
        Gate::authorize('people.groups.roles');
        $rows = DB::table('people_group_change_requests as r')->join('people_groups as g', 'g.id', '=', 'r.group_id')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')
            ->where('r.status', 'pending')->orderBy('r.created_at')->get(['r.id', 'r.group_id', 'r.changes', 'r.created_at', 'g.name', 'g.is_role', 'g.is_team', 'g.grants_level', 'u.name as by']);

        return view('people.groups.changes', ['rows' => $rows]);
    }

    public function approveChange(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups.roles');

        return back()->with('status', GroupSettingRequests::approve($id, $request->user()) ? 'Änderung freigegeben.' : 'Der Wunsch ist schon entschieden.');
    }

    public function rejectChange(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('people.groups.roles');

        return back()->with('status', GroupSettingRequests::reject($id, $request->user()) ? 'Änderung abgelehnt.' : 'Der Wunsch ist schon entschieden.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('people.groups');
        $g = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        abort_if(DB::table('rota_duty_groups')->where('group_id', $id)->exists(), 422, 'Die Gruppe ist noch einem Dienst zugeteilt.');
        $members = DB::table('people_group_members')->where('group_id', $id)->pluck('person_id')->all();
        DB::table('people_groups')->where('id', $id)->delete();
        \App\Modules\Access\AccessGroups::forgetGroup($id);
        \App\Support\LevelRules::syncAll();   // Mitglieder und der Baum darunter ändern sich
        Audit::log('people_group', $id, 'deleted', ['name' => ['from' => $g->name, 'to' => null]]);

        return redirect()->route('people.groups')->with('status', "Gruppe «{$g->name}» gelöscht (Untergruppen sind jetzt oberste Gruppen).");
    }

    public function emails(Request $request, string $id): \Illuminate\Http\JsonResponse
    {
        DB::table('people_groups')->where('id', $id)->exists() || abort(404);

        return \App\Support\GroupEmails::response('people_group_members', 'group_id', $id, GroupAccess::managesGroup($request->user(), $id));
    }

    public function addMember(Request $request, string $id): RedirectResponse
    {
        abort_unless(GroupAccess::managesGroup($request->user(), $id), 403);
        $g = DB::table('people_groups')->where('id', $id)->first() ?? abort(404);
        $d = $request->validate(['person_id' => ['required', 'exists:people_persons,id'], 'role' => ['nullable', 'in:member,leader,deputy']], ['person_id.required' => 'Bitte eine Person aus der Suche wählen.']);
        if (! Gate::allows('people.groups')) {
            return back()->with('status', MemberRequests::propose('group', $id, $d['person_id'], $request->user()));   // Leitung: Vorschlag, das Sekretariat bestätigt
        }
        if (RightsGuard::blocksMember($request->user(), $id, $d['person_id'], $d['role'] ?? 'member')) {   // Gruppe verleiht Rechte: die Systemadministration bestätigt
            $message = MemberRequests::propose('group', $id, $d['person_id'], $request->user(), needsRoles: true);

            return back()->with('status', $message);
        }
        DB::table('people_group_members')->updateOrInsert(['group_id' => $id, 'person_id' => $d['person_id']], ['role' => $d['role'] ?? 'member', 'updated_at' => now(), 'created_at' => now()]);
        Audit::log('people_group', $id, 'member_added', ['person' => ['from' => null, 'to' => $d['person_id']]]);
        \App\Support\LevelRules::sync($d['person_id']);   // Regeln und Rollen-Gruppen: Stufe nachrechnen

        return back()->with('status', "Person zur Gruppe «{$g->name}» hinzugefügt.");
    }

    public function setRole(Request $request, string $id, string $person): RedirectResponse
    {
        abort_unless(GroupAccess::managesGroup($request->user(), $id), 403);
        $role = $request->validate(['role' => ['required', 'in:member,leader,deputy']])['role'];
        if (! Gate::allows('people.groups')) {   // Leitung: nur Mitglied ↔ Stellvertreter, die Leiter selbst bestimmt das Sekretariat
            abort_unless($role !== 'leader' && DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->value('role') !== 'leader', 403);
        }
        abort_if(RightsGuard::raisesLevel($request->user(), $id, $person, $role), 403, 'Diese Funktion gibt der Person mehr Rechte, als du selbst hast. Bitte wende dich an die Systemadministration.');
        DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->update(['role' => $role, 'updated_at' => now()]);
        \App\Support\LevelRules::sync($person);   // Leiter/Stellvertreter wirken auf die Regel «Leiter»

        return back();
    }

    public function removeMember(string $id, string $person): RedirectResponse
    {
        abort_unless(GroupAccess::managesGroup(auth()->user(), $id), 403);
        abort_if(! Gate::allows('people.groups') && DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->value('role') === 'leader', 403);
        DB::table('people_group_members')->where(['group_id' => $id, 'person_id' => $person])->delete();
        Audit::log('people_group', $id, 'member_removed', ['person' => ['from' => $person, 'to' => null]]);
        \App\Support\LevelRules::sync($person);   // fällt eine Rolle weg, gilt die nächsttiefere zutreffende

        return back()->with('status', 'Person aus der Gruppe entfernt.');
    }

    /** Personensuche für die Auswahlfelder (Name tippen → Treffer). */
    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.ListQuery::likeEscape($q).'%';
        $rows = DB::table('people_persons as p')->leftJoin('people_households as h', 'h.id', '=', 'p.household_id')
            ->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')
            ->where(fn ($w) => $w->whereRaw("concat(p.first_name, ' ', p.last_name) like ?", [$like])->orWhereRaw("concat(p.last_name, ' ', p.first_name) like ?", [$like]))
            ->orderBy('p.last_name')->orderBy('p.first_name')->limit(12)->get(['p.id', 'p.first_name', 'p.last_name', 'h.name as hh']);

        return response()->json($rows->map(fn ($r) => ['id' => $r->id, 'name' => $n = trim("{$r->first_name} {$r->last_name}"), 'hint' => $r->hh, 'avatar' => (string) \App\Support\Avatar::forPerson($r->id, $n, 24)])->all());
    }
}
