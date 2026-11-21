<?php

namespace App\Http\Controllers;

use App\Models\User;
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
            Audit::log('user', null, 'sso_failed', ['reason' => ['from' => null, 'to' => mb_substr($e->getMessage(), 0, 120)]]);

            return $this->fail($e instanceof \RuntimeException ? $e->getMessage() : 'Die Anmeldung über '.Oidc::displayName().' ist fehlgeschlagen.');
        }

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
            $user = $existing ?? new User(['username' => $p['username'], 'is_local' => false]);
            $user->oidc_sub = $p['sub'];
        }
        if ($user->is_local) {
            return $this->fail('Dieses Konto kann nicht über SSO angemeldet werden.');
        }
        if ($user->locked_at) {
            return $this->fail('Dieses Konto ist gesperrt.');
        }
        $isNew = ! $user->exists;
        $user->forceFill(['name' => $p['name'], 'email' => $p['email'] ?? $user->email, 'tier' => $tier, 'platform_groups' => $p['groups'], 'last_login_at' => now()])->save();
        if ($isNew) {
            Audit::log('user', (string) $user->id, 'created', ['username' => ['from' => null, 'to' => $user->username], 'via' => ['from' => null, 'to' => 'sso']]);
            $this->linkPerson($user);
        }

        Auth::login($user);
        $request->session()->regenerate();
        Audit::log('user', (string) $user->id, 'login_sso', ['tier' => ['from' => null, 'to' => $tier]]);

        return redirect()->to($flow['back'] ?: route('home'));
    }

    /** Neues Konto mit einer Person verknüpfen, wenn deren E-Mail-Adresse eindeutig übereinstimmt. */
    private function linkPerson(User $user): void
    {
        if (! $user->email) {
            return;
        }
        $ids = DB::table('people_contacts as c')->join('people_persons as p', 'p.id', '=', 'c.person_id')->where('c.type', 'email')->whereRaw('lower(c.value) = ?', [Str::lower($user->email)])
            ->whereNull('p.deleted_at')->whereNull('p.user_id')->distinct()->pluck('p.id');
        if ($ids->count() === 1) {
            DB::table('people_persons')->where('id', $ids->first())->update(['user_id' => $user->id, 'updated_at' => now()]);
            Audit::log('people_person', (string) $ids->first(), 'linked_user', ['user' => ['from' => null, 'to' => (string) $user->id]]);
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
