<?php

namespace App\Support;

use App\Http\Controllers\Admin\AuthSettingsController as S;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * OpenID Connect (Authorization Code mit PKCE) für den SSO-Login, z. B. Synology SSO Server.
 * Die Tokens kommen direkt vom Token-Endpunkt über TLS; geprüft werden Aussteller (iss), Zielgruppe (aud), Ablauf (exp) und nonce.
 * Die Gruppen/Angaben der Person stammen aus dem ID-Token und dem Userinfo-Endpunkt. Nie Tokens oder Secrets protokollieren.
 */
class Oidc
{
    public static function enabled(): bool
    {
        return S::get('sso_provider') === 'oidc' && S::get('oidc_issuer') && S::get('oidc_client_id') && S::secret();
    }

    public static function displayName(): string
    {
        return (string) (S::get('sso_display_name') ?: 'Single Sign-On');
    }

    /** Konfiguration des Anbieters (.well-known/openid-configuration), eine Stunde zwischengespeichert. */
    public static function discovery(): array
    {
        $issuer = rtrim(preg_replace('#/\.well-known/openid-configuration/?$#', '', (string) S::get('oidc_issuer')), '/');
        $doc = Cache::remember('oidc.discovery.'.md5($issuer), 3600, function () use ($issuer) {
            $r = Http::timeout(10)->acceptJson()->get($issuer.'/.well-known/openid-configuration');
            if (! $r->ok() || ! is_array($r->json())) {
                throw new RuntimeException('Der Anbieter ist nicht erreichbar oder liefert keine OIDC-Konfiguration.');
            }

            return $r->json();
        });
        foreach (['authorization_endpoint', 'token_endpoint'] as $k) {
            if (empty($doc[$k])) {
                throw new RuntimeException("Die OIDC-Konfiguration des Anbieters enthält kein {$k}.");
            }
        }

        return $doc;
    }

    /**
     * Adresse, die die Person beim SSO Server der Synology abmeldet; null, wenn der Anbieter keine Synology ist.
     * Synology meldet dafür nichts in der OIDC-Konfiguration (kein end_session_endpoint). Verwendet wird derselbe Aufruf wie in Synologys eigenem
     * JavaScript (synoSSO-1.0.0.js, SYNOSSO.logout). Er leitet nicht zurück, sondern liefert eine leere Seite, die dem Elternfenster eine Nachricht schickt.
     */
    public static function synologyLogoutUrl(string $redirectUri): ?string
    {
        $issuer = rtrim(preg_replace('#/\.well-known/openid-configuration/?$#', '', trim((string) S::get('oidc_issuer'))), '/');
        if (! self::enabled() || ! preg_match('#^https?://.+/webman/sso$#', $issuer)) {
            return null;
        }

        return $issuer.'/SSOOauth.cgi?'.http_build_query([
            'scope' => 'user_id', 'redirect_uri' => $redirectUri, 'synossoJSSDK' => 'true', 'app_id' => S::get('oidc_client_id'), 'method' => 'logout',
        ]);
    }

    /** Gewünschte Scopes, soweit der Anbieter sie kennt (Synology kennt z. B. kein «profile»). */
    private static function scopes(array $doc): string
    {
        $want = ['openid', 'profile', 'email', 'groups'];
        $supported = (array) ($doc['scopes_supported'] ?? []);

        return implode(' ', $supported ? array_values(array_intersect($want, $supported)) : $want);
    }


    /** @return array{url: string, state: string, nonce: string, verifier: string} */
    public static function start(string $redirectUri): array
    {
        $doc = self::discovery();
        $state = bin2hex(random_bytes(16));
        $nonce = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $url = $doc['authorization_endpoint'].(str_contains($doc['authorization_endpoint'], '?') ? '&' : '?').http_build_query([
            'response_type' => 'code', 'client_id' => S::get('oidc_client_id'), 'redirect_uri' => $redirectUri, 'scope' => self::scopes($doc),
            'state' => $state, 'nonce' => $nonce, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256',
        ]);

        return ['url' => $url, 'state' => $state, 'nonce' => $nonce, 'verifier' => $verifier];
    }

