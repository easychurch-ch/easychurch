<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Http\Controllers\Admin\AuthSettingsController;
use App\Support\Audit;
use App\Support\Oidc;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Anmeldung über Single Sign-On (OIDC). Die Stufe (community/staff/admin) kommt aus den Plattform-Gruppen und wird bei jeder
 * Anmeldung neu gesetzt; der eingebaute Administrator (is_local) lässt sich nie über SSO übernehmen. Passwörter werden hier nie gespeichert.
 */
class SsoController extends Controller
{
    private function redirectUri(): string
    {
        return url('/auth/callback');
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['username' => $message]);
    }

    public function start(Request $request): RedirectResponse
    {
        if (! Oidc::enabled()) {
            return $this->fail('Die Anmeldung über '.Oidc::displayName().' ist nicht eingerichtet.');
        }
        try {
            $flow = Oidc::start($this->redirectUri());
        } catch (Throwable $e) {
            return $this->fail($e->getMessage());
        }
        $request->session()->put('sso', ['state' => $flow['state'], 'nonce' => $flow['nonce'], 'verifier' => $flow['verifier'], 'back' => $this->safeBack((string) $request->query('back'), $request)]);

        return redirect()->away($flow['url']);
    }

    public function callback(Request $request): RedirectResponse
    {
        $flow = (array) $request->session()->pull('sso', []);
        if ($request->filled('error')) {
            Audit::log('user', null, 'sso_failed', ['error' => ['from' => null, 'to' => mb_substr((string) $request->query('error'), 0, 60)]]);

            return $this->fail('Die Anmeldung wurde abgebrochen oder vom Anbieter abgelehnt.');
        }
        if (! $flow || ! hash_equals((string) ($flow['state'] ?? ''), (string) $request->query('state')) || ! $request->filled('code')) {
            return $this->fail('Die Anmeldung ist abgelaufen oder ungültig. Bitte nochmals versuchen.');
        }
        try {
            $p = Oidc::finish((string) $request->query('code'), $this->redirectUri(), (string) $flow['verifier'], (string) $flow['nonce']);
        } catch (Throwable $e) {
            Audit::log('user', null, 'sso_failed', ['reason' => ['from' => null, 'to' => mb_substr($e->getMessage().($e instanceof \App\Support\OidcException && $e->detail !== '' ? ' ['.$e->detail.']' : ''), 0, 240)]]);

            // Lehnt der Anbieter den Code-Austausch ab, wird die Anmeldung einmal automatisch neu gestartet (der Benutzer ist beim Anbieter ja schon angemeldet,
            // das geht ohne Eingabe). So fällt ein einzelner Fehlversuch nicht auf. Beim zweiten Mal in Folge erscheint die Meldung.
            $retried = (bool) $request->session()->pull('sso_retry', false);
            if ($e instanceof \App\Support\OidcException && ! $retried) {
                $request->session()->put('sso_retry', true);

                return redirect()->route('auth.sso');
            }

            return $this->fail($e instanceof \RuntimeException ? $e->getMessage() : 'Die Anmeldung über '.Oidc::displayName().' ist fehlgeschlagen.');
        }
        $request->session()->forget('sso_retry');

        $tier = Oidc::tierFor($p['groups']);
        if ($tier === null) {
            Audit::log('user', null, 'sso_denied', ['username' => ['from' => null, 'to' => $p['username']]]);

            return $this->fail('Für dein Konto ist der Zugang nicht freigegeben (fehlende Gruppe). Bitte wende dich an das Sekretariat.');
        }

        $user = User::where('oidc_sub', $p['sub'])->first();
        if (! $user) {
            $existing = User::where('username', $p['username'])->first();
            if ($existing && ($existing->is_local || ($existing->oidc_sub && $existing->oidc_sub !== $p['sub']))) {
                return $this->fail('Dieser Benutzername ist bereits vergeben. Bitte wende dich an das Sekretariat.');
            }
            // Ein Konto aus der Registrierung oder mit Passwort kann jemand anderem gehören: nur übernehmen, wenn auch die E-Mail-Adresse übereinstimmt
            if ($existing && ($existing->password !== null || DB::table('core_registrations')->where('user_id', $existing->id)->exists())
                && (empty($p['email']) || Str::lower(trim((string) $existing->email)) !== Str::lower(trim((string) $p['email'])))) {
                Audit::log('user', (string) $existing->id, 'sso_conflict', ['username' => ['from' => null, 'to' => $p['username']]]);

                return $this->fail('Zu deinem Benutzernamen gibt es schon ein Konto mit einer anderen E-Mail-Adresse. Bitte wende dich an das Sekretariat.');
            }
            $user = $existing ?? $this->adoptAutoCreated($p) ?? new User(['username' => $p['username'], 'is_local' => false]);
            $user->oidc_sub = $p['sub'];
        }
        if ($user->is_local) {
            return $this->fail('Dieses Konto kann nicht über SSO angemeldet werden.');
        }
        if ($user->locked_at) {
            return $this->fail('Dieses Konto ist gesperrt.');
        }
        $isNew = ! $user->exists;
        // E-Mail: beim ersten Login vom Anbieter übernehmen. Wer sich über SSO anmeldet, ist vertrauenswürdig, die Adresse gilt als bestätigt. Danach wird sie NICHT überschrieben:
        // meldet der Anbieter eine andere Adresse als die im Konto, bleibt es bei der Abweichung (sso_email), die die Verwaltung auflöst.
        $reported = ! empty($p['email']) ? Str::lower(trim((string) $p['email'])) : null;
        $attrs = ['name' => $p['name'], 'platform_groups' => $p['groups'], 'last_login_at' => now()];
        $takeEmail = $reported !== null && ! $user->email;
        if ($takeEmail) {
            $attrs += ['email' => $reported, 'email_verified_at' => now()];
        }
        if ($reported !== null) {
            $attrs['sso_email'] = $reported;
        }
        if ($user->exists && $user->password !== null) {   // Ab jetzt nur noch SSO: ein früher gesetztes Passwort und alle offenen Sitzungen gelten nicht mehr
            $attrs['password'] = null;
            \App\Support\TwoFactor::disable($user, 'sso');   // den zweiten Faktor prüft jetzt der Anbieter
            DB::table('sessions')->where('user_id', $user->id)->delete();
            Audit::log('user', (string) $user->id, 'password_removed', ['via' => ['from' => null, 'to' => 'sso']]);
        }
        $user->forceFill($attrs + ($user->email_verified_at ? [] : ['email_verified_at' => now()]))->save();   // SSO-Konten sind vertrauenswürdig
        if ($isNew) {
            Audit::log('user', (string) $user->id, 'created', ['username' => ['from' => null, 'to' => $user->username], 'via' => ['from' => null, 'to' => 'sso']]);
        }
        if (! AuthSettingsController::emailConfirmation()) {
            $this->linkPersonByEmail($user); // Test-Betrieb: E-Mail des SSO-Kontos passt zu genau einer Person
        }
        // Freischaltstufe aus der verknüpften Person (ohne Verknüpfung: Besucher); Administrator nur aus der Plattform-Admin-Gruppe
        \App\Support\AccessLevel::apply($user, $tier === 'admin');

        Auth::login($user);
        $request->session()->regenerate();
        Audit::log('user', (string) $user->id, 'login_sso', ['tier' => ['from' => null, 'to' => $tier]]);

        return redirect()->to($flow['back'] ?: route('home'));
    }

    /**
     * Ein von den Regeln still angelegtes Konto (ohne Passwort, ohne SSO) übernehmen, wenn die E-Mail des SSO-Kontos zu genau dieser Person passt.
     * Nur ohne Bestätigungspflicht: Die Adresse im SSO ist sonst nicht geprüft.
     */
    private function adoptAutoCreated(array $p): ?User
    {
        $email = Str::lower(trim((string) ($p['email'] ?? '')));
        if ($email === '' || AuthSettingsController::emailConfirmation()) {
            return null;
        }
        $ids = DB::table('people_persons as pe')->join('people_contacts as c', 'c.person_id', '=', 'pe.id')->join('users as u', 'u.id', '=', 'pe.user_id')
            ->whereNull('pe.deleted_at')->where('u.auto_created', true)->whereNull('u.oidc_sub')->whereNull('u.password')
            ->where('c.type', 'email')->whereRaw('lower(trim(c.value)) = ?', [$email])->distinct()->pluck('u.id');
        $user = $ids->count() === 1 ? User::find($ids->first()) : null;
        if ($user && ! User::where('username', $p['username'])->exists()) {
            $user->username = $p['username'];   // künftig der Benutzername aus dem SSO
        }

        return $user;
    }

    /** Konto ohne Person mit der Person verknüpfen, deren E-Mail-Adresse es trägt (nur wenn genau eine, noch nicht verknüpfte Person passt). */
    private function linkPersonByEmail(User $user): void
    {
        if (DB::table('people_persons')->where('user_id', $user->id)->exists()) {
            return;
        }
        // Passen mehrere Personen zur Adresse (Ehepaare), entscheidet der Name (siehe PersonMatch)
        if ($personId = \App\Support\PersonMatch::resolve($user)) {
            DB::table('people_persons')->where('id', $personId)->update(['user_id' => $user->id, 'updated_at' => now()]);
            Audit::log('user', (string) $user->id, 'person_linked', ['person' => ['from' => null, 'to' => $personId], 'via' => ['from' => null, 'to' => 'sso_email']]);
        }
    }

    /** Rücksprungadresse: nur Pfade dieser Anwendung. */
    private function safeBack(string $back, Request $request): ?string
    {
        $base = rtrim($request->getBaseUrl(), '/');
        if ($back !== '' && str_starts_with($back, $base.'/') && ! str_starts_with($back, '//') && ! str_contains($back, '/login') && ! str_contains($back, '/auth/')) {
            return $request->getSchemeAndHttpHost().preg_replace('/([?&])login=1&?/', '$1', $back);
        }

        return null;
    }
}
