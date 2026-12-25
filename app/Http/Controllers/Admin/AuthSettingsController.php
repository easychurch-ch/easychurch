<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use App\Support\Synology;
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
        \App\Support\AdminAccess::view('admin.auth');
        $s = [];
        foreach (['registration_open', 'password_min', 'sso_provider', 'oidc_issuer', 'oidc_client_id', 'oidc_admin_group', 'oidc_community_group', 'oidc_groups_claim', 'sso_display_name'] as $k) {
            $s[$k] = self::get($k);
        }

        $s['email_confirmation'] = self::emailConfirmation();
        $s['notify_role_change'] = (bool) self::get('notify_role_change', false);
        $s['synology_embed'] = (bool) self::get('synology_embed', false);
        $s['synology_url'] = self::get('synology_url');
        $s['synology_api_user'] = self::get('synology_api_user');
        $s['synology_menu_label'] = self::get('synology_menu_label');
        $s['synology_services'] = Synology::selected();
        $s['synology_service_labels'] = (array) self::get('synology_service_labels', []);

        // Synology-Dienste: nur prüfen, wenn SSO eingerichtet ist (?check=1 prüft neu statt aus dem Zwischenspeicher)
        $synology = Synology::ssoActive() ? ['base' => Synology::baseUrl(), 'running' => Synology::running(request()->boolean('check'))] : null;

        return view('admin.auth', ['s' => $s, 'hasSecret' => (bool) self::get('oidc_client_secret'), 'redirect' => url('/auth/callback'), 'synology' => $synology,
            'synologyUsers' => \App\Support\SynologyUsers::available(), 'hasSynologyPassword' => (bool) self::get('synology_api_password')]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.auth');
        $d = $request->validate([
            'password_min' => ['required', 'integer', 'min:8', 'max:64'], 'sso_provider' => ['required', 'in:none,oidc'],
            'oidc_issuer' => ['nullable', 'url', 'max:255'], 'oidc_client_id' => ['nullable', 'string', 'max:255'], 'oidc_client_secret' => ['nullable', 'string', 'max:500'],
            'oidc_community_group' => ['nullable', 'string', 'max:120'], 'oidc_admin_group' => ['nullable', 'string', 'max:120'],
            'sso_display_name' => ['nullable', 'string', 'max:80'], 'oidc_groups_claim' => ['nullable', 'string', 'max:60'],
            'synology_url' => ['nullable', 'url', 'max:255'], 'synology_menu_label' => ['nullable', 'string', 'max:40'], 'synology_services' => ['nullable', 'array'], 'synology_services.*' => ['string', 'in:'.implode(',', array_keys(Synology::SERVICES))],
            'synology_api_user' => ['nullable', 'string', 'max:64'], 'synology_api_password' => ['nullable', 'string', 'max:255'],
            'synology_service_labels' => ['nullable', 'array'], 'synology_service_labels.*' => ['nullable', 'string', 'max:40'],
        ], ['password_min.min' => 'Das Passwort braucht mindestens 8 Zeichen Mindestlänge.']);
        Settings::set(self::NS, 'registration_open', $request->boolean('registration_open'));
        Settings::set(self::NS, 'email_confirmation', $request->boolean('email_confirmation'));
        Settings::set(self::NS, 'notify_role_change', $request->boolean('notify_role_change'));
        if ($request->has('synology_present')) {   // Abschnitt nur sichtbar, wenn SSO eingerichtet ist
            Settings::set(self::NS, 'synology_embed', $request->boolean('synology_embed'));
            Settings::set(self::NS, 'synology_url', isset($d['synology_url']) ? rtrim(trim($d['synology_url']), '/') : null);
            Settings::set(self::NS, 'synology_menu_label', trim((string) ($d['synology_menu_label'] ?? '')) ?: null);
            Settings::set(self::NS, 'synology_services', array_values(array_unique($d['synology_services'] ?? [])));
            \App\Support\CustomMenu::followSynologyOrder();
            // eigene Namen der Dienste im Menü (leer = Standardname); nur bekannte Dienste
            $labels = array_filter(array_map(fn ($v) => trim((string) $v), array_intersect_key($d['synology_service_labels'] ?? [], Synology::SERVICES)), fn ($v) => $v !== '');
            Settings::set(self::NS, 'synology_service_labels', $labels ?: null);
        }
        if ($request->has('synology_users_present')) {   // DSM-Konto zum Auslesen der Synology-Benutzer
            $account = trim((string) ($d['synology_api_user'] ?? '')) ?: null;
            Settings::set(self::NS, 'synology_api_user', $account);
            if (! $account) {
                Settings::set(self::NS, 'synology_api_password', null, sensitive: true);   // ohne Konto auch kein Passwort behalten
            } elseif (! empty($d['synology_api_password'])) {
                Settings::set(self::NS, 'synology_api_password', Crypt::encryptString($d['synology_api_password']), sensitive: true);
            }
        }
        foreach (['password_min', 'sso_provider', 'oidc_issuer', 'oidc_client_id', 'oidc_community_group', 'oidc_admin_group', 'oidc_groups_claim', 'sso_display_name'] as $k) {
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
