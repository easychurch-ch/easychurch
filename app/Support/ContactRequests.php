<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kontaktanfragen: Wer das Recht people.contact.request hat (Standard ab «Mitarbeiter»), bittet eine Person, ihre E-Mail-Adresse und
 * Handynummer freizugeben. Die Person entscheidet selbst unter «Mein Profil» und kann die Freigabe jederzeit zurückziehen.
 * Angefragt werden können nur Personen mit eigenem Konto und mindestens der eingestellten Stufe (Einstellungen, Standard «Mitglied»).
 * Als sensibel markierte Kontakte bleiben auch nach der Freigabe verborgen.
 */
class ContactRequests
{
    /** Stufen, ab denen Personen angefragt werden können (Einstellung core.contact_request_min_level). */
    public const TARGET_LEVELS = ['member', 'staff'];

    /** Kontaktarten, die eine Freigabe sichtbar macht. */
    public const SHARED_TYPES = ['email', 'mobile'];

    /** Nach einer Ablehnung kann frühestens nach so vielen Tagen erneut angefragt werden. */
    public const RETRY_DAYS = 30;

    public static function minLevel(): string
    {
        $lv = Settings::get(Settings::CORE, 'contact_request_min_level', 'member');

        return in_array($lv, self::TARGET_LEVELS, true) ? $lv : 'member';
    }

    /** Konto der Person, falls sie angefragt werden kann (eigenes, nicht gesperrtes Konto mit mindestens der eingestellten Stufe). */
    public static function targetUser(string $personId): ?User
    {
        $person = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->whereNotIn('status', ['former', 'anonymized'])->first(['user_id']);
        $user = $person?->user_id ? User::find($person->user_id) : null;
        if (! $user || $user->locked_at) {
            return null;
        }

        return $user->hasLevel(self::minLevel()) ? $user : null;
    }

    /** Laufende Anfrage des Benutzers an diese Person (offen oder freigegeben), sonst null. */
    private static function active(User $by, string $personId): ?object
    {
        return DB::table('people_contact_requests')->where(['requested_by' => $by->id, 'person_id' => $personId])->whereIn('status', ['pending', 'approved'])->first();
    }

    /**
     * Zustand für die Anzeige beim Anfragenden: approved | pending | rejected (noch gesperrt) | open (anfragbar) | none (nicht anfragbar).
     */
    public static function state(User $by, string $personId): string
    {
        if ($active = self::active($by, $personId)) {
            return $active->status;
        }
        if (! Permissions::can($by, 'people.contact.request') || ! self::targetUser($personId) || self::ownPerson($by) === $personId) {
            return 'none';
        }
        if (DB::table('people_contact_requests')->where(['requested_by' => $by->id, 'person_id' => $personId, 'status' => 'rejected'])
            ->where('decided_at', '>', now()->subDays(self::RETRY_DAYS))->exists()) {
            return 'rejected';
        }

        return 'open';
    }

    /** Anfrage stellen. @return string Meldung */
    public static function request(User $by, string $personId): string
    {
        return match (self::state($by, $personId)) {
            'approved' => 'Die Person hat dir ihre Angaben bereits freigegeben.',
            'pending' => 'Deine Anfrage wartet noch auf die Antwort der Person.',
            'rejected' => 'Die Person hat deine Anfrage abgelehnt. Eine neue Anfrage ist erst später möglich.',
            'none' => 'Diese Person kann nicht angefragt werden.',
            default => self::create($by, $personId),
        };
    }

    private static function create(User $by, string $personId): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_contact_requests')->insert(['id' => $id, 'person_id' => $personId, 'requested_by' => $by->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $personId, 'contact_requested', ['requested_by' => ['from' => null, 'to' => $by->id]], $by->id);

        return 'Die Anfrage ist gesendet. Sobald die Person sie freigibt, siehst du hier ihre E-Mail-Adresse und Handynummer.';
    }

    /** Offene Anfragen an die Person des Benutzers. */
    public static function pendingFor(User $user): Collection
    {
        return self::forTarget($user)->where('status', 'pending')->values();
    }

    /** Anfragen an die Person des Benutzers (offen und freigegeben), mit Namen der Anfragenden. */
    public static function forTarget(User $user): Collection
    {
        $pid = self::ownPerson($user);
        if (! $pid) {
            return collect();
        }

        return DB::table('people_contact_requests as r')->join('users as u', 'u.id', '=', 'r.requested_by')
            ->leftJoin('people_persons as p', fn ($j) => $j->on('p.user_id', '=', 'u.id')->whereNull('p.deleted_at'))
            ->where('r.person_id', $pid)->whereIn('r.status', ['pending', 'approved'])->orderBy('r.created_at')
            ->get(['r.id', 'r.status', 'r.created_at', 'r.decided_at', 'u.name', 'p.first_name', 'p.last_name'])
            ->map(function ($r) {
                $r->requester = trim(($r->first_name ?? '').' '.($r->last_name ?? '')) ?: $r->name;

                return $r;
            });
    }

    /** Entscheiden (nur die angefragte Person selbst): approve | reject | revoke (Freigabe zurückziehen). */
    public static function decide(User $user, string $id, string $decision): bool
    {
        $pid = self::ownPerson($user);
        $r = $pid ? DB::table('people_contact_requests')->where(['id' => $id, 'person_id' => $pid])->first() : null;
        $from = ['approve' => 'pending', 'reject' => 'pending', 'revoke' => 'approved'][$decision] ?? null;
        if (! $r || $r->status !== $from) {
            return false;
        }
        $to = ['approve' => 'approved', 'reject' => 'rejected', 'revoke' => 'revoked'][$decision];
        DB::table('people_contact_requests')->where('id', $id)->update(['status' => $to, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $pid, 'contact_request_'.$to, ['requested_by' => ['from' => null, 'to' => $r->requested_by]], $user->id);

        return true;
    }

    /** Freigegebene E-Mail-Adressen und Handynummern (ohne sensible). @return list<object{type: string, value: string}> */
    public static function sharedContacts(User $by, string $personId): array
    {
        if (self::active($by, $personId)?->status !== 'approved') {
            return [];
        }

        return DB::table('people_contacts')->where('person_id', $personId)->whereIn('type', self::SHARED_TYPES)->where('sensitivity', '<>', 'sensitive')
            ->orderByDesc('preferred')->orderBy('created_at')->get(['type', 'value'])->all();
    }

    private static function ownPerson(User $user): ?string
    {
        return DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
    }
}
