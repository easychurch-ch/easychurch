<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rechteprüfung: Stufe admin hat alles, sonst Rechte aus direkt zugeordneten Rollen und aus Rollen
 * der Plattform-Gruppen. Optional auf ein Objekt eingeschränkt (Scope, z. B. ein Kalender).
 * In Blade und Routen über Gates: @can('people.read'), ->middleware('can:people.write').
 */
class Permissions
{
    /** @var array<int, list<array{key: string, scope_type: ?string, scope_id: ?string}>> pro Request */
    private static array $cache = [];

    public static function can(?User $user, string $key, ?string $scopeType = null, ?string $scopeId = null): bool
    {
        if (! $user || $user->locked_at) {
            return false;
        }
        foreach (self::grants($user) as $g) {
            if ($g['key'] !== '*' && $g['key'] !== $key) {
                continue;
            }
            if ($g['scope_type'] === null) {
                return true;
            }
            if ($scopeType !== null && $g['scope_type'] === $scopeType && $g['scope_id'] === $scopeId) {
                return true;
            }
        }

        return FieldAccess::legacy($user, $key);
    }

    /** @return list<array{key: string, scope_type: ?string, scope_id: ?string}> */
    public static function grants(User $user): array
    {
        $id = (int) $user->id;
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }
        if ($user->tier === 'admin') {
            return self::$cache[$id] = [['key' => '*', 'scope_type' => null, 'scope_id' => null]];
        }
        $groups = (array) ($user->platform_groups ?? []);
        $roleIds = DB::table('core_user_roles')->where('user_id', $id)->pluck('role_id')
            ->merge($groups ? DB::table('core_group_roles')->whereIn('platform_group', $groups)->pluck('role_id') : [])
            ->unique()->values()->all();

        $fromRoles = $roleIds === [] ? [] : DB::table('core_role_permissions')
            ->whereIn('role_id', $roleIds)
            ->get(['permission_key as key', 'scope_type', 'scope_id'])
            ->map(fn ($r) => (array) $r)->all();
        // Rechte, Menüpunkte und Felder der Freischaltstufe (Matrix unter Rollen & Rechte)
        $held = array_unique(array_merge([$user->level ?? 'visitor'], AccessLevel::held($id)));   // Rollen addieren sich
        $fromLevel = DB::table('core_level_grants')->whereIn('level', $held)->pluck('key')->unique()
            ->map(fn ($k) => ['key' => $k, 'scope_type' => null, 'scope_id' => null])->all();

        return self::$cache[$id] = array_merge($fromRoles, $fromLevel);
    }

    /** Nach Änderungen an Rollen (und in Tests). */
    public static function flush(): void
    {
        self::$cache = [];
    }
}