    /**
     * Code gegen Tokens tauschen und die Person ermitteln.
     *
     * @return array{sub: string, username: string, name: string, email: ?string, groups: list<string>}
     */
    public static function finish(string $code, string $redirectUri, string $verifier, string $nonce): array
    {
        $doc = self::discovery();
        $clientId = (string) S::get('oidc_client_id');
        $exchange = fn () => Http::timeout(20)->retry(2, 800, fn ($e) => $e instanceof \Illuminate\Http\Client\ConnectionException, throw: false)->asForm()->acceptJson()->withBasicAuth($clientId, (string) S::secret())->post($doc['token_endpoint'], [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri, 'client_id' => $clientId, 'code_verifier' => $verifier,
        ]);
        // Bei einem Verbindungsfehler bis zu zweimal wiederholen. Meldet der Anbieter selbst einen Serverfehler («server_error» oder 5xx; die Synology tut das beim ersten
        // Aufruf nach längerer Pause gelegentlich), kurz warten und den Austausch einmal wiederholen: Der Code ist dann noch nicht verbraucht. Andere Fehler (invalid_grant) nicht.
        $r = $exchange();
        if (! $r->ok() && ($r->status() >= 500 || $r->json('error') === 'server_error')) {
            usleep(1200000);
            $r = $exchange();
        }
        if (! $r->ok() || empty($r->json('id_token'))) {
            throw new OidcException('Der Anbieter hat die Anmeldung nicht bestätigt.', 'Token-Austausch: HTTP '.$r->status().' '.mb_substr((string) ($r->json('error') ?? ''), 0, 40).' '.mb_substr((string) ($r->json('error_description') ?? ''), 0, 90).(empty($r->json('id_token')) && $r->ok() ? ' (kein id_token in der Antwort)' : ''));
        }
        $claims = self::claims((string) $r->json('id_token'));
        $issuer = rtrim(preg_replace('#/\.well-known/openid-configuration/?$#', '', (string) S::get('oidc_issuer')), '/');
        $aud = (array) ($claims['aud'] ?? []);
        if (rtrim((string) ($claims['iss'] ?? ''), '/') !== rtrim((string) ($doc['issuer'] ?? $issuer), '/') && rtrim((string) ($claims['iss'] ?? ''), '/') !== $issuer) {
            throw new RuntimeException('Der Aussteller des Tokens stimmt nicht.');
        }
        if (! in_array($clientId, $aud, true)) {
            throw new RuntimeException('Das Token ist nicht für diese Anwendung ausgestellt.');
        }
        if ((int) ($claims['exp'] ?? 0) < time() - 60) {
            throw new RuntimeException('Das Token ist abgelaufen.');
        }
        if (! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new RuntimeException('Die Anmeldung gehört nicht zu dieser Sitzung.');
        }
        if (empty($claims['sub'])) {
            throw new RuntimeException('Das Token enthält keine Kennung der Person.');
        }

        // Userinfo ergänzt Name, E-Mail und Gruppen (viele Anbieter liefern sie nur dort)
        $info = [];
        if (! empty($doc['userinfo_endpoint']) && $r->json('access_token')) {
            $u = Http::timeout(10)->acceptJson()->withToken((string) $r->json('access_token'))->get($doc['userinfo_endpoint']);
            if ($u->ok() && is_array($u->json())) {
                $info = $u->json();
                if (isset($info['sub']) && (string) $info['sub'] !== (string) $claims['sub']) {
                    throw new RuntimeException('Die Angaben des Anbieters gehören nicht zur angemeldeten Person.');
                }
            }
        }
        $all = $info + $claims;
        $claimName = (string) (S::get('oidc_groups_claim') ?: 'groups');
        $groups = $all[$claimName] ?? [];
        $groups = is_array($groups) ? $groups : preg_split('/[,;]\s*/', (string) $groups);
        $username = (string) ($all['preferred_username'] ?? $all['username'] ?? $all['email'] ?? $claims['sub']);

        return [
            'sub' => (string) $claims['sub'], 'username' => mb_substr($username, 0, 64), 'name' => mb_substr((string) ($all['name'] ?? $username), 0, 120),
            'email' => ! empty($all['email']) ? mb_substr((string) $all['email'], 0, 190) : null, 'groups' => array_values(array_filter(array_map('strval', $groups))),
        ];
    }

    /** Nutzdaten (Claims) eines JWT lesen. */
    private static function claims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $json = count($parts) === 3 ? base64_decode(strtr($parts[1], '-_', '+/'), true) : false;
        $data = $json === false ? null : json_decode($json, true);
        if (! is_array($data)) {
            throw new RuntimeException('Das Token ist nicht lesbar.');
        }

        return $data;
    }

    /** Aus den Plattform-Gruppen: «admin» für die Admin-Gruppe, sonst «community» (Konto angelegt, Stufe aus der Person); null = kein Zugang. */
    public static function tierFor(array $groups): ?string
    {
        $has = fn (?string $g) => $g !== null && $g !== '' && in_array(mb_strtolower($g), array_map('mb_strtolower', $groups), true);
        if ($has(S::get('oidc_admin_group'))) {
            return 'admin';
        }
        $community = (string) S::get('oidc_community_group');
        if ($community === '' || $has($community)) {
            return 'community';       // «Gruppe Registriert»: erlaubt die Anmeldung (leer = jedes Konto). Die Rolle kommt aus den Regeln, nicht aus Anbieter-Gruppen
        }

        return null;
    }
}
