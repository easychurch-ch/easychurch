<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use App\Support\LoginGuard;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Anmeldung mit Benutzername und Passwort (eingebauter Administrator und registrierte Konten), auf Wunsch mit zweitem Faktor. */
class AuthController extends Controller
{
    /** Sitzung: Passwort stimmt, der Code des zweiten Faktors fehlt noch */
    private const PENDING = 'login_second_factor';

    /** Anmeldeseite: nur Single Sign-On. Ist SSO nicht eingerichtet, geht es direkt zur System-Anmeldung. */
    public function show(): View|RedirectResponse
    {
        return \App\Support\Oidc::enabled() ? view('auth.login') : redirect()->route('syslogin');
    }

    /** System-Anmeldung (Benutzername und Passwort) für den eingebauten Administrator und Notfälle – nicht für Mitarbeiter. */
    public function sysLogin(): View
    {
        return view('auth.syslogin');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $keys = LoginGuard::loginKeys($request, $data['username']);
        if ($wait = LoginGuard::wait($keys)) {
            throw ValidationException::withMessages(['username' => LoginGuard::message($wait)]);
        }

        \App\Support\LocalAdmin::syncFromConfig($data['username']);   // Passwort aus der .env übernehmen und dort leeren
        /** @var ?User $found Konto, dessen Passwort stimmt; angemeldet wird nur, wer weder gesperrt ist noch einen zweiten Faktor braucht */
        $found = null;
        $done = Auth::attemptWhen(['username' => $data['username'], 'password' => $data['password']], function (User $user) use (&$found) {
            $found = $user;

            return ! $user->locked_at && ! TwoFactor::active($user);
        });
        if (! $found) {
            LoginGuard::failed($keys);
            Audit::log('user', null, 'login_failed', ['username' => $data['username']]);
            throw ValidationException::withMessages(['username' => 'Benutzername oder Passwort stimmt nicht.']);
        }

        LoginGuard::clear($keys);
        if ($found->locked_at) {
            throw ValidationException::withMessages(['username' => 'Dieses Konto ist gesperrt.']);
        }
        if (! $done) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDING, ['id' => $found->id, 'password' => self::fingerprint($found), 'until' => now()->addMinutes(10)->timestamp, 'back' => (string) $request->input('back', '')]);

