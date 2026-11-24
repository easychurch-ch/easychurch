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
        Gate::authorize('admin.roles');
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
            'defs' => collect(config('permissions'))->map(fn ($d, $k) => ['key' => $k] + $d)->groupBy('module'),
            'isAdmin' => request()->user()->tier === 'admin',
            'matrix' => \App\Support\LevelMatrix::catalog(),
            'grants' => \App\Support\LevelMatrix::grants(),
            'levels' => \App\Support\LevelMatrix::levels(),
            'levelGroups' => \App\Support\LevelMatrix::groupsByLevel(),
        ]);
    }

    /** Master-Matrix speichern: nur Administratoren. Änderungen je Stufe kommen ins Protokoll. */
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
        ]);
        $keys = array_values(array_unique($data['permissions'] ?? []));
        // Sensible Rechte darf nur ein Administrator neu vergeben (bestehende bleiben beim Bearbeiten erhalten)
        $existing = $id ? DB::table('core_role_permissions')->where('role_id', $id)->pluck('permission_key')->all() : [];
        foreach ($keys as $k) {
            abort_if((config('permissions')[$k]['sensitive'] ?? false) && $request->user()->tier !== 'admin' && ! in_array($k, $existing, true),
                403, "Recht {$k} darf nur ein Administrator vergeben.");
        }
        $groups = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($data['platform_groups'] ?? ''))))));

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

        return redirect()->to(route('admin.roles').'#role-'.$roleId)->with('status', 'Rolle gespeichert.');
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

        return redirect()->route('admin.roles')->with('status', 'Rolle gelöscht.');
    }
}
