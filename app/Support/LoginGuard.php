<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Bremst das Durchprobieren von Passwörtern: Fehlversuche zählen pro Adresse mit Benutzername, pro Benutzername (über alle Adressen) und
 * pro Adresse (über alle Benutzernamen). Ist die Grenze erreicht, verdoppelt sich die Wartezeit mit jedem weiteren Fehlversuch.
 * Damit niemand ein Konto von aussen aussperren kann, zählt ein Browser, in dem man sich schon einmal angemeldet hat (Cookie), für sich allein.
 */
class LoginGuard
{
    private const COOKIE = 'ec_device';

    /** Art → [freie Fehlversuche, längste Wartezeit in Sekunden] */
    private const LIMITS = ['pair' => [5, 900], 'account' => [15, 900], 'address' => [50, 900], 'device' => [5, 900], 'code' => [5, 900], 'confirm' => [5, 900]];

    /** Fehlversuche verfallen nach dieser Zeit */
    private const MEMORY = 6 * 3600;

    /** @return array<string, string> Art → Schlüssel der Zähler für diese Anmeldung */
    public static function loginKeys(Request $request, string $username): array
    {
        $name = Str::lower(trim($username));
        if ($device = self::device($request, $name)) {
            return ['device' => $device];
        }

        return ['pair' => $name.'|'.$request->ip(), 'account' => $name, 'address' => (string) $request->ip()];
    }

    /** Verbleibende Wartezeit in Sekunden (0 = darf). @param array<string, string> $keys */
    public static function wait(array $keys): int
    {
        $until = 0;
        foreach ($keys as $kind => $key) {
            $until = max($until, (int) Cache::get(self::name($kind, $key).':until', 0));
        }

        return max(0, $until - now()->timestamp);
    }

    /** @param array<string, string> $keys */
    public static function failed(array $keys): void
    {
        foreach ($keys as $kind => $key) {
            [$free, $max] = self::LIMITS[$kind];
            $over = RateLimiter::hit(self::name($kind, $key), self::MEMORY) - $free;
            if ($over >= 0) {
                $wait = min($max, 60 * 2 ** min($over, 10));
                Cache::put(self::name($kind, $key).':until', now()->timestamp + $wait, $wait);
            }
        }
    }

    /** Nach einer erfolgreichen Anmeldung; der Zähler der Adresse bleibt, sonst liesse er sich mit einem eigenen Konto zurücksetzen. @param array<string, string> $keys */
    public static function clear(array $keys): void
    {
        foreach (array_diff_key($keys, ['address' => true]) as $kind => $key) {
            RateLimiter::clear(self::name($kind, $key));
            Cache::forget(self::name($kind, $key).':until');
        }
    }

    public static function message(int $seconds): string
    {
        return 'Zu viele Versuche. Bitte in '.($seconds > 90 ? ceil($seconds / 60).' Minuten' : $seconds.' Sekunden').' nochmals.';
    }

    /** Diesen Browser für das Konto merken (verschlüsseltes Cookie, ein Jahr; gilt nicht als Anmeldung). */
    public static function remember(User $user): void
    {
        $id = Str::random(32);
        Cookie::queue(self::COOKIE, $id.'|'.self::sign($id, Str::lower($user->username)), 365 * 24 * 60);
    }

    private static function device(Request $request, string $username): ?string
    {
        $value = $request->cookie(self::COOKIE);
        [$id, $signature] = array_pad(explode('|', is_string($value) ? $value : '', 2), 2, '');

        return $id !== '' && hash_equals(self::sign($id, $username), $signature) ? $id : null;
    }

    private static function sign(string $id, string $username): string
    {
        return hash_hmac('sha256', $id.'|'.$username, 'login-device|'.config('app.key'));
    }

    private static function name(string $kind, string $key): string
    {
        return "login-{$kind}:".hash('sha256', $key);
    }
}
