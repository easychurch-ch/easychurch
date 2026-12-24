<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Findet zu einem Konto (SSO) die passende Person. Grundlage ist die E-Mail-Adresse. Teilen sich mehrere Personen eine Adresse (Ehepaare, Familien),
 * entscheidet der Name: Benutzername oder Anzeigename des Kontos beginnen mit dem Vornamen der Person (Schreibweise «Vorname», bei Kollision plus erster Buchstabe des Nachnamens).
 * Bleibt es mehrdeutig, wird nichts automatisch verknüpft; die Verwaltung wählt dann auf der Benutzerseite.
 */
class PersonMatch
{
    public static function email(User $user): string
    {
        return Str::lower(trim((string) ($user->sso_email ?: $user->email)));
    }

    /** Alle Personen (nicht gelöscht, nicht anonymisiert) mit dieser E-Mail-Adresse. @return Collection<int, object> */
    public static function byEmail(string $email): Collection
    {
        if ($email === '') {
            return collect();
        }

        return DB::table('people_persons as p')->join('people_contacts as c', 'c.person_id', '=', 'p.id')->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')
            ->where('c.type', 'email')->whereRaw('lower(trim(c.value)) = ?', [$email])->distinct()->get(['p.id', 'p.first_name', 'p.last_name', 'p.user_id']);
    }

    /** Personen mit der Adresse des Kontos, die noch kein Konto haben. @return Collection<int, object> */
    public static function candidates(User $user): Collection
    {
        return self::byEmail(self::email($user))->filter(fn ($p) => $p->user_id === null)->values();
    }

    /**
     * Hat diese Adresse der Person in den letzten 30 Tagen jemand eingetragen, der Personen nicht allgemein bearbeiten darf (Gruppenleitung)?
     * Dann ist sie kein Nachweis dafür, dass das Postfach der Person gehört.
     */
    public static function emailUnverified(string $personId, string $email): bool
    {
        $ids = DB::table('people_contacts')->where(['person_id' => $personId, 'type' => 'email'])->whereRaw('lower(trim(value)) = ?', [Str::lower(trim($email))])->pluck('id')->all();
        $authors = $ids === [] ? [] : DB::table('core_audit_log')->where(['entity' => 'people_contact', 'action' => 'created'])->whereIn('entity_id', $ids)
            ->where('created_at', '>=', now()->subDays(30))->whereNotNull('user_id')->distinct()->pluck('user_id')->all();

        return User::whereIn('id', $authors)->get()->contains(fn (User $u) => ! Permissions::can($u, 'people.write'));
    }

    private static function norm(string $s): string
    {
        return Str::lower(Str::ascii(trim($s)));
    }

    /** Die eindeutig passende freie Person (ID) oder null. */
    public static function resolve(User $user): ?string
    {
        $free = self::candidates($user);
        if ($free->count() <= 1) {
            return $free->first()?->id;
        }
        // Mehrere freie Personen teilen die Adresse: nach dem Namen entscheiden
        $login = self::norm((string) $user->username);
        $display = self::norm((string) $user->name);
        $byFirst = $free->filter(function ($p) use ($login, $display) {
            $first = self::norm((string) $p->first_name);

            return $first !== '' && (str_starts_with($login, $first) || str_contains($display, $first));
        })->values();
        if ($byFirst->count() === 1) {
            return $byFirst->first()->id;
        }
        // Weiter eingrenzen: Vorname + Anfangsbuchstabe des Nachnamens («franziskas»)
        $byInitial = $byFirst->filter(fn ($p) => str_starts_with($login, self::norm((string) $p->first_name).mb_substr(self::norm((string) $p->last_name), 0, 1)))->values();

        return $byInitial->count() === 1 ? $byInitial->first()->id : null;
    }
}
