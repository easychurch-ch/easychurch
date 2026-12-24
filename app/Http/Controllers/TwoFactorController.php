<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Impersonation;
use App\Support\LoginGuard;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Mein Profil → Zweiter Faktor: einrichten, neu einrichten, ausschalten. Immer mit dem aktuellen Passwort bestätigt. */
class TwoFactorController extends Controller
{
    /** Sitzung: vorgeschlagenes Geheimnis, solange es noch nicht bestätigt ist (verschlüsselt) */
    private const DRAFT = 'second_factor_draft';

    public function setup(Request $request): View
    {
        $user = $this->account($request);
        if (! $request->session()->has(self::DRAFT)) {
            $request->session()->put(self::DRAFT, Crypt::encryptString(TwoFactor::newSecret()));
        }
        $secret = Crypt::decryptString($request->session()->get(self::DRAFT));

        return view('account.second-factor', ['active' => TwoFactor::active($user), 'secret' => $secret, 'qr' => TwoFactor::qrSvg($user, $secret)]);
    }

    /** Einschalten: Der erste Code beweist, dass die App richtig eingerichtet ist. Danach erscheinen einmalig die Notfallcodes. */
    public function enable(Request $request): View|RedirectResponse
    {
        $user = $this->account($request);
        $draft = $request->session()->get(self::DRAFT);
        if (! $draft) {
            return redirect()->route('account.second-factor');
        }
        $d = $request->validate(['password' => ['required', 'string', 'max:200'], 'code' => ['required', 'string', 'max:20'], 'current_code' => ['nullable', 'string', 'max:40']],
            ['password.*' => 'Bitte dein Passwort eingeben.', 'code.*' => 'Bitte den Code aus der App eingeben.']);
        $secret = Crypt::decryptString($draft);
        $step = TwoFactor::matches($secret, (string) preg_replace('/\s+/', '', $d['code']));
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'Dieser Code stimmt nicht. Prüfe, ob die Uhr deines Handys richtig geht, und nimm den nächsten Code.']);
        }
        $this->confirm($user, $d['password'], TwoFactor::active($user) ? (string) ($d['current_code'] ?? '') : null, 'password', 'current_code');
        $codes = TwoFactor::enable($user, $secret, $step);
        $request->session()->forget(self::DRAFT);

        return view('account.second-factor-codes', ['codes' => $codes]);
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $this->account($request);
        $d = $request->validate(['tf_password' => ['required', 'string', 'max:200'], 'tf_code' => ['required', 'string', 'max:40']],
            ['tf_password.*' => 'Bitte dein Passwort eingeben.', 'tf_code.*' => 'Bitte den Code eingeben.']);
        $this->confirm($user, $d['tf_password'], $d['tf_code'], 'tf_password', 'tf_code');
        TwoFactor::disable($user);

        return redirect()->route('account')->with('status', 'Zweiter Faktor ausgeschaltet.');
    }

    private function account(Request $request): User
    {
        abort_if(Impersonation::active() || ! TwoFactor::available($request->user()), 403, 'Dieses Konto meldet sich nicht mit einem Passwort an.');

        return $request->user();
    }

    /** Passwort und, falls schon ein zweiter Faktor besteht, dessen Code prüfen. Fehlversuche werden gebremst. */
    private function confirm(User $user, string $password, ?string $code, string $passwordField, string $codeField): void
    {
        $keys = ['confirm' => (string) $user->id];
        if ($wait = LoginGuard::wait($keys)) {
            throw ValidationException::withMessages([$passwordField => LoginGuard::message($wait)]);
        }
        $error = match (true) {
            ! Hash::check($password, (string) $user->password) => [$passwordField => 'Das Passwort stimmt nicht.'],
            $code !== null && ! TwoFactor::verify($user, $code) => [$codeField => 'Dieser Code stimmt nicht oder ist abgelaufen.'],
            default => null,
        };
        if ($error) {
            LoginGuard::failed($keys);
            throw ValidationException::withMessages($error);
        }
        LoginGuard::clear($keys);
    }
}
