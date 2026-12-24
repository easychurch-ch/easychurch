<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Zweiter Faktor für Konten mit Passwort (eingebauter Administrator, registrierte Konten): sechsstelliger Code aus einer Authenticator-App
 * (TOTP, RFC 6238). Das Geheimnis liegt verschlüsselt in core_two_factor, die Notfallcodes nur als Hash. Bei SSO prüft der Anbieter.
 */
class TwoFactor
{
    private const PERIOD = 30;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function active(User $user): bool
    {
        return DB::table('core_two_factor')->where('user_id', $user->id)->exists();
    }

    /** Konten, die sich mit Passwort anmelden (nur sie brauchen hier einen zweiten Faktor). */
    public static function available(User $user): bool
    {
        return $user->is_local || $user->password !== null;
    }

    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    /**
     * Einschalten (der Code muss vorher mit matches() geprüft sein).
     *
     * @return list<string> Notfallcodes, nur jetzt lesbar
     */
    public static function enable(User $user, string $secret, int $step): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = implode('-', str_split(self::base32(random_bytes(10)), 4));
        }
        DB::table('core_two_factor')->updateOrInsert(['user_id' => $user->id], [
            'secret' => Crypt::encryptString($secret), 'last_step' => $step, 'recovery_codes' => json_encode(array_map(self::hash(...), $codes)), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::log('user', (string) $user->id, 'two_factor_enabled');

        return $codes;
    }

    public static function disable(User $user, string $via = 'account'): void
    {
        if (DB::table('core_two_factor')->where('user_id', $user->id)->delete()) {
            Audit::log('user', (string) $user->id, 'two_factor_disabled', ['via' => ['from' => null, 'to' => $via]]);
        }
    }

    public static function remainingCodes(User $user): int
    {
        return count(json_decode((string) DB::table('core_two_factor')->where('user_id', $user->id)->value('recovery_codes'), true) ?: []);
    }

    /** Code aus der App oder Notfallcode prüfen. Jeder Code gilt nur einmal. */
    public static function verify(User $user, string $input): bool
    {
        return DB::transaction(function () use ($user, $input) {
            $row = DB::table('core_two_factor')->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $row) {
                return false;
            }
            $code = strtoupper((string) preg_replace('/[\s-]+/', '', $input));
            if (preg_match('/^\d{6}$/', $code)) {
                try {
                    $step = self::matches(Crypt::decryptString($row->secret), $code, (int) $row->last_step);
                } catch (DecryptException) {
                    return false;   // APP_KEY gewechselt: nur noch Notfallcodes oder das Zurücksetzen über die .env
                }
                if ($step === null) {
                    return false;
                }
                DB::table('core_two_factor')->where('user_id', $user->id)->update(['last_step' => $step, 'updated_at' => now()]);

                return true;
            }
            $codes = json_decode((string) $row->recovery_codes, true) ?: [];
            $hash = self::hash($code);
            $left = array_values(array_filter($codes, fn ($c) => ! hash_equals((string) $c, $hash)));
            if (count($left) === count($codes)) {
                return false;
            }
            DB::table('core_two_factor')->where('user_id', $user->id)->update(['recovery_codes' => json_encode($left), 'updated_at' => now()]);
            Audit::log('user', (string) $user->id, 'two_factor_recovery_used', ['left' => ['from' => count($codes), 'to' => count($left)]], (int) $user->id);

            return true;
        });
    }

    /** Zeitschritt, zu dem der Code passt (höchstens einer davor oder danach, nach dem zuletzt benutzten), sonst null. */
    public static function matches(string $secret, string $code, int $after = 0): ?int
    {
        $now = intdiv(now()->timestamp, self::PERIOD);
        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function code(string $secret, ?int $step = null): string
    {
        $hash = hash_hmac('sha1', pack('J', $step ?? intdiv(now()->timestamp, self::PERIOD)), self::decode($secret), true);
        $value = unpack('N', substr($hash, ord($hash[19]) & 0xF, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /** QR-Code zum Einlesen mit der Authenticator-App (wird hier gezeichnet, das Geheimnis verlässt den Server nicht). */
    public static function qrSvg(User $user, string $secret): string
    {
        $issuer = str_replace(':', ' ', site_name());
        $uri = 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($user->username).'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer], '', '&', PHP_QUERY_RFC3986);
        $matrix = Encoder::encode($uri, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $path = '';
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $path .= 'M'.($x + 4).' '.($y + 4).'h1v1h-1z';
                }
            }
        }
        $size = $matrix->getWidth() + 8;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" width="220" height="220" role="img" aria-label="QR-Code für die Authenticator-App" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="'.$path.'"/></svg>';
    }

    private static function hash(string $code): string
    {
        return hash('sha256', str_replace('-', '', $code));   // 80 Bit Zufall: ein schneller Hash genügt
    }

    private static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => self::ALPHABET[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }
}
