<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Systemadministration → Anmeldung & SSO (admin.auth): Selbst-Registrierung, Passwort-Regeln und die Angaben
 * für Single Sign-On (OIDC, z. B. Synology SSO Server). Die Anmeldung über SSO selbst folgt in einem eigenen Schritt;
 * die Angaben werden schon jetzt gespeichert (das Secret verschlüsselt).
 */
class AuthSettingsController extends Controller
{
    private const NS = 'auth';

    public static function get(string $key, mixed $default = null): mixed
    {
        return Settings::get(self::NS, $key, $default);
    }

    /** Muss die E-Mail-Adresse bestätigt werden, bevor ein Konto mit einer Person verknüpft wird? Standard: ja (nur zum Testen ausschalten). */
    public static function emailConfirmation(): bool
    {
        return (bool) self::get('email_confirmation', true);
    }

    public function index(): View
    {
        Gate::authorize('admin.auth');
        $s = [];
        foreach (['registration_open', 'password_min', 'sso_provider', 'oidc_issuer', 'oidc_client_id', 'oidc_staff_group', 'oidc_admin_group', 'oidc_community_group', 'oidc_groups_claim', 'sso_display_name'] as $k) {
            $s[$k] = self::get($k);
        }

        $s['email_confirmation'] = self::emailConfirmation();
        $s['notify_role_change'] = (bool) self::get('notify_role_change', false);

        return view('admin.auth', ['s' => $s, 'hasSecret' => (bool) self::get('oidc_client_secret'), 'redirect' => url('/auth/callback')]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.auth');
        $d = $request->validate([
            'password_min' => ['required', 'integer', 'min:8', 'max:64'], 'sso_provider' => ['required', 'in:none,oidc'],
            'oidc_issuer' => ['nullable', 'url', 'max:255'], 'oidc_client_id' => ['nullable', 'string', 'max:255'], 'oidc_client_secret' => ['nullable', 'string', 'max:500'],
            'oidc_community_group' => ['nullable', 'string', 'max:120'], 'oidc_staff_group' => ['nullable', 'string', 'max:120'], 'oidc_admin_group' => ['nullable', 'string', 'max:120'],
            'sso_display_name' => ['nullable', 'string', 'max:80'], 'oidc_groups_claim' => ['nullable', 'string', 'max:60'],
        ], ['password_min.min' => 'Das Passwort braucht mindestens 8 Zeichen Mindestlänge.']);
        Settings::set(self::NS, 'registration_open', $request->boolean('registration_open'));
        Settings::set(self::NS, 'email_confirmation', $request->boolean('email_confirmation'));
        Settings::set(self::NS, 'notify_role_change', $request->boolean('notify_role_change'));
        foreach (['password_min', 'sso_provider', 'oidc_issuer', 'oidc_client_id', 'oidc_community_group', 'oidc_staff_group', 'oidc_admin_group', 'oidc_groups_claim', 'sso_display_name'] as $k) {
            $v = $d[$k] ?? null;
            if ($k === 'oidc_issuer' && $v) {
                // Wer die ganze Well-known-Adresse einfügt, meint die Basis davor
                $v = rtrim(preg_replace('#/\.well-known/openid-configuration/?$#', '', trim($v)), '/');
            }
            Settings::set(self::NS, $k, $v);
        }
        if (! empty($d['oidc_client_secret'])) {
            Settings::set(self::NS, 'oidc_client_secret', Crypt::encryptString($d['oidc_client_secret']), sensitive: true); // verschlüsselt, im Protokoll ***
        }

        return back()->with('status', 'Gespeichert.');
    }

    /** Entschlüsseltes Secret für den SSO-Login (folgt); null, wenn nicht gesetzt oder APP_KEY gewechselt. */
    public static function secret(): ?string
    {
        try {
            return ($v = self::get('oidc_client_secret')) ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null;
        }
    }
}
