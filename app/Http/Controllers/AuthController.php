<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Anmeldung mit Benutzername und Passwort (vorerst nur der eingebaute Admin; SSO folgt). */
class AuthController extends Controller
{
    /** Anmeldeseite: nur Single Sign-On. Ist SSO nicht eingerichtet, geht es direkt zur System-Anmeldung. */
    public function show(): View|RedirectResponse
    {
        return \App\Support\Oidc::enabled() ? view('auth.login') : redirect()->route('syslogin');
    }

    /** System-Anmeldung (Benutzername und Passwort) für den eingebauten Administrator und Notfälle – nicht für Mitarbeitende. */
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

        // Höchstens 5 Versuche pro Minute je Benutzername und IP
        $key = 'login:'.Str::lower($data['username']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['username' => 'Zu viele Versuche. Bitte in '.RateLimiter::availableIn($key).' Sekunden nochmals.']);
        }

        \App\Support\LocalAdmin::syncFromConfig($data['username']);   // Passwort aus easychurch.cnf übernehmen und dort leeren
        if (! Auth::attempt(['username' => $data['username'], 'password' => $data['password']])) {
            RateLimiter::hit($key, 60);
            Audit::log('user', null, 'login_failed', ['username' => $data['username']]);
            throw ValidationException::withMessages(['username' => 'Benutzername oder Passwort stimmt nicht.']);
        }

        RateLimiter::clear($key);
        if ($request->user()->locked_at) {
            Auth::logout();
            throw ValidationException::withMessages(['username' => 'Dieses Konto ist gesperrt.']);
        }
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();

        // Anmelde-Menü oben rechts: zurück auf die Seite, auf der man war (nur Pfade dieser App)
        $back = (string) $request->input('back', '');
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
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
