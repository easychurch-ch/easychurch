<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Erweitert» einer Gruppe: Ist eine Rolle, Ist ein Team, Basisrolle. Direkt ändern darf nur, wer das Recht people.groups.roles hat
 * (Systemadministration). Angestellte wünschen eine Änderung, die Systemadministration gibt sie frei oder lehnt sie ab.
 */
class GroupSettingRequests
{
    /** Eingabe auf den gewünschten Stand bringen: Basisrolle gibt es nur bei einer Rolle. @return array{is_role: bool, is_team: bool, grants_level: ?string} */
    public static function normalize(bool $isRole, bool $isTeam, ?string $level): array
    {
        return ['is_role' => $isRole, 'is_team' => $isTeam, 'grants_level' => $isRole ? ($level ?: null) : null];
    }

    /** Unterschiede zum heutigen Stand. @return array<string, array{from: mixed, to: mixed}> */
    public static function diff(object $group, array $new): array
    {
        $diff = [];
        foreach ($new as $k => $to) {
            $from = $k === 'grants_level' ? ($group->{$k} ?: null) : (bool) $group->{$k};
            if ($from !== $to) {
                $diff[$k] = ['from' => $from, 'to' => $to];
            }
        }

        return $diff;
    }

    /** Stand sofort übernehmen (mit Protokoll). Mitglieder erhalten bzw. verlieren die Rolle sofort. @return bool etwas geändert */
    public static function apply(object $group, array $new): bool
    {
        $diff = self::diff($group, $new);
        if (! $diff) {
            return false;
        }
        DB::table('people_groups')->where('id', $group->id)->update($new + ['updated_at' => now()]);
        Audit::log('people_group', $group->id, 'updated', $diff);
        AccessLevel::reapplyGroup($group->id);

        return true;
    }

    /** Wunsch anlegen (ein offener Wunsch je Gruppe; ein neuer ersetzt den alten). @return string Meldung */
    public static function propose(object $group, array $new, User $by): string
    {
        if (! self::diff($group, $new)) {
            return 'Es ist nichts anders als heute.';
        }
        DB::table('people_group_change_requests')->where(['group_id' => $group->id, 'status' => 'pending'])->delete();
        DB::table('people_group_change_requests')->insert(['id' => (string) Str::uuid7(), 'group_id' => $group->id, 'changes' => json_encode($new),
            'requested_by' => $by->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('people_group', $group->id, 'change_requested', ['changes' => ['from' => null, 'to' => $new]]);

        return 'Dein Änderungswunsch ist eingegangen. Die Systemadministration gibt ihn frei oder lehnt ihn ab.';
    }

    public static function approve(string $id, User $by): bool
    {
        $r = DB::table('people_group_change_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        $group = $r ? DB::table('people_groups')->where('id', $r->group_id)->first() : null;
        if (! $r || ! $group) {
            return false;
        }
        $c = json_decode($r->changes, true) ?: [];
        self::apply($group, self::normalize((bool) ($c['is_role'] ?? false), (bool) ($c['is_team'] ?? false), $c['grants_level'] ?? null));
        DB::table('people_group_change_requests')->where('id', $id)->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);

        return true;
    }

    public static function reject(string $id, User $by): bool
    {
        $r = DB::table('people_group_change_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        if (! $r) {
            return false;
        }
        DB::table('people_group_change_requests')->where('id', $id)->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('people_group', $r->group_id, 'change_rejected', ['changes' => ['from' => json_decode($r->changes, true), 'to' => null]]);

        return true;
    }

    /** Offener Wunsch einer Gruppe samt Name der Person, die ihn gestellt hat. */
    public static function pendingFor(string $groupId): ?object
    {
        $r = DB::table('people_group_change_requests as r')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')->where(['r.group_id' => $groupId, 'r.status' => 'pending'])
            ->first(['r.id', 'r.changes', 'u.name as by']);
        if ($r) {
            $r->changes = json_decode($r->changes, true) ?: [];
        }

        return $r;
    }
}
