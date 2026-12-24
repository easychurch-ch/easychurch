<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Eine Person per E-Mail einladen, sich bei easychurch anzumelden.
 *  - Mit Single Sign-On: Das E-Mail erklärt die Anmeldung mit dem SSO-Konto; hier wird nichts angelegt (das Konto entsteht bei der ersten Anmeldung).
 *  - Ohne Single Sign-On: Konto ohne Passwort anlegen, mit der Person verknüpfen, Link zum Festlegen des Passworts schicken (wie bei der Registrierung).
 */
class Invitation
{
    public const VALID_DAYS = 7;

    /** Adresse, an die eingeladen wird (bevorzugte, nicht sensible). */
    public static function email(string $personId): ?string
    {
        $value = DB::table('people_contacts')->where(['person_id' => $personId, 'type' => 'email'])->where('sensitivity', '<>', 'sensitive')
            ->orderByDesc('preferred')->orderBy('created_at')->value('value');

        return $value && filter_var(trim($value), FILTER_VALIDATE_EMAIL) ? Str::lower(trim($value)) : null;
    }

    /** @return array{0: bool, 1: string} Erfolg und Meldung */
    public static function send(string $personId): array
    {
        $person = DB::table('people_persons')->where('id', $personId)->whereNull('deleted_at')->whereNotIn('status', ['former', 'anonymized'])->first(['first_name', 'last_name', 'user_id']);
        if (! $person) {
            return [false, 'Diese Person kann nicht eingeladen werden.'];
        }
        $name = trim($person->first_name.' '.$person->last_name);
        $user = $person->user_id ? User::find($person->user_id) : null;
        if ($user && ($user->locked_at || ! $user->isUnused())) {
            return [false, "{$name} hat schon ein Login."];
        }
        $email = self::email($personId);
        if (! $email) {
            return [false, "Bei {$name} ist keine E-Mail-Adresse erfasst."];
        }
        $other = $user ? null : User::whereRaw('lower(email) = ?', [$email])->whereNotIn('id', DB::table('people_persons')->whereNotNull('user_id')->select('user_id'))->first();
        if ($other) {
            return [false, "Mit dieser E-Mail-Adresse gibt es schon das Konto «{$other->username}». Verknüpfe es unter Verwaltung → Benutzer mit der Person."];
        }

        if (! MailSettings::configured()) {
            return [false, 'Es ist noch kein E-Mail-Versand eingerichtet (Verwaltung → Einstellungen → E-Mail-Versand). Es wurde nichts verschickt.'];
        }
        // Der Link zum Passwort geht nur an eine Adresse, die nicht eben erst eine Gruppenleitung eingetragen hat
        if (! Oidc::enabled() && PersonMatch::emailUnverified($personId, $email)) {
            return [false, "Die E-Mail-Adresse von {$name} hat vor Kurzem eine Gruppenleitung eingetragen. Bitte bei der Person nachfragen, den Eintrag löschen und selbst neu erfassen."];
        }

        try {
            DB::transaction(function () use ($personId, $person, $name, $user, $email) {
                $site = site_name();
                if (Oidc::enabled()) {
                    $sso = Oidc::displayName();
                    $body = "Hallo {$name}\n\nDu bist eingeladen, {$site} online zu nutzen.\n\nÖffne ".route('login')." und melde dich mit deinem Konto für {$sso} an.\n\nHast du noch kein solches Konto oder klappt die Anmeldung nicht, melde dich beim Sekretariat.";
                } else {
                    $user ??= self::createAccount($personId, $person, $email);
                    // «linked»: dieselbe Seite zum Festlegen des Passworts wie nach der Registrierung
                    DB::table('core_registrations')->insert(['id' => (string) Str::uuid7(), 'first_name' => $person->first_name, 'last_name' => $person->last_name, 'email' => $email,
                        'username' => $user->username, 'status' => 'linked', 'user_id' => $user->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                    $url = URL::temporarySignedRoute('register.complete', now()->addDays(self::VALID_DAYS), ['id' => $user->id]);
                    $body = "Hallo {$name}\n\nDu bist eingeladen, {$site} online zu nutzen. Wähle über diesen Link dein Passwort:\n\n{$url}\n\nDein Benutzername ist: {$user->username}\nDer Link ist ".self::VALID_DAYS.' Tage gültig.';
                }
                Mail::raw($body, fn ($m) => $m->to($email)->subject("Einladung zu {$site}"));
                Audit::log('people_person', $personId, 'invited');   // ohne Adresse protokolliert
            });
        } catch (\Throwable $e) {
            report($e);

            return [false, 'Die Einladung konnte nicht verschickt werden. Bitte die Mail-Einstellungen prüfen.'];
        }

        $note = MailTestMode::active() ? ' Testmodus: Die E-Mail ging an '.MailTestMode::address().'.' : '';

        return [true, "Einladung an {$name} verschickt.{$note}"];
    }

    /**
     * Synology-Benutzer einladen, sich mit dem Synology-Konto anzumelden (easychurch-Konto entsteht bei der ersten Anmeldung).
     * Adresse: die der Synology, sonst die der passenden Person.
     *
     * @param  object  $row  Zeile aus core_synology_users
     * @return array{0: bool, 1: string} Erfolg und Grund, falls nicht verschickt
     */
    public static function sendSynology(object $row): array
    {
        if (! $row->is_active) {
            return [false, 'Konto ist auf der Synology deaktiviert'];
        }
        if (DB::table('users')->where('username', $row->username)->whereNotNull('oidc_sub')->exists()) {
            return [false, 'hat sich schon angemeldet'];
        }
        $email = $row->email && filter_var($row->email, FILTER_VALIDATE_EMAIL) ? $row->email : ($row->person_id ? self::email($row->person_id) : null);
        if (! $email) {
            return [false, 'keine E-Mail-Adresse'];
        }
        $person = $row->person_id ? DB::table('people_persons')->where('id', $row->person_id)->first(['first_name', 'last_name']) : null;
        $name = $person ? trim("{$person->first_name} {$person->last_name}") : ($row->name ?: $row->username);
        $site = site_name();
        $sso = Oidc::displayName();
        $body = "Hallo {$name}\n\nDu bist eingeladen, {$site} online zu nutzen.\n\nÖffne ".route('login')." und melde dich mit deinem Konto für {$sso} an.\n\nDein Benutzername ist: {$row->username}\n\nKennst du dein Passwort nicht mehr oder klappt die Anmeldung nicht, melde dich beim Sekretariat.";
        try {
            Mail::raw($body, fn ($m) => $m->to($email)->subject("Einladung zu {$site}"));
        } catch (\Throwable $e) {
            report($e);

            return [false, 'E-Mail konnte nicht verschickt werden'];
        }
        DB::table('core_synology_users')->where('id', $row->id)->update(['invited_at' => now()]);
        Audit::log('synology_user', $row->username, 'invited');   // ohne Adresse protokolliert

        return [true, ''];
    }

    private static function createAccount(string $personId, object $person, string $email): User
    {
        $base = preg_replace('/[^a-z0-9._-]/', '', Str::lower(Str::ascii("{$person->first_name}.{$person->last_name}"))) ?: 'benutzer';
        $username = $base;
        for ($i = 2; User::where('username', $username)->exists(); $i++) {
            $username = $base.$i;
        }
        $user = new User;
        $user->forceFill(['username' => $username, 'name' => trim("{$person->first_name} {$person->last_name}"), 'email' => $email, 'tier' => 'community', 'level' => 'visitor',
            'password' => null, 'email_verified_at' => null, 'auto_created' => true])->save();
        DB::table('people_persons')->where('id', $personId)->update(['user_id' => $user->id, 'updated_at' => now()]);
        AccessLevel::apply($user);
        Audit::log('user', (string) $user->id, 'created', ['username' => ['from' => null, 'to' => $username], 'via' => ['from' => null, 'to' => 'invitation']]);

        return $user;
    }
}
