<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
