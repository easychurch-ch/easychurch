<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Aufnahme-Vorschläge: Eine Gruppenleitung schlägt eine Person vor, das Sekretariat (Recht people.groups.approve) bestätigt.
 * Erst mit der Bestätigung ist die Person Mitglied – und die Leitung sieht ihre Daten (GroupAccess).
 */
class MemberRequests
{
    private const TABLE = ['group' => ['people_group_members', 'group_id', 'people_groups', 'people_group'], 'small' => ['people_small_group_members', 'small_group_id', 'people_small_groups', 'people_small_group']];

    /** Vorschlag anlegen. @return string Meldung für den Leiter */
    public static function propose(string $kind, string $targetId, string $personId, User $by, bool $needsRoles = false): string
    {
        [$members, $col] = self::TABLE[$kind];
        if (DB::table($members)->where([$col => $targetId, 'person_id' => $personId])->exists()) {
            return 'Die Person ist schon Mitglied.';
        }
        if (DB::table('people_member_requests')->where(['kind' => $kind, 'target_id' => $targetId, 'person_id' => $personId, 'status' => 'pending'])->exists()) {
            return 'Die Aufnahme ist schon vorgeschlagen und wartet auf die Bestätigung des Sekretariats.';
        }
        $id = (string) Str::uuid7();
        DB::table('people_member_requests')->insert(['id' => $id, 'kind' => $kind, 'target_id' => $targetId, 'person_id' => $personId, 'role' => 'member',
            'requested_by' => $by->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log(self::TABLE[$kind][3], $targetId, 'member_proposed', ['person' => ['from' => null, 'to' => $personId]]);

        if ($needsRoles) {
            return 'Diese Gruppe verleiht Rechte. Die Aufnahme ist vorgeschlagen; sie gilt, sobald die Systemadministration sie bestätigt hat.';
        }

        return 'Die Aufnahme ist vorgeschlagen. Sobald das Sekretariat sie bestätigt hat, gehört die Person zur Gruppe.';
    }

    /** Bestätigen: Person wird Mitglied, Regeln der Standardrollen werden neu geprüft. */
    public static function approve(string $id, User $by): bool
    {
        $r = DB::table('people_member_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        if (! $r) {
            return false;
        }
        if ($r->kind === 'group' && RightsGuard::blocksMember($by, $r->target_id, $r->person_id, $r->role)) {
            throw ValidationException::withMessages(['request' => 'Diese Gruppe verleiht Rechte. Die Aufnahme kann nur die Systemadministration bestätigen.']);
        }
        [$members, $col, , $entity] = self::TABLE[$r->kind];
        DB::transaction(function () use ($r, $by, $members, $col, $entity) {
            DB::table($members)->updateOrInsert([$col => $r->target_id, 'person_id' => $r->person_id], ['role' => $r->role, 'updated_at' => now(), 'created_at' => now()]);
            DB::table('people_member_requests')->where('id', $r->id)->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
            Audit::log($entity, $r->target_id, 'member_added', ['person' => ['from' => null, 'to' => $r->person_id], 'via' => ['from' => null, 'to' => 'approval']]);
        });
        LevelRules::sync($r->person_id);

        return true;
    }

    public static function reject(string $id, User $by): bool
    {
        $r = DB::table('people_member_requests')->where(['id' => $id, 'status' => 'pending'])->first();
        if (! $r) {
            return false;
        }
        DB::table('people_member_requests')->where('id', $id)->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log(self::TABLE[$r->kind][3], $r->target_id, 'member_rejected', ['person' => ['from' => $r->person_id, 'to' => null]]);

        return true;
    }
}
