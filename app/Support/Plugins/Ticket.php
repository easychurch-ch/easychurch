<?php

namespace App\Support\Plugins;

use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Start-Ticket: meldet eine Person im Plugin an, ohne eigenes Passwort. Ein JWT (HS256), signiert mit dem Geheimnis des Plugins,
 * 60 Sekunden gültig und nur einmal verwendbar (jti). Inhalt: wer die Person ist (ID, Name, E-Mail, Stufe), ihre Rechte im Plugin
 * und – falls der Administrator eine Identität angenommen hat – wer das ist.
 *
 * Das Plugin prüft die Signatur selbst und merkt sich die jti, oder es löst das Ticket über die Plugin-API ein
 * (POST /api/plugin/v1/ticket), dann prüft easychurch die einmalige Verwendung.
 */
final class Ticket
{
    public const TTL = 60;

    public static function issue(object $plugin, User $user): string
    {
        $now = time();
        $claims = ['iss' => url('/'), 'aud' => $plugin->id, 'sub' => (string) $user->id, 'iat' => $now, 'exp' => $now + self::TTL, 'jti' => Str::random(32),
            'user' => self::userPayload($plugin, $user)];
        if ($admin = Impersonation::impersonator()) {
            $claims['impersonated_by'] = ['id' => $admin->id, 'name' => $admin->name];
        }

        return self::encode($claims, Plugins::secret($plugin));
    }

    /** Angaben zu einer Person, wie sie das Plugin sieht (Scope user:self / users:read). @return array<string, mixed> */
    public static function userPayload(object $plugin, User $user): array
    {
        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
            'level' => $user->tier === 'admin' ? 'admin' : ($user->level ?? 'visitor'),
            'active' => $user->locked_at === null,
            'permissions' => Plugins::userPermissions($plugin, $user),
        ];
    }

    /** Signatur, Empfänger und Ablauf prüfen. @return array<string, mixed>|null Inhalt oder null */
    public static function verify(object $plugin, string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::b64d($h), true);
        if (($header['alg'] ?? null) !== 'HS256' || ! hash_equals(self::b64(hash_hmac('sha256', "{$h}.{$p}", Plugins::secret($plugin), true)), $s)) {
            return null;
        }
        $claims = json_decode(self::b64d($p), true);
        if (! is_array($claims) || ($claims['aud'] ?? null) !== $plugin->id || (int) ($claims['exp'] ?? 0) < time() || empty($claims['jti'])) {
            return null;
        }

        return $claims;
    }

    /** Prüfen und als verwendet markieren (zweites Einlösen schlägt fehl). @return array<string, mixed>|null */
    public static function redeem(object $plugin, string $token): ?array
    {
        $claims = self::verify($plugin, $token);
        if (! $claims || ! Cache::add('plugin-ticket:'.$plugin->id.':'.$claims['jti'], 1, self::TTL + 60)) {
            return null;
        }

        return $claims;
    }

    /** @param array<string, mixed> $claims */
    public static function encode(array $claims, string $secret): string
    {
        $h = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $p = self::b64(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return "{$h}.{$p}.".self::b64(hash_hmac('sha256', "{$h}.{$p}", $secret, true));
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function b64d(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
