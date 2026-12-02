<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kontaktanfragen: Wer das Recht people.contact.request hat (Standard ab «Mitarbeiter»), bittet um die E-Mail-Adresse und Handynummer
 * einer Person.
 *  - Hat die Person ein eigenes Konto mit mindestens der eingestellten Stufe (Einstellungen, Standard «Mitglied»), geht die Anfrage an sie
 *    (via = person): Sie entscheidet unter «Mein Profil» und kann die Freigabe jederzeit zurückziehen.
 *  - Sonst (noch kein Konto, Stufe zu tief) geht die Anfrage an das Sekretariat (via = office, Recht people.contact.approve).
 * Als sensibel markierte Kontakte bleiben auch nach der Freigabe verborgen.
 */
class ContactRequests
{
    /** Stufen, ab denen Personen selbst angefragt werden (Einstellung core.contact_request_min_level). */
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

    /** Konto der Person, falls sie selbst angefragt werden kann (eigenes, nicht gesperrtes Konto mit mindestens der eingestellten Stufe). */
    public static function targetUser(string $personId): ?User
    {
        $person = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->whereNotIn('status', ['former', 'anonymized'])->first(['user_id']);
        $user = $person?->user_id ? User::find($person->user_id) : null;
        if (! $user || $user->locked_at || $user->isUnused()) {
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
     * Zustand für die Anzeige beim Anfragenden:
     *   approved | pending (wartet auf die Person) | pending_office (wartet auf das Sekretariat) | rejected (noch gesperrt)
     *   | open (Anfrage an die Person) | office (Anfrage ans Sekretariat: kein Konto oder Stufe zu tief) | self | none (ohne Recht).
     */
    public static function state(User $by, string $personId): string
    {
        if ($active = self::active($by, $personId)) {
            return $active->status === 'pending' && $active->via === 'office' ? 'pending_office' : $active->status;
        }
        if (! Permissions::can($by, 'people.contact.request')) {
            return 'none';
        }
        if (self::ownPerson($by) === $personId) {
            return 'self';
        }
        if (DB::table('people_contact_requests')->where(['requested_by' => $by->id, 'person_id' => $personId, 'status' => 'rejected'])
            ->where('decided_at', '>', now()->subDays(self::RETRY_DAYS))->exists()) {
            return 'rejected';
        }

        return self::targetUser($personId) ? 'open' : 'office';
    }

    /** Anfrage stellen (an die Person oder ans Sekretariat). @return string Meldung */
    public static function request(User $by, string $personId): string
    {
        return match (self::state($by, $personId)) {
            'open' => self::create($by, $personId, 'person'),
            'office' => self::create($by, $personId, 'office'),
            'approved' => 'Die Angaben sind dir bereits freigegeben.',
            'pending', 'pending_office' => 'Deine Anfrage wartet noch auf eine Antwort.',
            'rejected' => 'Deine Anfrage wurde abgelehnt. Eine neue Anfrage ist erst später möglich.',
            default => 'Diese Person kann nicht angefragt werden.',
        };
    }

    private static function create(User $by, string $personId, string $via): string
    {
        DB::table('people_contact_requests')->insert(['id' => (string) Str::uuid7(), 'person_id' => $personId, 'requested_by' => $by->id, 'via' => $via,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $personId, 'contact_requested', ['requested_by' => ['from' => null, 'to' => $by->id], 'via' => ['from' => null, 'to' => $via]], $by->id);

        return $via === 'office'
            ? 'Deine Anfrage liegt jetzt beim Sekretariat (in easychurch unter Personen → Kontaktanfragen), weil die Person noch kein Konto hat. Sobald es sie freigibt, siehst du hier E-Mail-Adresse und Handynummer.'
            : 'Deine Anfrage erscheint bei der Person unter «Mein Profil». Sobald sie freigibt, siehst du hier ihre E-Mail-Adresse und Handynummer.';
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

        return self::withRequester(DB::table('people_contact_requests as r')->where('r.person_id', $pid)->where('r.via', 'person')->whereIn('r.status', ['pending', 'approved']))
            ->orderBy('r.created_at')->get(['r.id', 'r.status', 'r.created_at', 'r.decided_at', 'u.name', 'q.first_name', 'q.last_name'])
            ->map(fn ($r) => self::requesterName($r));
    }

    /** Offene Anfragen ans Sekretariat, mit Anfragendem, Person und den Angaben, die eine Freigabe zeigen würde. */
    public static function pendingOffice(): Collection
    {
        return self::withRequester(DB::table('people_contact_requests as r')->join('people_persons as p', 'p.id', '=', 'r.person_id')
            ->where('r.via', 'office')->where('r.status', 'pending'))
            ->orderBy('r.created_at')->get(['r.id', 'r.person_id', 'r.created_at', 'u.name', 'q.first_name', 'q.last_name', 'p.first_name as person_first', 'p.last_name as person_last'])
            ->map(function ($r) {
                $r = self::requesterName($r);
                $r->person = trim($r->person_first.' '.$r->person_last);
                $r->contacts = DB::table('people_contacts')->where('person_id', $r->person_id)->whereIn('type', self::SHARED_TYPES)->where('sensitivity', '<>', 'sensitive')
                    ->orderByDesc('preferred')->get(['type', 'value'])->all();

                return $r;
            });
    }

    public static function pendingOfficeCount(): int
    {
        return DB::table('people_contact_requests')->where(['via' => 'office', 'status' => 'pending'])->count();
    }

    /** Entscheiden (nur die angefragte Person selbst): approve | reject | revoke (Freigabe zurückziehen). */
    public static function decide(User $user, string $id, string $decision): bool
    {
        $pid = self::ownPerson($user);
        $r = $pid ? DB::table('people_contact_requests')->where(['id' => $id, 'person_id' => $pid, 'via' => 'person'])->first() : null;

        return $r && self::apply($r, $decision, $user);
    }

    /** Entscheiden durch das Sekretariat (Recht people.contact.approve prüft der Controller): approve | reject. */
    public static function decideOffice(User $by, string $id, string $decision): bool
    {
        $r = DB::table('people_contact_requests')->where(['id' => $id, 'via' => 'office'])->first();

        return $r && in_array($decision, ['approve', 'reject'], true) && self::apply($r, $decision, $by);
    }

    private static function apply(object $r, string $decision, User $by): bool
    {
        $from = ['approve' => 'pending', 'reject' => 'pending', 'revoke' => 'approved'][$decision] ?? null;
        if ($r->status !== $from) {
            return false;
        }
        $to = ['approve' => 'approved', 'reject' => 'rejected', 'revoke' => 'revoked'][$decision];
        DB::table('people_contact_requests')->where('id', $r->id)->update(['status' => $to, 'decided_by' => $by->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('people_person', $r->person_id, 'contact_request_'.$to, ['requested_by' => ['from' => null, 'to' => $r->requested_by], 'via' => ['from' => null, 'to' => $r->via]], $by->id);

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

    private static function withRequester($query)
    {
        return $query->join('users as u', 'u.id', '=', 'r.requested_by')
            ->leftJoin('people_persons as q', fn ($j) => $j->on('q.user_id', '=', 'u.id')->whereNull('q.deleted_at'));
    }

    private static function requesterName(object $r): object
    {
        $r->requester = trim(($r->first_name ?? '').' '.($r->last_name ?? '')) ?: $r->name;

        return $r;
    }

    private static function ownPerson(User $user): ?string
    {
        return DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
    }
}
