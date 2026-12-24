<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Administration → Rollen & Rechte (wie core/admin/roles.ts): Rollen mit Rechten und Plattform-Gruppen. */
class RoleController extends Controller
{
    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.roles');
        $themes = \App\Support\LevelMatrix::catalog();
        $perms = DB::table('core_role_permissions')->get()->groupBy('role_id');
        $groups = DB::table('core_group_roles')->get()->groupBy('role_id');
        $members = DB::table('core_user_roles')->selectRaw('role_id, count(*) n')->groupBy('role_id')->pluck('n', 'role_id');

        return view('admin.roles', [
            'roles' => DB::table('core_roles')->orderBy('name')->get()->map(fn ($r) => (object) [
                ...(array) $r,
                'keys' => ($perms[$r->id] ?? collect())->pluck('permission_key')->all(),
                'groups' => ($groups[$r->id] ?? collect())->pluck('platform_group')->all(),
                'members' => (int) ($members[$r->id] ?? 0),
            ]),
            'isAdmin' => request()->user()->tier === 'admin',
            'tab' => in_array(request()->query('tab'), ['special', 'roles'], true) ? request()->query('tab') : 'standard',
            'themes' => $themes,
            'rights' => array_map(fn ($t) => ['rows' => array_values(array_filter($t['rows'], fn ($r) => $r['kind'] === 'right'))] + $t, $themes),
            'lowest' => \App\Support\LevelMatrix::lowest(),
            'levels' => \App\Support\LevelMatrix::levels(),
            'rules' => \App\Support\LevelRules::all(),
            'groupNames' => DB::table('people_groups')->orderBy('name')->distinct()->pluck('name'),
            'roleGroups' => \App\Support\LevelMatrix::roleGroups(),
            'otherGroups' => DB::table('people_groups')->where('is_role', false)->orderBy('name')->get(['id', 'name', 'is_team']),
            'kept' => \App\Support\RoleRightsKeeper::kept(),
            'allGroups' => DB::table('people_groups')->orderBy('name')->get(['id', 'name', 'is_team']),
        ]);
    }

    /** Master-Matrix der Standardrollen speichern: nur Administratoren. Änderungen je Stufe kommen ins Protokoll. */
    public function matrix(Request $request): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403, 'Die Matrix darf nur ein Administrator ändern.');
        $selected = (array) $request->input('grant', []);
        $changes = \App\Support\LevelMatrix::save(array_map(fn ($keys) => array_map('strval', (array) $keys), $selected));
        foreach ($changes as $level => $diff) {
            Audit::log('core_level_matrix', $level, 'updated', ['added' => ['from' => null, 'to' => $diff['added']], 'removed' => ['from' => null, 'to' => $diff['removed']]]);
        }

        return redirect()->to(route('admin.roles').'#matrix')->with('status', $changes ? 'Matrix gespeichert ('.count($changes).' Stufe(n) geändert).' : 'Keine Änderungen.');
    }

    /** Regel einer Standardrolle speichern (Dialog an der Spaltenüberschrift): nur Administratoren. Danach werden alle Personen neu berechnet. */
    public function rule(Request $request, string $level): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403, 'Die Regeln darf nur ein Administrator ändern.');
        abort_unless(isset(\App\Support\LevelRules::defaults()[$level]), 404);
        $d = $request->validate(['match' => ['required', 'in:any,all'], 'conditions' => ['array', 'max:30']]);
        $r = \App\Support\LevelRules::save($level, $d['match'], $d['conditions'] ?? []);
        if ($r['from'] !== $r['to']) {
            Audit::log('core_level_rule', $level, 'updated', ['rule' => ['from' => json_encode($r['from']), 'to' => json_encode($r['to'])]]);
        }

        return redirect()->to(route('admin.roles').'#matrix')->with('status', 'Regel für «'.__("tier.level.$level").'» gespeichert, die Rollen aller Personen sind neu berechnet.');
    }

    /** Gruppe/Team als Rolle markieren (erscheint unter Spezialrechte). */
    public function specialAdd(Request $request): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403);
        $id = $request->validate(['group_id' => ['required', 'exists:people_groups,id']], ['group_id.required' => 'Bitte eine Gruppe wählen.'])['group_id'];
        DB::table('people_groups')->where('id', $id)->update(['is_role' => true, 'updated_at' => now()]);
        Audit::log('people_group', $id, 'updated', ['is_role' => ['from' => false, 'to' => true]]);

        return redirect()->to(route('admin.roles', ['tab' => 'special']).'#g-'.$id)->with('status', 'Gruppe ist jetzt eine Rolle. Wähle ihre Basisrolle und die Zusatzrechte.');
    }

    /** Basisrolle und Zusatzrechte einer Rollen-Gruppe speichern. */
    public function specialSave(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403);
        abort_unless(DB::table('people_groups')->where(['id' => $id, 'is_role' => true])->exists(), 404);
        $d = $request->validate(['base' => ['nullable', 'string'], 'keys' => ['array'], 'keys.*' => ['string']]);
        $r = \App\Support\LevelMatrix::saveGroup($id, $d['base'] ?? null, $d['keys'] ?? []);
        $diff = ['added' => ['from' => null, 'to' => $r['added']], 'removed' => ['from' => null, 'to' => $r['removed']]];
        if ($r['base']['from'] !== $r['base']['to']) {
            $diff['grants_level'] = $r['base'];
        }
        if ($r['added'] || $r['removed'] || isset($diff['grants_level'])) {
            Audit::log('people_group', $id, 'rights_updated', $diff);
        }

        return redirect()->to(route('admin.roles', ['tab' => 'special']).'#g-'.$id)->with('status', 'Spezialrechte gespeichert.');
    }

    /** Gruppe ist keine Rolle mehr: Basisrolle und Zusatzrechte entfallen. */
    public function specialRemove(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403);
        DB::table('people_group_grants')->where('group_id', $id)->delete();
        DB::table('people_groups')->where('id', $id)->update(['is_role' => false, 'grants_level' => null, 'updated_at' => now()]);
        Audit::log('people_group', $id, 'updated', ['is_role' => ['from' => true, 'to' => false]]);
        \App\Support\AccessLevel::reapplyGroup($id);
        Permissions::flush();

        return redirect()->to(route('admin.roles', ['tab' => 'special']))->with('status', 'Die Gruppe ist keine Rolle mehr.');
    }
    /** Spezialrechte, die nach einer Migration keine Gruppe mehr hatten, von Hand einer Gruppe zuweisen. */
    public function keptAssign(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403);
        $gid = $request->validate(['group_id' => ['required', 'exists:people_groups,id']], ['group_id.required' => 'Bitte eine Gruppe wählen.'])['group_id'];
        $k = DB::table('people_role_rights_kept')->where('id', $id)->first() ?? abort(404);
        \App\Support\RoleRightsKeeper::assign($id, $gid);
        Audit::log('people_group', $gid, 'rights_updated', ['restored_from' => ['from' => $k->group_name, 'to' => null]]);

        return redirect()->to(route('admin.roles', ['tab' => 'special']).'#g-'.$gid)->with('status', 'Spezialrechte von «'.$k->group_name.'» zugewiesen.');
    }

    /** Nicht zugeordnete Spezialrechte verwerfen. */
    public function keptDiscard(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_unless($request->user()->tier === 'admin', 403);
        $k = DB::table('people_role_rights_kept')->where('id', $id)->first() ?? abort(404);
        DB::table('people_role_rights_kept')->where('id', $id)->delete();
        Audit::log('people_role_rights_kept', (string) $id, 'deleted', ['group_name' => ['from' => $k->group_name, 'to' => null]]);

        return redirect()->to(route('admin.roles', ['tab' => 'special']))->with('status', 'Spezialrechte von «'.$k->group_name.'» verworfen.');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->save($request, $id);
    }

    private function save(Request $request, ?string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        abort_if($id && ! DB::table('core_roles')->where('id', $id)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::unique('core_roles', 'name')->ignore($id)],
            'description' => ['nullable', 'string', 'max:300'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(config('permissions')))],
            'platform_groups' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Bitte einen Namen eingeben.',
            'name.min' => 'Der Name braucht mindestens 2 Zeichen.',
            'name.unique' => 'Eine Spezialrolle mit diesem Namen gibt es schon.',
        ]);
        $keys = array_values(array_unique($data['permissions'] ?? []));
        // Sensible Rechte darf nur ein Administrator neu vergeben (bestehende bleiben beim Bearbeiten erhalten)
        $existing = $id ? DB::table('core_role_permissions')->where('role_id', $id)->pluck('permission_key')->all() : [];
        foreach ($keys as $k) {
            abort_if((config('permissions')[$k]['sensitive'] ?? false) && $request->user()->tier !== 'admin' && ! in_array($k, $existing, true),
                403, "Recht {$k} darf nur ein Administrator vergeben.");
        }
        $groups = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($data['platform_groups'] ?? ''))))));
        // Niemand vergibt mehr Rechte, als er selbst hat: neue Rechte muss man selbst haben, und an eine neue SSO-Gruppe geht die Rolle nur, wenn man alle ihre Rechte hat
        $oldGroups = $id ? DB::table('core_group_roles')->where('role_id', $id)->pluck('platform_group')->all() : [];
        abort_unless(\App\Support\RightsGuard::holdsAll($request->user(), array_diff($keys, $existing))
            && (! array_diff($groups, $oldGroups) || \App\Support\RightsGuard::holdsAll($request->user(), $keys)), 403, 'Du kannst nur Rechte vergeben, die du selbst hast.');

        $roleId = DB::transaction(function () use ($id, $data, $keys, $groups) {
            $rid = $id ?? (string) Str::uuid7();
            $values = ['name' => trim($data['name']), 'description' => $data['description'] ?? null, 'updated_at' => now()];
            $id ? DB::table('core_roles')->where('id', $rid)->update($values) : DB::table('core_roles')->insert($values + ['id' => $rid, 'created_at' => now()]);
            $before = DB::table('core_role_permissions')->where('role_id', $rid)->pluck('permission_key')->sort()->values()->all();
            DB::table('core_role_permissions')->where('role_id', $rid)->delete();
            DB::table('core_group_roles')->where('role_id', $rid)->delete();
            foreach ($keys as $k) {
                DB::table('core_role_permissions')->insert(['role_id' => $rid, 'permission_key' => $k]);
            }
            foreach ($groups as $g) {
                DB::table('core_group_roles')->insert(['role_id' => $rid, 'platform_group' => $g]);
            }
            sort($keys);
            Audit::log('core_role', $rid, $id ? 'updated' : 'created', [
                'name' => ['from' => null, 'to' => $values['name']],
                'permissions' => ['from' => $before, 'to' => $keys],
                'platformGroups' => ['from' => null, 'to' => $groups],
            ]);

            return $rid;
        });
        Permissions::flush();

        return redirect()->to(route('admin.roles', ['tab' => 'roles']).'#role-'.$roleId)->with('status', 'Rolle gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        $role = DB::table('core_roles')->where('id', $id)->first();
        abort_if(! $role, 404);
        abort_if($role->system, 422, 'Systemrollen können nicht gelöscht werden.');
        DB::table('core_roles')->where('id', $id)->delete();
        Audit::log('core_role', $id, 'deleted', ['name' => ['from' => $role->name, 'to' => null]]);
        Permissions::flush();

        return redirect()->route('admin.roles', ['tab' => 'roles'])->with('status', 'Rolle gelöscht.');
    }
}
