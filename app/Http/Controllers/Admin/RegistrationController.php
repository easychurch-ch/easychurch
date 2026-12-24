<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Registrierung: Stimmen Vorname, Nachname und E-Mail mit genau einer Person überein, wird sofort ein Konto angelegt, mit der Person
 * verknüpft und ein Bestätigungslink gemailt (danach Passwort setzen). Alles andere landet beim Sekretariat. Öffentliches Formular (wenn eingeschaltet unter Anmeldung & SSO) und Verwaltung
 * (Freischalten legt ein Konto mit vorläufigem Passwort an, das nur einmal angezeigt wird).
 */
class RegistrationController extends Controller
{
    public function form(): View
    {
        return view('register', ['open' => Settings::get('auth', 'registration_open', false), 'sent' => session('sent')]);
    }

    public function submit(Request $request): RedirectResponse
    {
        abort_unless(Settings::get('auth', 'registration_open', false), 404);
        if ($request->filled('website')) { // Honeypot
            return redirect()->route('register');
        }
        $d = $request->validate(['first_name' => ['required', 'string', 'max:120'], 'last_name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'not_regex:/[<>"\\\\\s]/', 'max:190'],
            'username' => ['nullable', 'regex:/^[A-Za-z0-9._-]{2,32}$/'], 'message' => ['nullable', 'string', 'max:2000']],
            ['first_name.required' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.', 'last_name.required' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.', 'email.*' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.',
                'username.regex' => 'Benutzername: 2–32 Zeichen, Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich.']);
        $id = (string) Str::uuid7();
        DB::table('core_registrations')->insert(['id' => $id, 'first_name' => trim($d['first_name']), 'last_name' => trim($d['last_name']), 'email' => $d['email'], 'username' => $d['username'] ?? null,
            'message' => $d['message'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'created', ['email' => ['from' => null, 'to' => $d['email']]]);
        $direct = $this->autoLink($id, $d);
        if ($direct) {
            return redirect()->to($direct); // Bestätigung ausgeschaltet (Test): gleich Passwort wählen
        }

        // Gleiche Antwort in jedem Fall, damit man nicht herausfinden kann, wer in der Datenbank steht.
        return redirect()->route('register')->with('sent', true);
    }

    /** Personen mit diesem Namen und dieser E-Mail, die noch kein benutztes Konto haben. @return \Illuminate\Support\Collection<int, string> */
    private static function matches(string $first, string $last, string $email): \Illuminate\Support\Collection
    {
        return DB::table('people_persons as p')->join('people_contacts as c', 'c.person_id', '=', 'p.id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->whereNull('p.deleted_at')->where('p.status', '<>', 'anonymized')
            // noch ohne Konto, oder mit einem Konto, das eine Regel still angelegt hat und das noch niemand benutzt
            ->where(fn ($q) => $q->whereNull('p.user_id')->orWhere(fn ($w) => $w->where('u.auto_created', true)->whereNull('u.password')->whereNull('u.oidc_sub')))
            ->where('c.type', 'email')->whereRaw('lower(c.value) = ?', [Str::lower(trim($email))])
            ->whereRaw('lower(trim(p.first_name)) = ?', [mb_strtolower(trim($first))])
            ->whereRaw('lower(trim(p.last_name)) = ?', [mb_strtolower(trim($last))])
            ->distinct()->pluck('p.id');
    }

    /** Nicht von selbst verknüpfen: Die Person hat besondere Rechte, oder ihre Adresse stammt frisch von einer Gruppenleitung. */
    private static function needsCheck(string $personId, string $email): bool
    {
        return \App\Support\AccessLevel::isElevated($personId) || \App\Support\PersonMatch::emailUnverified($personId, $email);
    }

    /** Genau eine Person mit diesem Namen und dieser E-Mail, noch ohne Konto und ohne besondere Rechte → Konto anlegen, verknüpfen, Link mailen. */
    private function autoLink(string $registrationId, array $d): ?string
    {
        $email = Str::lower(trim($d['email']));
        $persons = self::matches($d['first_name'], $d['last_name'], $email);
        if ($persons->count() !== 1) {
            return null; // unbekannt oder mehrdeutig: das Sekretariat entscheidet
        }
        $personId = $persons->first();
        if (self::needsCheck($personId, $email)) {
            return null; // besondere Rechte oder frisch geänderte Adresse: das Sekretariat entscheidet
        }
        $base = preg_replace('/[^a-z0-9._-]/', '', strtolower(($d['username'] ?? '') ?: "{$d['first_name']}.{$d['last_name']}")) ?: 'benutzer';
        $name = $base;
        for ($i = 2; User::where('username', $name)->exists(); $i++) {
            $name = $base.$i;
        }

        $user = null;
        $reused = false;
        try {
            DB::transaction(function () use ($name, $d, $email, $personId, $registrationId, &$user, &$reused) {
                // Ohne Passwort und unbestätigt: beides folgt erst über den Link im E-Mail. Die Stufe kommt von der verknüpften Person.
                $existingId = DB::table('people_persons')->where('id', $personId)->value('user_id');
                if ($existingId) {
                    $reused = true;   // von den Regeln angelegtes Konto: übernehmen, nur noch bestätigen und Passwort wählen
                    $user = User::findOrFail($existingId);
                    $name = $user->username;
                    $user->forceFill(['email' => $user->email ?: $email, 'email_verified_at' => null])->save();
                } else {
                    $user = new User;
                    $user->forceFill(['username' => $name, 'name' => trim("{$d['first_name']} {$d['last_name']}"), 'email' => $email, 'tier' => 'community', 'level' => 'visitor', 'email_verified_at' => null, 'password' => null])->save();
                }
                \App\Support\AccessLevel::apply($user);
                DB::table('people_persons')->where('id', $personId)->update(['user_id' => $user->id, 'updated_at' => now()]);
                DB::table('core_registrations')->where('id', $registrationId)->update(['status' => 'linked', 'user_id' => $user->id, 'decided_at' => now(), 'updated_at' => now()]);
                Audit::log('core_registration', $registrationId, 'linked', ['username' => ['from' => null, 'to' => $name], 'person' => ['from' => null, 'to' => $personId]]);
            });
            $name = $user->username;
            $url = URL::temporarySignedRoute('register.complete', now()->addDays(3), ['id' => $user->id]);
            if (! AuthSettingsController::emailConfirmation() && ! app()->isProduction()) {
                return $url; // Test ohne Bestätigungsmail: der Link führt direkt zum Passwort. Im Betrieb geht er immer per E-Mail an die Adresse
            }
            if (! \App\Support\MailSettings::configured()) {
                throw new \RuntimeException('Kein E-Mail-Versand eingerichtet.');   // die Anfrage geht ans Sekretariat
            }
            $site = site_name();
            Mail::raw("Hallo {$user->name}\n\nDu hast dich für {$site} registriert. Bitte bestätige deine E-Mail-Adresse und wähle dein Passwort:\n\n{$url}\n\nDein Benutzername ist: {$name}\nDer Link ist 3 Tage gültig.\n\nWenn du dich nicht registriert hast, kannst du diese Nachricht ignorieren – ohne Klick auf den Link passiert nichts.",
                function ($m) use ($email, $site) {
                    \App\Support\MailTestMode::registration($m);
                    $m->to($email)->subject("Registrierung bei {$site}: E-Mail bestätigen und Passwort wählen");
                });
        } catch (\Throwable $e) {
            // Mail nicht zustellbar o. ä.: nichts verknüpft lassen, das Sekretariat prüft die Anfrage
            if ($user) {
                DB::table('core_registrations')->where('id', $registrationId)->update(['status' => 'pending', 'user_id' => null, 'decided_at' => null]);
                if (! $reused) {
                    DB::table('people_persons')->where('id', $personId)->update(['user_id' => null]);
                    $user->delete();
                }
            }
        }

        return null;
    }

    /** Link aus dem E-Mail: bestätigt die Adresse, danach darf die Person ihr Passwort setzen (solange noch keines gesetzt ist). */
    public function complete(Request $request, string $id): View|RedirectResponse
    {
        $user = $this->linkedUser($id);
        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => 'Dieser Link ist nicht mehr gültig. Wenn du schon ein Passwort hast, melde dich an; sonst registriere dich bitte neu.']);
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
            Audit::log('user', (string) $user->id, 'email_verified');
        }

        return view('auth.set-password', ['user' => $user]);
    }

    public function completeSave(Request $request, string $id): RedirectResponse
    {
        $user = $this->linkedUser($id);
        abort_unless($user, 404);
        $d = $request->validate(['password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()]],
            ['password.confirmed' => 'Die beiden Passwörter stimmen nicht überein.', 'password.*' => 'Bitte ein Passwort mit mindestens 10 Zeichen, Buchstaben und Ziffern wählen.']);
        $user->forceFill(['password' => $d['password'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        Audit::log('user', (string) $user->id, 'password_set');   // nie das Passwort selbst protokollieren
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', 'Willkommen! Dein Passwort ist gesetzt.');
    }

    /** Konto aus einer automatischen Registrierung, das noch kein Passwort hat. */
    private function linkedUser(string $id): ?User
    {
        $user = User::find($id);
        if (! $user || $user->password !== null || $user->oidc_sub !== null || ! DB::table('core_registrations')->where(['user_id' => $user->id, 'status' => 'linked'])->exists()) {
            return null;
        }

        return $user;
    }

    public function index(): View
    {
        Gate::authorize('admin.users');

        $pending = DB::table('core_registrations')->where('status', 'pending')->orderBy('created_at')->get();

        return view('admin.registrations', [
            'pending' => $pending,
            'check' => $pending->filter(fn ($r) => self::matches($r->first_name, $r->last_name, $r->email)->contains(fn ($p) => self::needsCheck($p, $r->email)))->pluck('id')->all(),
            'done' => DB::table('core_registrations as r')->leftJoin('users as u', 'u.id', '=', 'r.decided_by')->where('r.status', '<>', 'pending')->orderByDesc('r.decided_at')->limit(50)->get(['r.*', 'u.username as decided_name']),
            'open' => (bool) Settings::get('auth', 'registration_open', false),
        ]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $r = DB::table('core_registrations')->where(['id' => $id, 'status' => 'pending'])->first() ?? abort(404);
        $tier = $request->validate(['tier' => ['required', 'in:community,staff']])['tier'];
        $base = preg_replace('/[^a-z0-9._-]/', '', strtolower($r->username ?: "{$r->first_name}.{$r->last_name}")) ?: 'benutzer';
        $name = $base;
        for ($i = 2; User::where('username', $name)->exists(); $i++) {
            $name = $base.$i;
        }
        $pw = Str::password(12, symbols: false);
        $user = User::create(['username' => $name, 'name' => trim("{$r->first_name} {$r->last_name}"), 'email' => $r->email, 'password' => $pw, 'tier' => $tier]);
        $user->forceFill(['email_verified_at' => now(), 'level' => $tier === 'staff' ? 'staff' : 'member'])->save();   // vom Sekretariat geprüft
        DB::table('core_registrations')->where('id', $id)->update(['status' => 'approved', 'user_id' => $user->id, 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'approved', ['username' => ['from' => null, 'to' => $name], 'tier' => ['from' => null, 'to' => $tier]]);

        // Das Passwort wird nur jetzt angezeigt (Flash), nie gespeichert oder protokolliert.
        return back()->with('status', "Zugang erstellt: Benutzer «{$name}», vorläufiges Passwort «{$pw}». Bitte der Person mitteilen (wird nur jetzt angezeigt).");
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        DB::table('core_registrations')->where(['id' => $id, 'status' => 'pending'])->update(['status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'discarded', ['status' => ['from' => 'pending', 'to' => 'rejected']]);

        return back()->with('status', 'Registrierung abgelehnt.');
    }
}