            return redirect()->route('login.code');
        }

        return $this->finish($request, $found, (string) $request->input('back', ''));
    }

    /** Zweiter Schritt der Anmeldung: Code aus der Authenticator-App. */
    public function codeForm(Request $request): View|RedirectResponse
    {
        return $this->pending($request) ? view('auth.code') : redirect()->route('syslogin')->with('notice', 'Bitte melde dich neu an.');
    }

    public function code(Request $request): RedirectResponse
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('syslogin')->with('notice', 'Die Anmeldung hat zu lange gedauert. Bitte melde dich neu an.');
        }
        $code = $request->validate(['code' => ['required', 'string', 'max:40']], ['code.*' => 'Bitte den Code eingeben.'])['code'];
        $keys = ['code' => (string) $user->id];
        if ($wait = LoginGuard::wait($keys)) {
            throw ValidationException::withMessages(['code' => LoginGuard::message($wait)]);
        }
        if (! TwoFactor::verify($user, $code)) {
            LoginGuard::failed($keys);
            Audit::log('user', (string) $user->id, 'login_failed', ['username' => $user->username, 'step' => 'code']);
            throw ValidationException::withMessages(['code' => 'Dieser Code stimmt nicht oder ist abgelaufen.']);
        }
        LoginGuard::clear($keys);
        $back = (string) $request->session()->pull(self::PENDING)['back'];
        Auth::login($user);

        return $this->finish($request, $user, $back);
    }

    /** Konto, das sein Passwort in dieser Sitzung schon richtig eingegeben hat und noch den Code braucht. */
    private function pending(Request $request): ?User
    {
        $p = $request->session()->get(self::PENDING);
        $user = is_array($p) && $p['until'] >= now()->timestamp ? User::find($p['id']) : null;
        if (! $user || $user->locked_at || ! hash_equals(self::fingerprint($user), $p['password'])) {
            $request->session()->forget(self::PENDING);

            return null;
        }

        return $user;
    }

    /** Ändert sich das Passwort während der Anmeldung, beginnt sie von vorne. */
    private static function fingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) config('app.key'));
    }

    private function finish(Request $request, User $user, string $back): RedirectResponse
    {
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        LoginGuard::remember($user);

        // Anmelde-Menü oben rechts: zurück auf die Seite, auf der man war (nur Pfade dieser App)
        $base = rtrim($request->getBaseUrl(), '/');
        if ($back !== '' && str_starts_with($back, $base.'/') && ! str_starts_with($back, '//') && ! str_contains($back, '/login')) {
            return redirect()->to($request->getSchemeAndHttpHost().preg_replace('/([?&])login=1&?/', '$1', $back));
        }

        return redirect()->intended(route('home'));
    }

    /**
     * «Hilfe» auf der Anmeldeseite: Wer seine private E-Mail-Adresse eingibt, bekommt ein E-Mail, ob es dazu ein Login gibt und wie er sich anmeldet.
     * Die Antwort auf der Seite ist immer dieselbe (verrät nicht, ob die Adresse bekannt ist). Gegen Missbrauch: je IP und je Adresse begrenzt.
     */
    public function help(Request $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->validate(['help_email' => ['required', 'email:rfc', 'max:190']], ['help_email.required' => 'Bitte eine E-Mail-Adresse angeben.', 'help_email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.'])['help_email']));
        $ipKey = 'login-help-ip:'.$request->ip();
        $mailKey = 'login-help-mail:'.sha1($email);
        if (! RateLimiter::tooManyAttempts($ipKey, 5) && ! RateLimiter::tooManyAttempts($mailKey, 1)) {
            RateLimiter::hit($ipKey, 3600);
            RateLimiter::hit($mailKey, 6 * 3600);
            $this->sendHelpMail($email);
        }

        return redirect()->route('login')->with('help_sent', true);
    }

    private function sendHelpMail(string $email): void
    {
        $site = site_name();
        $user = \App\Models\User::whereRaw('lower(email) = ?', [$email])->whereNull('locked_at')->first();
        $person = DB::table('people_persons as p')->join('people_contacts as c', 'c.person_id', '=', 'p.id')->where('c.type', 'email')->whereRaw('lower(c.value) = ?', [$email])->whereNull('p.deleted_at')
            ->first(['p.id', 'p.user_id', 'p.first_name']);
        $user ??= $person && $person->user_id ? \App\Models\User::find($person->user_id) : null;
        $sso = \App\Support\Oidc::displayName();
        $login = route('login');
        $register = \App\Http\Controllers\Admin\AuthSettingsController::get('registration_open') ? "\n\nFalls du noch keinen Zugang hast, kannst du ihn hier anfragen: ".route('register') : '';

        if ($user) {
            $body = "Ja, mit dieser E-Mail-Adresse gibt es ein Login bei {$site}.\n\nSo meldest du dich an: Öffne {$login} und wähle «Anmelden» (Konto für {$sso}).";
        } elseif ($person) {
            $body = "Wir kennen diese E-Mail-Adresse, aber du hast bei {$site} noch kein Login.{$register}\n\nOder melde dich beim Sekretariat.";
        } else {
            $body = "Zu dieser E-Mail-Adresse gibt es bei {$site} kein Login.{$register}\n\nWenn du eine andere Adresse verwendet hast, probiere es damit nochmals – oder melde dich beim Sekretariat.";
        }
        $body .= "\n\nDu hast diese Nachricht erhalten, weil jemand auf der Anmeldeseite von {$site} diese E-Mail-Adresse eingegeben hat. Wenn du das nicht warst, kannst du sie ignorieren.";
        try {
            \Illuminate\Support\Facades\Mail::raw($body, fn ($m) => $m->to($email)->subject("Dein Login bei {$site}"));
            Audit::log('user', null, 'login_help_sent');   // ohne Adresse protokolliert
        } catch (\Throwable $e) {
            Audit::log('user', null, 'login_help_failed', ['error' => ['from' => null, 'to' => mb_substr($e->getMessage(), 0, 120)]]);
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        $sso = (bool) $request->user()?->oidc_sub;
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Wer über die Synology angemeldet war, ist dort noch angemeldet und kann sich auf der nächsten Seite auch dort abmelden
        return redirect()->route($sso && self::synologyLogout() ? 'logged-out' : 'login');
    }

    /** Seite nach dem Abmelden mit der Wahl, sich auch bei der Synology abzumelden. */
    public function loggedOut(Request $request): View|RedirectResponse
    {
        if (! $url = self::synologyLogout()) {
            return redirect()->route('login');
        }

        // Browser schicken das Synology-Cookie in einem eingebetteten Rahmen nur mit, wenn beide unter derselben Adresse laufen. Sonst braucht es ein eigenes Fenster.
        return view('auth.logged-out', ['url' => $url, 'embed' => parse_url($url, PHP_URL_HOST) === $request->getHost()]);
    }

    private static function synologyLogout(): ?string
    {
        return \App\Support\Oidc::synologyLogoutUrl(url('/auth/callback'));
    }
}
