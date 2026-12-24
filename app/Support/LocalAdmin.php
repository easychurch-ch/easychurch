<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Eingebauter Administrator (wie localadmin in myChurchPortal): einziges Konto mit lokalem Passwort,
 * Name und Startpasswort aus der .env (EASYCHURCH_ADMIN_USER / EASYCHURCH_ADMIN_PASSWORD). Das Passwort wird nur gehasht gespeichert;
 * ein Passwort in der .env wird beim nächsten Login übernommen und dort geleert.
 */
class LocalAdmin
{
    /** Ist das Passwort schon ein bcrypt-Hash (und nicht Klartext)? */
    public static function isHash(?string $value): bool
    {
        return is_string($value) && preg_match('/^\$2[aby]\$\d{2}\$.{53}$/', $value) === 1;
    }

    /** @return 'created'|'reset'|'exists'|'no-password' */
    public static function ensure(bool $resetPassword = false): string
    {
        $username = (string) config('easychurch.admin_user');
        $password = config('easychurch.admin_password');
        $user = User::where('username', $username)->first();

        if ($user && ! $resetPassword) {
            return 'exists';
        }
        if (! is_string($password) || $password === '') {
            return 'no-password';
        }
        if ($user) {
            $user->forceFill(['password' => self::isHash($password) ? $password : Hash::make($password), 'tier' => 'admin', 'is_local' => true])->save();
            TwoFactor::disable($user, 'env');
            Audit::log('user', (string) $user->id, 'password_reset', null, null);

            return 'reset';
        }
        $user = User::create([
            'username' => $username,
            'name' => 'Administrator',
            'password' => $password, // Cast „hashed“ (lässt einen fertigen Hash unverändert)
            'tier' => 'admin',
            'is_local' => true,
        ]);
        Audit::log('user', (string) $user->id, 'created', ['username' => $username, 'tier' => 'admin'], null);

        return 'created';
    }

    /**
     * Beim Login des eingebauten Administrators: Steht in der .env (EASYCHURCH_ADMIN_PASSWORD) ein Passwort, wird es übernommen
     * (als Hash in der Datenbank) und der Eintrag dort geleert. So lässt sich das Admin-Passwort zurücksetzen:
     * neues Passwort in die .env schreiben, beim nächsten Login wird es übernommen. Ein fertiger bcrypt-Hash ist ebenfalls erlaubt.
     * Ältere Installationen haben das Passwort noch in easychurch.cnf ([site] admin_password); dort wird es genauso geleert.
     */
    public static function syncFromConfig(string $username): void
    {
        $configured = config('easychurch.admin_password');
        if (! is_string($configured) || $configured === '' || $username !== (string) config('easychurch.admin_user')) {
            return;
        }
        $user = User::where('username', $username)->where('is_local', true)->first();
        if (! $user) {
            return;
        }
        $user->forceFill(['password' => self::isHash($configured) ? $configured : Hash::make($configured)])->save();
        TwoFactor::disable($user, 'env');   // wer die .env ändern kann, darf auch bei verlorenem Handy wieder hinein
        Audit::log('user', (string) $user->id, 'password_reset', null, null);   // das Passwort selbst wird nie protokolliert
        if (self::clearInEnv() || self::clearInCnf()) {
            config(['easychurch.admin_password' => '']);
        }
    }

    /** Leert EASYCHURCH_ADMIN_PASSWORD in der .env, falls dort ein Wert steht (aus der echten Umgebung, z. B. im Container, lässt sich nichts leeren). */
    private static function clearInEnv(): bool
    {
        $path = (string) config('easychurch.env_file');
        if ($path === '' || ! is_file($path) || ! is_writable($path)) {
            return false;
        }
        $text = (string) file_get_contents($path);
        // Nur leeren, wenn wirklich ein Wert dasteht (nicht leer und nicht nur '' bzw. "")
        if (! preg_match('/^EASYCHURCH_ADMIN_PASSWORD=[ \t]*(?!\r?$|["\']{2}[ \t]*\r?$)\S/m', $text)) {
            return false;
        }
        $new = preg_replace('/^EASYCHURCH_ADMIN_PASSWORD=.*$/m', 'EASYCHURCH_ADMIN_PASSWORD=', $text, 1, $n);

        return $n === 1 && file_put_contents($path, $new, LOCK_EX) !== false;
    }

    /** Leert die Zeile admin_password in easychurch.cnf (ältere Installationen). */
    private static function clearInCnf(): bool
    {
        $path = base_path('easychurch.cnf');
        if (! is_file($path) || ! is_writable($path)) {
            return false;
        }
        $text = (string) file_get_contents($path);
        $new = preg_replace_callback('/^(admin_password\s*=).*$/m', fn ($m) => $m[1].' ', $text, 1, $n);

        return $n === 1 && file_put_contents($path, $new, LOCK_EX) !== false;
    }
}
